<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\Patient;
use App\Models\User;
use App\Support\Availability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * "Patient Register" and the 6 steps of "Doctor Registration", sent together at "Submit Application":
     *   1 Personal Info      first_name, last_name, email, birth_date, password (+ confirmation)
     *   2 Professional Info  specialization (one of DoctorProfile::SPECIALIZATIONS)
     *   3 Contact Info       phone (clinic), clinic_url, bio ("About You", max 300)
     *   4 Documents          national_id_front, national_id_back, certificate_img, photo
     *   5 Availability       availability[] (day_of_week, start_time, end_time), call_price, chat_price
     */
    public function register(Request $request): JsonResponse
    {
        $oldestAllowedBirthDate = now()->subYears(User::MIN_AGE)->toDateString();
        $isDoctor = $request->input('role') === User::ROLE_DOCTOR;

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in([User::ROLE_PATIENT, User::ROLE_DOCTOR])],

            // "You Must be older than 16 Years"
            'birth_date' => ['required', 'date', 'after:1900-01-01', 'before:'.$oldestAllowedBirthDate],

            // patient-only fields
            'gender' => ['required_if:role,patient', Rule::in(Patient::GENDERS)],
            'marital_status' => ['required_if:role,patient', Rule::in(Patient::MARITAL_STATUSES)],

            // doctor-only fields
            'specialization' => ['required_if:role,doctor', Rule::in(DoctorProfile::SPECIALIZATIONS)],
            'phone' => ['required_if:role,doctor', 'string', 'regex:'.DoctorProfile::PHONE_REGEX],
            'clinic_url' => ['nullable', 'url', 'max:255'],
            'bio' => ['nullable', 'string', 'max:'.DoctorProfile::BIO_MAX_LENGTH],
            'national_id_front' => ['required_if:role,doctor', 'image', 'max:4096'],
            'national_id_back' => ['required_if:role,doctor', 'image', 'max:4096'],
            'certificate_img' => ['required_if:role,doctor', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'photo' => ['required_if:role,doctor', 'image', 'max:4096'],
            ...($isDoctor ? Availability::rules(required: true) : []),
        ], [
            ...Availability::messages(),
            'phone.regex' => 'رقم التليفون لازم يكون أرقام بس (8 لـ 15 رقم)، ويقدر يبدأ بـ +.',
            'specialization.in' => 'اختار تخصص من القايمة.',
            'bio.max' => 'البايو لازم ميزيدش عن '.DoctorProfile::BIO_MAX_LENGTH.' حرف.',
            'birth_date.before' => 'لازم السن يكون أكبر من '.User::MIN_AGE.' سنة.',
        ]);

        $user = DB::transaction(function () use ($data, $request) {
            $user = User::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'password' => $data['password'], // hashed by the model cast
                'birth_date' => $data['birth_date'],
                'role' => $data['role'],
            ]);

            if ($user->isPatient()) {
                Patient::create([
                    'user_id' => $user->id,
                    'gender' => $data['gender'],
                    'marital_status' => $data['marital_status'],
                ]);
            }

            if ($user->isDoctor()) {
                $profile = DoctorProfile::create([
                    'user_id' => $user->id,
                    'specialization' => $data['specialization'],
                    'phone' => $data['phone'],
                    'clinic_url' => $data['clinic_url'] ?? null,
                    'bio' => $data['bio'] ?? null,
                    'national_id_front' => $request->file('national_id_front')->store('doctors/national_ids'),
                    'national_id_back' => $request->file('national_id_back')->store('doctors/national_ids'),
                    'certificate_img' => $request->file('certificate_img')->store('doctors/certificates'),
                    'photo' => $request->file('photo')->store('doctors/photos', 'public'), // shown to patients, so public disk
                    'status' => DoctorProfile::STATUS_PENDING,
                    'submitted_at' => now(),
                ]);

                Availability::save($profile, $data);
            }

            return $user;
        });

        if ($user->isDoctor()) {
            return response()->json([
                'message' => 'تم استلام طلبك، هيتم مراجعته من الإدارة قبل التفعيل.',
                'status' => DoctorProfile::STATUS_PENDING,   // "Please wait for 24 hours for the admin to review your documents"
                'user' => $user->load('doctorProfile'),
            ], 201);
        }

        return response()->json([
            'message' => 'تم إنشاء الحساب بنجاح.',
            'user' => $user->load('patient'),
            'token' => $user->createToken('auth')->plainTextToken,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['البريد الإلكتروني أو كلمة المرور غير صحيحة.'],
            ]);
        }

        if ($user->isDoctor()) {
            $status = optional($user->doctorProfile)->status;

            if ($status === DoctorProfile::STATUS_PENDING) {
                return response()->json(['message' => 'حسابك لسه تحت المراجعة.', 'status' => 'pending'], 403);
            }
            if ($status === DoctorProfile::STATUS_REJECTED) {
                // The app shows a "register my data again" button: POST /api/auth/doctor/resubmit
                return response()->json([
                    'message' => 'تم رفض طلب التسجيل. تقدر تعيد إرسال بياناتك للمراجعة.',
                    'status' => 'rejected',
                    'can_resubmit' => true,
                ], 403);
            }
        }

        return response()->json([
            'user' => $user->load($user->isDoctor() ? 'doctorProfile' : ($user->isPatient() ? 'patient' : [])),
            'token' => $user->createToken('auth')->plainTextToken,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load($user->isDoctor() ? 'doctorProfile' : ($user->isPatient() ? 'patient' : []));

        return response()->json(['user' => $user]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'تم تسجيل الخروج.']);
    }

    // POST /api/auth/change-password   body: { current_password, password, password_confirmation }
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'password.confirmed' => 'كلمة المرور الجديدة وتأكيدها لازم يكونوا متطابقين.',
            'password.different' => 'كلمة المرور الجديدة لازم تكون مختلفة عن الحالية.',
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['كلمة المرور الحالية غير صحيحة.'],
            ]);
        }

        $user->password = $data['password']; // hashed by the model cast
        $user->save();

        // Log out every other device, keep the one used for this request.
        $current = $user->currentAccessToken();
        $user->tokens()
            ->when($current instanceof PersonalAccessToken, fn ($q) => $q->where('id', '!=', $current->id))
            ->delete();

        return response()->json(['message' => 'تم تغيير كلمة المرور.']);
    }
}
