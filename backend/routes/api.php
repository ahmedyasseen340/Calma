<?php

use App\Http\Controllers\Admin\DoctorApprovalController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\PatientManagementController;
use App\Http\Controllers\Admin\PostModerationController;
use App\Http\Controllers\Admin\StatsController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\DoctorResubmitController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Community\PostController;
use App\Http\Controllers\Consultation\CallController;
use App\Http\Controllers\Consultation\DoctorChatController;
use App\Http\Controllers\Content\ArticleController;
use App\Http\Controllers\Content\AudioController;
use App\Http\Controllers\Content\CategoryController;
use App\Http\Controllers\Doctor\PayoutController;
use App\Http\Controllers\Doctor\ScheduleController;
use App\Http\Controllers\Internal\ArticleFetchController;
use App\Http\Controllers\Internal\PaymentsCronController;
use App\Http\Controllers\Patient\ChallengeController;
use App\Http\Controllers\Patient\ChatController;
use App\Http\Controllers\Patient\DoctorDirectoryController;
use App\Http\Controllers\Patient\MoodLogController;
use App\Http\Controllers\Payments\PaymentController;
use App\Http\Controllers\Profile\AccountController;
use App\Http\Controllers\Profile\ProfileController;
use App\Http\Middleware\NormalizeEmail;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->middleware(NormalizeEmail::class)->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1');
    Route::post('verify-reset-code', [PasswordResetController::class, 'verifyCode'])->middleware('throttle:10,1');
    Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1');
    Route::post('doctor/resubmit', DoctorResubmitController::class)->middleware('throttle:5,1');   // rejected doctor sends the data again

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('change-password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1');
        Route::post('delete-account', [AccountController::class, 'destroy'])->middleware(['role:patient,doctor', 'throttle:5,1']);
    });
});

// ---- Admin ----
Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
    Route::get('stats', StatsController::class);

    // Doctors: review the file, approve, reject (POST or PATCH), delete
    Route::get('doctors', [DoctorApprovalController::class, 'index']);
    Route::get('doctors/{doctor}', [DoctorApprovalController::class, 'show']);
    Route::get('doctors/{doctor}/documents/{type}', [DoctorApprovalController::class, 'document']);
    Route::match(['post', 'patch'], 'doctors/{doctor}/approve', [DoctorApprovalController::class, 'approve']);
    Route::match(['post', 'patch'], 'doctors/{doctor}/reject', [DoctorApprovalController::class, 'reject']);
    Route::delete('doctors/{doctor}', [DoctorApprovalController::class, 'destroy']);

    // Patients
    Route::get('patients', [PatientManagementController::class, 'index']);
    Route::delete('patients/{patient}', [PatientManagementController::class, 'destroy']);

    // Money: payments, doctors' payouts, refunds
    Route::get('payments', [FinanceController::class, 'payments']);
    Route::post('payments/{payment}/refund', [FinanceController::class, 'refund']);
    Route::get('payouts', [FinanceController::class, 'payouts']);

    // Community moderation
    Route::get('posts', [PostModerationController::class, 'index']);
    Route::delete('posts/{post}', [PostModerationController::class, 'destroy']);

    // Content management (updates use POST so multipart file uploads work)
    Route::post('categories', [CategoryController::class, 'store']);
    Route::post('categories/{category}', [CategoryController::class, 'update']);
    Route::delete('categories/{category}', [CategoryController::class, 'destroy']);

    Route::post('articles', [ArticleController::class, 'store']);
    Route::post('articles/{article}', [ArticleController::class, 'update']);
    Route::delete('articles/{article}', [ArticleController::class, 'destroy']);

    Route::post('audios', [AudioController::class, 'store']);
    Route::post('audios/{audio}', [AudioController::class, 'update']);
    Route::delete('audios/{audio}', [AudioController::class, 'destroy']);
});

// ---- Content: read-only for any logged-in user ----
Route::middleware('auth:sanctum')->group(function () {
    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('articles', [ArticleController::class, 'index']);
    Route::get('articles/{article}', [ArticleController::class, 'show']);
    Route::get('audios', [AudioController::class, 'index']);
    Route::get('audios/{audio}', [AudioController::class, 'show']);
});

