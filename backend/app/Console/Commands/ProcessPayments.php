<?php

namespace App\Console\Commands;

use App\Models\Call;
use App\Models\DoctorPayout;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use Illuminate\Console\Command;

/**
 * Hourly housekeeping for calls and money (the free Render plan has no cron: GitHub Actions calls
 * POST /api/internal/payments/process, see docs/deployment.md):
 *   1. a payment still unpaid after 30 minutes fails, and its call slot is freed;
 *   2. a paid call nobody started 30 minutes after its time becomes "missed" (the admin decides on a refund);
 *   3. a call left "ongoing" for 3 hours is ended, so the doctor's payout is created;
 *   4. payouts whose 2 days are over are released.
 */
class ProcessPayments extends Command
{
    protected $signature = 'payments:process';

    protected $description = 'Expire unpaid payments, mark missed calls, release due doctor payouts';

    public function handle(PaymentService $payments): int
    {
        $expired = 0;
        Payment::where('status', Payment::STATUS_PENDING)
            ->where('created_at', '<', now()->subMinutes(config('calma.payment_expire_minutes')))
            ->each(function (Payment $p) use ($payments, &$expired) {
                $payments->markFailed($p);
                $expired++;
            });

        $missed = Call::where('status', Call::STATUS_PENDING)
            ->where('scheduled_at', '<', now()->subMinutes(config('calma.call_missed_after_minutes')))
            ->whereHas('payment', fn ($q) => $q->where('status', Payment::STATUS_PAID))
            ->update(['status' => Call::STATUS_MISSED]);

        $ended = 0;
        Call::where('status', Call::STATUS_ONGOING)
            ->where('started_at', '<', now()->subHours(3))
            ->each(function (Call $c) use ($payments, &$ended) {
                $c->update(['status' => Call::STATUS_COMPLETED, 'ended_at' => now()]);
                $payments->callCompleted($c->fresh());
                $ended++;
            });

        $released = DoctorPayout::where('status', DoctorPayout::STATUS_HELD)
            ->where('due_at', '<=', now())
            ->update(['status' => DoctorPayout::STATUS_RELEASED, 'released_at' => now()]);

        $this->info("expired payments: {$expired}, missed calls: {$missed}, auto-ended calls: {$ended}, released payouts: {$released}");

        return self::SUCCESS;
    }
}
