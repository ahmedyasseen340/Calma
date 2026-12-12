<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;

interface PaymentGateway
{
    /** Name stored in payments.gateway (ERD v4: paymob, stripe). */
    public function name(): string;

    /** The methods this gateway can take right now (card, instapay, vodafone_cash). */
    public function availableMethods(): array;

    /**
     * Starts the payment at the gateway.
     *
     * @return array{gateway_ref: ?string, checkout_url: ?string, paid: bool}
     */
    public function start(Payment $payment, User $payer, string $description): array;

    /** Gives the money back. Returns false when the gateway refused. */
    public function refund(Payment $payment): bool;

    /**
     * Reads a webhook call from the gateway. Returns null when the call is not genuine.
     *
     * @return array{payment_id: ?int, success: bool, pending: bool, transaction_id: ?string}|null
     */
    public function parseWebhook(Request $request): ?array;
}
