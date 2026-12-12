<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * PAYMENTS_DRIVER=paymob: Paymob "Intention" API + Unified Checkout.
 *
 *  1. start():   POST /v1/intention/  -> client_secret ; the app opens checkout_url
 *  2. Paymob calls POST /api/payments/paymob/webhook (transaction callback, signed with HMAC-SHA512)
 *  3. refund():  POST /api/acceptance/void_refund/refund
 *
 * Keys come only from environment variables (PAYMOB_*), never from the repository.
 */
class PaymobGateway implements PaymentGateway
{
    /** Order of the fields Paymob signs in the transaction callback. */
    private const HMAC_FIELDS = [
        'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction', 'id',
        'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment',
        'is_voided', 'order.id', 'owner', 'pending', 'source_data.pan', 'source_data.sub_type',
        'source_data.type', 'success',
    ];

    public function name(): string
    {
        return 'paymob';
    }

    public function availableMethods(): array
    {
        return array_keys(array_filter(config('calma.paymob.integrations')));
    }

    public function start(Payment $payment, User $payer, string $description): array
    {
        $cfg = config('calma.paymob');
        $integration = $cfg['integrations'][$payment->method] ?? null;

        if (! $cfg['secret_key'] || ! $cfg['public_key'] || ! $integration) {
            throw new RuntimeException('Paymob is not set up for '.$payment->method.'.');
        }

        $reference = 'calma-'.$payment->id.'-'.Str::lower(Str::random(8));
        $cents = (int) round(((float) $payment->amount) * 100);
        [$first, $last] = array_pad(explode(' ', trim($payer->name), 2), 2, 'NA');

        $response = Http::timeout(20)
            ->withHeaders(['Authorization' => 'Token '.$cfg['secret_key']])
            ->acceptJson()
            ->post(rtrim($cfg['base_url'], '/').'/v1/intention/', array_filter([
                'amount' => $cents,
                'currency' => $cfg['currency'],
                'payment_methods' => [(int) $integration],
                'items' => [[
                    'name' => Str::limit($description, 50, ''),
                    'amount' => $cents,
                    'description' => $description,
                    'quantity' => 1,
                ]],
                'billing_data' => [
                    'first_name' => $first ?: 'NA',
                    'last_name' => $last ?: 'NA',
                    'email' => $payer->email,
                    'phone_number' => 'NA',
                ],
                'special_reference' => $reference,
                'notification_url' => route('payments.paymob.webhook'),
                'redirection_url' => $cfg['redirection_url'] ?: null,
            ]));

        $secret = $response->json('client_secret');
        if (! $response->successful() || ! is_string($secret)) {
            Log::warning('Paymob intention failed', ['status' => $response->status(), 'body' => $response->json()]);
            throw new RuntimeException('Paymob did not accept the payment.');
        }

        return [
            'gateway_ref' => $reference,
            'checkout_url' => rtrim($cfg['base_url'], '/').'/unifiedcheckout/?'.http_build_query([
                'publicKey' => $cfg['public_key'],
                'clientSecret' => $secret,
            ]),
            'paid' => false,
        ];
    }

    public function refund(Payment $payment): bool
    {
        $transactionId = self::transactionId($payment->gateway_ref);
        if (! $transactionId) {
            return false; // never reached Paymob as a successful transaction
        }

        try {
            $response = Http::timeout(20)
                ->withHeaders(['Authorization' => 'Token '.config('calma.paymob.secret_key')])
                ->acceptJson()
                ->post(rtrim(config('calma.paymob.base_url'), '/').'/api/acceptance/void_refund/refund', [
                    'transaction_id' => $transactionId,
                    'amount_cents' => (int) round(((float) $payment->amount) * 100),
                ]);

            return $response->successful() && $response->json('success') !== false;
        } catch (Throwable $e) {
            Log::warning('Paymob refund failed: '.$e->getMessage());

            return false;
        }
    }

    public function parseWebhook(Request $request): ?array
    {
        $secret = (string) config('calma.paymob.hmac_secret');
        $obj = $request->input('obj');

        if ($secret === '' || ! is_array($obj) || $request->input('type', 'TRANSACTION') !== 'TRANSACTION') {
            return null;
        }

        $signed = '';
        foreach (self::HMAC_FIELDS as $field) {
            $value = data_get($obj, $field);
            $signed .= is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        $given = (string) ($request->query('hmac') ?? $request->input('hmac'));
        if (! hash_equals(hash_hmac('sha512', $signed, $secret), $given)) {
            return null;
        }

        $reference = (string) data_get($obj, 'order.merchant_order_id', '');
        $paymentId = preg_match('/^calma-(\d+)-/', $reference, $m) ? (int) $m[1] : null;

        return [
            'payment_id' => $paymentId,
            'reference' => $reference,
            'success' => (bool) data_get($obj, 'success'),
            'pending' => (bool) data_get($obj, 'pending'),
            'transaction_id' => data_get($obj, 'id') !== null ? (string) data_get($obj, 'id') : null,
        ];
    }

    /** gateway_ref is "calma-12-abcd" before paying and "calma-12-abcd:987654" (+ transaction id) after. */
    public static function transactionId(?string $ref): ?string
    {
        return $ref && str_contains($ref, ':') ? substr($ref, strrpos($ref, ':') + 1) : null;
    }

    /** Signs a callback the same way Paymob does (used by the tests). */
    public static function sign(array $obj, string $secret): string
    {
        $signed = '';
        foreach (self::HMAC_FIELDS as $field) {
            $value = data_get($obj, $field);
            $signed .= is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        return hash_hmac('sha512', $signed, $secret);
    }
}
