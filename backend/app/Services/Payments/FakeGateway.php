<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * PAYMENTS_DRIVER=fake (the default): for the demo and the tests. No money moves:
 * every payment is "paid" at once and every refund works.
 */
class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'paymob';
    }

    public function availableMethods(): array
    {
        return Payment::METHODS;
    }

    public function start(Payment $payment, User $payer, string $description): array
    {
        return ['gateway_ref' => 'fake-'.Str::lower(Str::random(12)), 'checkout_url' => null, 'paid' => true];
    }

    public function refund(Payment $payment): bool
    {
        return true;
    }

    public function parseWebhook(Request $request): ?array
    {
        return null; // nothing calls back in fake mode
    }
}
