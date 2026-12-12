<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\DoctorChat;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    // GET /api/payments   (patient: my payments)
    public function index(Request $request): JsonResponse
    {
        $patient = $request->user()->patient;
        abort_unless($patient, 403);

        $payments = Payment::query()
            ->where(fn ($q) => $q
                ->whereHas('chat', fn ($c) => $c->where('patient_id', $patient->id))
                ->orWhereHas('call.chat', fn ($c) => $c->where('patient_id', $patient->id)))
            ->latest('id')
            ->paginate(20);

        return response()->json($payments);
    }

    // GET /api/subscriptions   ("My Subscriptions": the chat plans with "Renews on", and the payment history)
    public function subscriptions(Request $request): JsonResponse
    {
        $patient = $request->user()->patient;
        abort_unless($patient, 403);

        $chats = DoctorChat::with('doctor.user:id,first_name,last_name')
            ->where('patient_id', $patient->id)
            ->whereNotNull('paid_until')
            ->orderByDesc('paid_until')
            ->get()
            ->map(fn (DoctorChat $c) => [
                'chat_id' => $c->id,
                'doctor' => ['id' => $c->doctor_id, 'name' => $c->doctor->user->name, 'specialization' => $c->doctor->specialization],
                'plan' => 'chat',
                'state' => $c->state(),
                'renews_on' => $c->paid_until,      // the patient pays again to keep chatting after this date
                'price' => $c->doctor->chat_price,
            ]);

        $history = Payment::query()
            ->with(['call:id,duration_minutes'])
            ->where('status', Payment::STATUS_PAID)
            ->where(fn ($q) => $q
                ->whereHas('chat', fn ($c) => $c->where('patient_id', $patient->id))
                ->orWhereHas('call.chat', fn ($c) => $c->where('patient_id', $patient->id)))
            ->latest('paid_at')
            ->limit(50)
            ->get()
            ->map(fn (Payment $p) => [
                'id' => $p->id,
                'plan' => $p->type === Payment::TYPE_CHAT ? 'chat' : 'call_'.$p->call?->duration_minutes,
                'amount' => $p->amount,
                'method' => $p->method,
                'paid_at' => $p->paid_at,
            ]);

        return response()->json(['subscriptions' => $chats, 'payment_history' => $history]);
    }

    // GET /api/payments/methods   (which methods the app should show)
    public function methods(PaymentService $payments): JsonResponse
    {
        return response()->json(['methods' => array_values($payments->gateway()->availableMethods())]);
    }

    // GET /api/payments/{payment}   (patient: the app checks the status after the checkout page)
    public function show(Request $request, Payment $payment): JsonResponse
    {
        $patient = $request->user()->patient;
        $chat = $payment->relatedChat();
        abort_unless($patient && $chat && $chat->patient_id === $patient->id, 404);

        return response()->json(['payment' => $payment]);
    }

    // POST /api/payments/paymob/webhook   (called by Paymob, signed with HMAC)
    public function paymobWebhook(Request $request, PaymentService $payments): JsonResponse
    {
        $event = $payments->gateway()->parseWebhook($request);
        abort_unless($event, 403);

        $payment = $event['payment_id'] ? Payment::find($event['payment_id']) : null;

        if (! $payment || ! str_starts_with((string) $payment->gateway_ref, (string) $event['reference'])) {
            Log::warning('Paymob webhook for an unknown payment', ['reference' => $event['reference']]);

            return response()->json(['received' => true]); // 200, so Paymob stops retrying
        }

        if ($event['success'] && ! $event['pending']) {
            $payments->markPaid($payment, $event['transaction_id']);
        } elseif (! $event['success'] && ! $event['pending']) {
            $payments->markFailed($payment);
        }

        return response()->json(['received' => true]);
    }
}