// ---- Patient ----
Route::middleware(['auth:sanctum', 'role:patient'])->prefix('patient')->group(function () {
    Route::get('chat', [ChatController::class, 'index']);
    Route::post('chat', [ChatController::class, 'send'])->middleware('throttle:20,1');
    Route::post('chat/voice', [ChatController::class, 'sendVoice'])->middleware('throttle:10,1');
    Route::get('chat/{message}/audio', [ChatController::class, 'audio']);

    Route::get('mood-logs/report', [MoodLogController::class, 'report']);
    Route::get('mood-logs', [MoodLogController::class, 'index']);
    Route::post('mood-logs', [MoodLogController::class, 'store']);

    Route::get('challenges', [ChallengeController::class, 'index']);
    Route::post('challenges/{challenge}/complete', [ChallengeController::class, 'complete']);

    Route::post('profile', [ProfileController::class, 'updatePatient']);
});

// ---- Patient: browse the approved doctors ----
Route::middleware(['auth:sanctum', 'role:patient'])->group(function () {
    Route::get('doctors', [DoctorDirectoryController::class, 'index']);
    Route::get('doctors/{doctor}', [DoctorDirectoryController::class, 'show']);
    Route::get('doctors/{doctor}/slots', [DoctorDirectoryController::class, 'slots']);

    // payments for chats and calls
    Route::get('payments', [PaymentController::class, 'index']);
    Route::get('payments/methods', [PaymentController::class, 'methods']);
    Route::get('payments/{payment}', [PaymentController::class, 'show']);
});

// ---- Doctor: edit own profile (POST so a new photo can be uploaded) ----
Route::middleware(['auth:sanctum', 'role:doctor'])->prefix('doctor')->group(function () {
    Route::post('profile', [ProfileController::class, 'updateDoctor']);

    // weekly working hours (doctor_schedules)
    Route::get('schedules', [ScheduleController::class, 'index']);
    Route::post('schedules', [ScheduleController::class, 'store']);
    Route::post('schedules/{schedule}', [ScheduleController::class, 'update']);
    Route::delete('schedules/{schedule}', [ScheduleController::class, 'destroy']);

    // money: payouts released 2 days after each session
    Route::get('payouts', [PayoutController::class, 'index']);
});

// ---- Patient <-> doctor chat and calls (each side sees only its own) ----
Route::middleware(['auth:sanctum', 'role:patient,doctor'])->group(function () {
    Route::get('doctor-chats', [DoctorChatController::class, 'index']);
    Route::post('doctor-chats', [DoctorChatController::class, 'store'])->middleware('role:patient');
    Route::get('doctor-chats/{chat}', [DoctorChatController::class, 'show']);
    Route::get('doctor-chats/{chat}/messages', [DoctorChatController::class, 'messages']);
    Route::post('doctor-chats/{chat}/messages', [DoctorChatController::class, 'send'])->middleware('throttle:30,1');
    Route::get('doctor-chats/{chat}/messages/{message}/file', [DoctorChatController::class, 'file']);
    Route::post('doctor-chats/{chat}/pay', [DoctorChatController::class, 'pay'])->middleware(['role:patient', 'throttle:10,1']);
    Route::post('doctor-chats/{chat}/close', [DoctorChatController::class, 'close'])->middleware('role:doctor');
    Route::post('doctor-chats/{chat}/reopen', [DoctorChatController::class, 'reopen'])->middleware('role:doctor');

    Route::get('calls', [CallController::class, 'index']);
    Route::post('calls', [CallController::class, 'store'])->middleware(['role:patient', 'throttle:10,1']);
    Route::get('calls/{call}', [CallController::class, 'show']);
    Route::post('calls/{call}/cancel', [CallController::class, 'cancel']);
    Route::post('calls/{call}/start', [CallController::class, 'start'])->middleware('role:doctor');
    Route::post('calls/{call}/end', [CallController::class, 'end']);
});

// ---- Paymob calls this after each payment (no login; checked with the HMAC secret) ----
Route::post('payments/paymob/webhook', [PaymentController::class, 'paymobWebhook'])
    ->name('payments.paymob.webhook')->middleware('throttle:60,1');

// ---- Posts: patients and doctors can write and read; each edits or deletes only their own ----
Route::middleware(['auth:sanctum', 'role:patient,doctor'])->prefix('posts')->group(function () {
    Route::get('/', [PostController::class, 'index']);
    Route::get('{post}', [PostController::class, 'show']);
    Route::post('/', [PostController::class, 'store'])->middleware('throttle:20,1');
    Route::post('{post}', [PostController::class, 'update'])->middleware('throttle:20,1');   // edit my post
    Route::delete('{post}', [PostController::class, 'destroy']);                              // delete my post
});

// ---- Called by a free external scheduler (see docs/deployment.md); needs the secret ARTICLE_CRON_TOKEN ----
Route::post('internal/articles/fetch', ArticleFetchController::class)->middleware('throttle:6,1');
Route::post('internal/payments/process', PaymentsCronController::class)->middleware('throttle:6,1');
