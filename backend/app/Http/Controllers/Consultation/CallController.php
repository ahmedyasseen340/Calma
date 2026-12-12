<?php

namespace App\Http\Controllers\Consultation;

use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\DoctorChat;
use App\Models\DoctorProfile;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use App\Services\SlotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Voice / video calls (calls, ERD v4), always inside the patient-doctor chat.
 *
 *   patient books a free slot + pays call_price  -> call "pending"
 *   doctor starts it (from 10 minutes before)    -> "ongoing"
 *   doctor or patient ends it                    -> "completed"; the doctor's payout is due 2 days later
 *   cancelled before it starts                   -> "cancelled" and the money goes back
 *   nobody started it 30 minutes after its time  -> "missed" (hourly job)
 *
 * The audio/video connection itself (WebRTC, Agora, ...) is the app's part; the API keeps the state.
 */
class CallController extends Controller
{
    // GET /api/calls?status=pending&upcoming=1
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in([Call::STATUS_PENDING, Call::STATUS_ONGOING, Call::STATUS_COMPLETED, Call::STATUS_MISSED, Call::STATUS_CANCELLED])],
            'upcoming' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();

        $calls = Call::query()
            ->with(['chat.doctor.user:id,name', 'chat.patient.user:id,name', 'payment'])
            ->whereHas('chat', fn ($q) => $user->isPatient()
                ? $q->where('patient_id', $user->patient?->id)
                : $q->where('doctor_id', $user->doctorProfile?->id))
            // a booking that was never paid is not shown to the doctor
            ->when($user->isDoctor(), fn ($q) => $q->whereHas('payment', fn ($p) => $p->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_REFUNDED])))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->boolean('upcoming'), fn ($q) => $q->where('scheduled_at', '>=', now()->subHours(3))
                ->whereIn('status', [Call::STATUS_PENDING, Call::STATUS_ONGOING]))
            ->when($request->boolean('upcoming'), fn ($q) => $q->orderBy('scheduled_at'), fn ($q) => $q->orderByDesc('scheduled_at'))
            ->paginate(20)
            ->through(fn (Call $c) => $this->present($c));

        return response()->json($calls);
    }

    // POST /api/calls   { doctor_id, type: voice|video, scheduled_at (a slot's starts_at), method }   (patient)
    public function store(Request $request, SlotService $slots, PaymentService $payments): JsonResponse
    {
        $patient = $request->user()->patient;
        abort_unless($patient, 403);

        $data = $request->validate([
            'doctor_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(Call::TYPES)],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'method' => ['required', Rule::in($payments->gateway()->availableMethods())],
        ], ['method.in' => 'طريقة الدفع دي مش متاحة دلوقتي.', 'scheduled_at.after' => 'الميعاد لازم يكون في المستقبل.']);

        $doctor = DoctorProfile::find($data['doctor_id']);
        abort_unless($doctor && $doctor->isActive(), 404, 'الدكتور ده مش متاح.');
        abort_if($doctor->call_price === null || (float) $doctor->call_price <= 0, 422, 'الدكتور لسه ما حددش سعر المكالمة.');

        $start = Carbon::parse($data['scheduled_at'])->utc()->setSecond(0);

        $call = DB::transaction(function () use ($doctor, $patient, $data, $start, $slots, $payments) {
            // one booking at a time per doctor: lock the doctor's row while checking the slot
            DoctorProfile::whereKey($doctor->id)->lockForUpdate()->first();

            $schedule = $slots->scheduleFor($doctor, $start);
            if (! $schedule) {
                throw ValidationException::withMessages(['scheduled_at' => ['الميعاد ده مش من مواعيد الدكتور.']]);
            }
            if (! $slots->isFree($doctor, $start, $schedule->slot_minutes)) {
                throw ValidationException::withMessages(['scheduled_at' => ['الميعاد ده اتحجز، اختار ميعاد تاني.']]);
            }

            $chat = DoctorChat::firstOrCreate(
                ['patient_id' => $patient->id, 'doctor_id' => $doctor->id],
                ['status' => DoctorChat::STATUS_ACTIVE],
            );
            if (! $chat->isActive()) {
                $chat->update(['status' => DoctorChat::STATUS_ACTIVE]); // a new booking opens the chat again
            }

            $call = $chat->calls()->create([
                'type' => $data['type'],
                'status' => Call::STATUS_PENDING,
                'scheduled_at' => $start,
            ]);

            $payments->newPayment([
                'call_id' => $call->id,
                'type' => Payment::TYPE_CALL,
                'amount' => $doctor->call_price,
                'method' => $data['method'],
            ]);

            return $call;
        });

        $result = $payments->start($call->payment, $request->user(), 'Calma '.$call->type.' call with '.$doctor->user->name);

        return response()->json([
            'message' => $result['payment']->status === Payment::STATUS_PAID
                ? 'تم حجز المكالمة.'
                : 'كمّل الدفع عشان الحجز يتأكد.',
            'call' => $this->present($call->fresh()),
            'payment' => $result['payment'],
            'checkout_url' => $result['checkout_url'],
        ], 201);
    }

    // GET /api/calls/{call}
    public function show(Request $request, Call $call): JsonResponse
    {
        $this->side($request, $call);

        return response()->json(['call' => $this->present($call)]);
    }

    // POST /api/calls/{call}/cancel   (patient: up to 12 hours before ; doctor: any time before it starts)
    public function cancel(Request $request, Call $call, PaymentService $payments): JsonResponse
    {
        $side = $this->side($request, $call);
        abort_unless($call->status === Call::STATUS_PENDING, 409, 'المكالمة دي مينفعش تتلغي دلوقتي.');

        if ($side === 'patient' && $call->scheduled_at->lt(now()->addHours(config('calma.call_cancel_hours')))) {
            abort(409, 'الإلغاء متاح لحد '.config('calma.call_cancel_hours').' ساعة قبل الميعاد.');
        }

        if ($call->payment && ! $payments->refund($call->payment)) {
            abort(502, 'مقدرناش نرجّع الفلوس دلوقتي، جرّب تاني أو كلّم الإدارة.');
        }

        $call->update(['status' => Call::STATUS_CANCELLED]);

        return response()->json(['message' => 'تم إلغاء المكالمة.', 'call' => $this->present($call->fresh())]);
    }

    // POST /api/calls/{call}/start   (doctor)
    public function start(Request $request, Call $call): JsonResponse
    {
        abort_unless($this->side($request, $call) === 'doctor', 403);
        abort_unless($call->status === Call::STATUS_PENDING, 409, 'المكالمة دي مش مستنية تبدأ.');
        abort_unless($call->payment?->status === Payment::STATUS_PAID, 409, 'المكالمة دي لسه مش مدفوعة.');
        abort_if(
            now()->lt($call->scheduled_at->copy()->subMinutes(config('calma.call_start_early_minutes'))),
            409,
            'لسه بدري على ميعاد المكالمة.'
        );

        $call->update(['status' => Call::STATUS_ONGOING, 'started_at' => now()]);

        return response()->json(['call' => $this->present($call->fresh())]);
    }

    // POST /api/calls/{call}/end   (doctor or patient)
    public function end(Request $request, Call $call, PaymentService $payments): JsonResponse
    {
        $this->side($request, $call);
        abort_unless($call->status === Call::STATUS_ONGOING, 409, 'المكالمة دي مش شغالة.');

        $call->update(['status' => Call::STATUS_COMPLETED, 'ended_at' => now()]);
        $payments->callCompleted($call->fresh());

        return response()->json(['call' => $this->present($call->fresh())]);
    }

    private function side(Request $request, Call $call): string
    {
        $user = $request->user();
        $chat = $call->chat;

        if ($user->isPatient() && $user->patient && $chat->patient_id === $user->patient->id) {
            return 'patient';
        }
        if ($user->isDoctor() && $user->doctorProfile && $chat->doctor_id === $user->doctorProfile->id) {
            return 'doctor';
        }

        abort(404);
    }

    private function present(Call $call): array
    {
        $call->loadMissing(['chat.doctor.user:id,name', 'chat.patient.user:id,name', 'payment']);

        return [
            'id' => $call->id,
            'chat_id' => $call->chat_id,
            'type' => $call->type,
            'status' => $call->status,
            'scheduled_at' => $call->scheduled_at,
            'started_at' => $call->started_at,
            'ended_at' => $call->ended_at,
            'doctor' => ['id' => $call->chat->doctor_id, 'name' => $call->chat->doctor->user->name, 'photo_url' => $call->chat->doctor->photo_url],
            'patient' => ['id' => $call->chat->patient_id, 'name' => $call->chat->patient->user->name],
            'payment' => $call->payment?->only(['id', 'amount', 'method', 'status', 'paid_at']),
        ];
    }
}
