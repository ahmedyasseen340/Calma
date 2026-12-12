<?php

namespace App\Http\Controllers\Consultation;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Patient\DoctorDirectoryController;
use App\Models\DoctorChat;
use App\Models\DoctorChatMessage;
use App\Models\DoctorProfile;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Patient <-> doctor chat (doctor_chats + doctor_chat_messages, ERD v4). One chat per pair.
 *
 * Money rule (doctor_profiles.chat_price = "price to continue chat"):
 *   a new chat lets the patient send calma.free_chat_messages messages for free; after that the patient
 *   pays chat_price, which opens the chat until paid_until (calma.chat_access_days days).
 *   The doctor can always answer while the chat is active. The doctor can close the chat.
 */
class DoctorChatController extends Controller
{
    // GET /api/doctor-chats   (the patient's or the doctor's chats, newest activity first)
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = DoctorChat::query()->with(['doctor.user:id,name', 'patient.user:id,name']);

        $user->isPatient()
            ? $query->where('patient_id', $user->patient?->id)
            : $query->where('doctor_id', $user->doctorProfile?->id);

        $chats = $query->withMax('messages', 'id')->orderByDesc('messages_max_id')->orderByDesc('id')->paginate(20);

        return response()->json($chats->through(fn (DoctorChat $c) => $this->present($c, $request)));
    }

    // POST /api/doctor-chats   { doctor_id }   (patient: open the chat, or get the one that exists)
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['doctor_id' => ['required', 'integer']]);
        $patient = $request->user()->patient;
        abort_unless($patient, 403);

        $doctor = DoctorProfile::find($data['doctor_id']);
        abort_unless($doctor && $doctor->isActive(), 404, 'الدكتور ده مش متاح.');

        $chat = DoctorChat::firstOrCreate(
            ['patient_id' => $patient->id, 'doctor_id' => $doctor->id],
            ['status' => DoctorChat::STATUS_ACTIVE],
        );

        return response()->json(['chat' => $this->present($chat->fresh(), $request)], $chat->wasRecentlyCreated ? 201 : 200);
    }

    // GET /api/doctor-chats/{chat}
    public function show(Request $request, DoctorChat $chat): JsonResponse
    {
        $this->authorizeMember($request, $chat);

        return response()->json([
            'chat' => $this->present($chat, $request),
            'calls' => $chat->calls()->with('payment:id,call_id,status,amount')->latest('scheduled_at')->get(),
        ]);
    }

    // GET /api/doctor-chats/{chat}/messages   (newest first; marks the other side's messages as read)
    public function messages(Request $request, DoctorChat $chat): JsonResponse
    {
        $me = $this->authorizeMember($request, $chat);

        $chat->messages()->where('sender', '!=', $me)->where('is_read', false)->update(['is_read' => true]);

        return response()->json($chat->messages()->latest('id')->paginate(30));
    }

    // POST /api/doctor-chats/{chat}/messages   (multipart: message and/or file)
    public function send(Request $request, DoctorChat $chat): JsonResponse
    {
        $me = $this->authorizeMember($request, $chat);

        $request->validate([
            'message' => ['required_without:file', 'nullable', 'string', 'max:4000'],
            'file' => ['nullable', 'file', 'extensions:jpg,jpeg,png,webp,pdf,mp3,m4a,aac,ogg,wav,webm', 'max:10240'],
        ]);

        abort_unless($chat->isActive(), 409, 'الشات ده اتقفل من الدكتور.');

        if ($me === DoctorChatMessage::SENDER_PATIENT && ! $this->patientCanSend($chat)) {
            return response()->json([
                'message' => 'خلصت الرسايل المجانية. ادفع سعر الشات عشان تكمل مع الدكتور.',
                'requires_payment' => true,
                'chat_price' => $chat->doctor->chat_price,
            ], 402);
        }

        $message = $chat->messages()->create([
            'sender' => $me,
            'message' => $request->input('message'),
            'file_path' => $request->hasFile('file') ? $request->file('file')->store('doctor-chats/'.$chat->id) : null,
            'is_read' => false,
        ]);

        return response()->json(['message' => $message->fresh()], 201);
    }

    // GET /api/doctor-chats/{chat}/messages/{message}/file
    public function file(Request $request, DoctorChat $chat, DoctorChatMessage $message): StreamedResponse
    {
        $this->authorizeMember($request, $chat);
        abort_unless($message->chat_id === $chat->id && $message->file_path && Storage::exists($message->file_path), 404);

        return Storage::response($message->file_path);
    }

    // POST /api/doctor-chats/{chat}/pay   { method: card|instapay|vodafone_cash }   (patient)
    public function pay(Request $request, DoctorChat $chat, PaymentService $payments): JsonResponse
    {
        $this->authorizeMember($request, $chat);
        abort_unless($request->user()->isPatient(), 403);

        $data = $request->validate([
            'method' => ['required', Rule::in($payments->gateway()->availableMethods())],
        ], ['method.in' => 'طريقة الدفع دي مش متاحة دلوقتي.']);

        $price = $chat->doctor->chat_price;
        abort_if($price === null || (float) $price <= 0, 422, 'الدكتور لسه ما حددش سعر الشات.');
        abort_unless($chat->doctor->isActive(), 409, 'الدكتور ده مش متاح دلوقتي.');

        $payment = $payments->newPayment([
            'chat_id' => $chat->id,
            'type' => Payment::TYPE_CHAT,
            'amount' => $price,
            'method' => $data['method'],
        ]);

        $result = $payments->start($payment, $request->user(), 'Calma chat with '.$chat->doctor->user->name);

        return response()->json([
            'payment' => $result['payment'],
            'checkout_url' => $result['checkout_url'],
            'chat' => $this->present($chat->fresh(), $request),
        ], 201);
    }

    // POST /api/doctor-chats/{chat}/close   (doctor)   and  /reopen
    public function close(Request $request, DoctorChat $chat): JsonResponse
    {
        $this->authorizeMember($request, $chat);
        abort_unless($request->user()->isDoctor(), 403);

        $chat->update(['status' => DoctorChat::STATUS_CLOSED]);

        return response()->json(['message' => 'تم قفل الشات.', 'chat' => $this->present($chat, $request)]);
    }

    public function reopen(Request $request, DoctorChat $chat): JsonResponse
    {
        $this->authorizeMember($request, $chat);
        abort_unless($request->user()->isDoctor(), 403);

        $chat->update(['status' => DoctorChat::STATUS_ACTIVE]);

        return response()->json(['message' => 'تم فتح الشات.', 'chat' => $this->present($chat, $request)]);
    }

    /** Returns "patient" or "doctor": the side of the logged-in user in this chat. */
    private function authorizeMember(Request $request, DoctorChat $chat): string
    {
        $user = $request->user();

        if ($user->isPatient() && $user->patient && $chat->patient_id === $user->patient->id) {
            return DoctorChatMessage::SENDER_PATIENT;
        }
        if ($user->isDoctor() && $user->doctorProfile && $chat->doctor_id === $user->doctorProfile->id) {
            return DoctorChatMessage::SENDER_DOCTOR;
        }

        abort(404);
    }

    private function patientCanSend(DoctorChat $chat): bool
    {
        return $chat->isPaid() || $this->freeMessagesLeft($chat) > 0;
    }

    private function freeMessagesLeft(DoctorChat $chat): int
    {
        $sent = $chat->messages()->where('sender', DoctorChatMessage::SENDER_PATIENT)->count();

        return max(0, config('calma.free_chat_messages') - $sent);
    }

    private function present(DoctorChat $chat, Request $request): array
    {
        $chat->loadMissing(['doctor.user:id,name', 'patient.user:id,name']);
        $me = $request->user()->isPatient() ? DoctorChatMessage::SENDER_PATIENT : DoctorChatMessage::SENDER_DOCTOR;
        $last = $chat->messages()->latest('id')->first();

        return [
            'id' => $chat->id,
            'status' => $chat->status,
            'paid_until' => $chat->paid_until,
            'is_paid' => $chat->isPaid(),
            'free_messages_left' => $chat->isPaid() ? null : $this->freeMessagesLeft($chat),
            'created_at' => $chat->created_at,
            'doctor' => DoctorDirectoryController::present($chat->doctor),
            // the doctor sees the patient's name only (no age, gender or other details)
            'patient' => ['id' => $chat->patient_id, 'name' => $chat->patient->user->name],
            'last_message' => $last,
            'unread_count' => $chat->messages()->where('sender', '!=', $me)->where('is_read', false)->count(),
        ];
    }
}
