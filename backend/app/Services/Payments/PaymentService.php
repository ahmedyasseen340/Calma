<?php

namespace App\Services\Payments;

use App\Models\Call;
use App\Models\DoctorPayout;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Everything that changes money state goes through here, so the rules live in one place:
 *
 *  - a chat payment ("Chat with the doctor", monthly), once paid, opens the chat for one more month
 *    (paid_until, shown as "Renews on") and creates the doctor's payout, due 2 days later;
 *  - a call payment, once paid, makes the call "upcoming"; the payout is created when the call is
 *    COMPLETED, due 2 days after the call ended (supervisor's rule);
 *  - a cancelled call gives the money back and cancels the payout.
 */
class PaymentService
{
    public function __construct(private PaymentGateway $gateway) {}

    public function gateway(): PaymentGateway
    {
        return $this->gateway;
    }

    /**
     * Creates the payment and starts it at the gateway.
     *
     * @return array{payment: Payment, checkout_url: ?string}
     */
    public function start(Payment $payment, User $payer, string $description): array
    {
        try {
            $result = $this->gateway->start($payment, $payer, $description);
        } catch (Throwable $e) {
            $payment->update(['status' => Payment::STATUS_FAILED]);
            if ($payment->call) {
                $payment->call->update(['status' => Call::STATUS_CANCELLED]);
            }
            report($e);
            abort(502, 'بوابة الدفع مش متاحة دلوقتي، جرّب تاني بعد شوية.');
        }

        $payment->update(['gateway_ref' => $result['gateway_ref']]);

        if ($result['paid']) {
            $this->markPaid($payment);
        }

        return ['payment' => $payment->fresh(), 'checkout_url' => $result['checkout_url']];
    }

    public function newPayment(array $attributes): Payment
    {
        return Payment::create([
            ...$attributes,
            'gateway' => $this->gateway->name(),
            'status' => Payment::STATUS_PENDING,
        ]);
    }

    /** The gateway confirmed the money. Safe to call twice. */
    public function markPaid(Payment $payment, ?string $transactionId = null): void
    {
        $refundLate = false;

        DB::transaction(function () use ($payment, $transactionId, &$refundLate) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();

            if ($payment->status === Payment::STATUS_PAID || $payment->status === Payment::STATUS_REFUNDED) {
                return;
            }

            $paidLate = $payment->status === Payment::STATUS_FAILED; // the money came after we gave up waiting

            $payment->update([
                'status' => Payment::STATUS_PAID,
                'paid_at' => now(),
                'gateway_ref' => $transactionId ? $payment->gateway_ref.':'.$transactionId : $payment->gateway_ref,
            ]);

            if ($paidLate) {
                $refundLate = true;

                return;
            }

            if ($payment->type === Payment::TYPE_CHAT && $payment->chat) {
                $chat = $payment->chat;
                $from = $chat->isPaid() ? $chat->paid_until : now();
                $chat->update(['paid_until' => $from->copy()->addMonthsNoOverflow(config('calma.chat_plan_months'))]);

                $this->createPayout($payment, now());
            }

            if ($payment->type === Payment::TYPE_CALL && $payment->call?->status === Call::STATUS_PENDING) {
                $payment->call->update(['status' => Call::STATUS_UPCOMING]);
            }
        });

        if ($refundLate) {
            $this->refund($payment->fresh());
        }
    }

    public function markFailed(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($payment->status !== Payment::STATUS_PENDING) {
                return;
            }
            $payment->update(['status' => Payment::STATUS_FAILED]);

            if ($payment->call && $payment->call->status === Call::STATUS_PENDING) {
                $payment->call->update(['status' => Call::STATUS_CANCELLED]);
            }
        });
    }

    /** The call ended normally: the doctor's share is due 2 days after it ended. */
    public function callCompleted(Call $call): void
    {
        $payment = $call->payment;
        if ($payment && $payment->status === Payment::STATUS_PAID) {
            $this->createPayout($payment, $call->ended_at ?? now());
        }
    }

    /** Gives the money back. Returns false when the gateway refused (nothing is changed then). */
    public function refund(Payment $payment): bool
    {
        if ($payment->status === Payment::STATUS_PENDING) {
            $this->markFailed($payment);

            return true;
        }

        if ($payment->status !== Payment::STATUS_PAID) {
            return true; // failed or already refunded: nothing to give back
        }

        if ($payment->payout && $payment->payout->status === DoctorPayout::STATUS_RELEASED) {
            return false; // the doctor already got it
        }

        if (! $this->gateway->refund($payment)) {
            return false;
        }

        DB::transaction(function () use ($payment) {
            $payment->update(['status' => Payment::STATUS_REFUNDED]);
            $payment->payout?->update(['status' => DoctorPayout::STATUS_CANCELLED]);
        });

        return true;
    }

    private function createPayout(Payment $payment, Carbon $sessionEnd): void
    {
        DoctorPayout::firstOrCreate(['payment_id' => $payment->id], [
            'amount' => round(((float) $payment->amount) * config('calma.doctor_share_percent') / 100, 2),
            'due_at' => $sessionEnd->copy()->addDays(config('calma.payout_delay_days')),
            'status' => DoctorPayout::STATUS_HELD,
        ]);
    }
}
