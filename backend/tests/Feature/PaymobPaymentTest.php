<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Services\Payments\PaymobGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesConsultations;
use Tests\TestCase;

class PaymobPaymentTest extends TestCase
{
    use MakesConsultations, RefreshDatabase;

    private const HMAC = 'test-hmac-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'calma.payments_driver' => 'paymob',
            'calma.paymob.base_url' => 'https://accept.paymob.com',
            'calma.paymob.secret_key' => 'test-secret',
            'calma.paymob.public_key' => 'test-public',
            'calma.paymob.hmac_secret' => self::HMAC,
            'calma.paymob.integrations' => ['card' => '111', 'wallet' => '222', 'fawry' => null],
        ]);
        Http::fake(['accept.paymob.com/v1/intention/*' => Http::response(['client_secret' => 'cs_test_123'], 201)]);
        $this->freezeMonday();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function paymobCallback(Payment $payment, bool $success, ?string $hmac = null): array
    {
        $obj = [
            'id' => 987654, 'amount_cents' => 30000, 'created_at' => '2026-12-14T08:01:00', 'currency' => 'EGP',
            'error_occured' => false, 'has_parent_transaction' => false, 'integration_id' => 111,
            'is_3d_secure' => true, 'is_auth' => false, 'is_capture' => false, 'is_refunded' => false,
            'is_standalone_payment' => true, 'is_voided' => false, 'owner' => 1, 'pending' => false,
            'success' => $success,
            'order' => ['id' => 555, 'merchant_order_id' => $payment->gateway_ref],
            'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
        ];

        return ['url' => '/api/payments/paymob/webhook?hmac='.($hmac ?? PaymobGateway::sign($obj, self::HMAC)),
            'body' => ['type' => 'TRANSACTION', 'obj' => $obj]];
    }

    public function test_booking_returns_a_checkout_link_and_the_signed_callback_marks_it_paid(): void
    {
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        Sanctum::actingAs($this->makePatient());

        $this->getJson('/api/payments/methods')->assertOk()->assertJsonPath('methods', ['card', 'wallet']);

        $res = $this->postJson('/api/calls', [
            'doctor_id' => $doctor->doctorProfile->id, 'duration_minutes' => 60,
            'scheduled_at' => '2026-12-14T10:00:00Z', 'method' => 'card',
        ])->assertCreated()->assertJsonPath('payment.status', 'pending');
        $this->assertStringContainsString('clientSecret=cs_test_123', $res->json('checkout_url'));
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Token test-secret') && $r['amount'] === 30000);

        $payment = Payment::first();

        // a forged callback changes nothing
        $bad = $this->paymobCallback($payment, true, 'forged');
        $this->postJson($bad['url'], $bad['body'])->assertForbidden();
        $this->assertSame('pending', $payment->fresh()->status);
        $this->getJson('/api/calls/'.$res->json('call.id'))->assertJsonPath('call.status', 'pending');

        $ok = $this->paymobCallback($payment, true);
        $this->postJson($ok['url'], $ok['body'])->assertOk();
        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('987654', PaymobGateway::transactionId($payment->gateway_ref));
        $this->assertNotNull($payment->paid_at);
        $this->getJson('/api/calls/'.$res->json('call.id'))->assertJsonPath('call.status', 'upcoming');
    }

    public function test_a_failed_callback_cancels_the_booking_and_frees_the_slot(): void
    {
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        Sanctum::actingAs($this->makePatient());
        $call = $this->postJson('/api/calls', [
            'doctor_id' => $doctor->doctorProfile->id, 'duration_minutes' => 60,
            'scheduled_at' => '2026-12-14T10:00:00Z', 'method' => 'wallet',
        ])->assertCreated()->json('call.id');

        $cb = $this->paymobCallback(Payment::first(), false);
        $this->postJson($cb['url'], $cb['body'])->assertOk();

        $this->assertSame('failed', Payment::first()->status);
        $this->getJson("/api/calls/{$call}")->assertJsonPath('call.status', 'cancelled');
        $this->getJson("/api/doctors/{$doctor->doctorProfile->id}/slots?date=2026-12-14")
            ->assertJsonPath('slots.0.available', true);
    }

    public function test_an_unpaid_booking_expires_and_the_cron_endpoint_needs_its_token(): void
    {
        config(['calma.cron_token' => 'cron-test-token']);
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        Sanctum::actingAs($this->makePatient());
        $this->postJson('/api/calls', [
            'doctor_id' => $doctor->doctorProfile->id, 'duration_minutes' => 60,
            'scheduled_at' => '2026-12-14T11:00:00Z', 'method' => 'card',
        ])->assertCreated();

        Carbon::setTestNow(now()->addMinutes(31));
        $this->postJson('/api/internal/payments/process')->assertNotFound();
        $this->postJson('/api/internal/payments/process', [], ['X-Cron-Token' => 'cron-test-token'])->assertOk();

        $this->assertSame('failed', Payment::first()->status);
        $this->assertDatabaseHas('calls', ['status' => 'cancelled']);
    }

    public function test_a_fawry_reference_waits_24_hours_before_it_expires(): void
    {
        config(['calma.paymob.integrations' => ['card' => '111', 'wallet' => '222', 'fawry' => '333']]);
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        Sanctum::actingAs($this->makePatient());

        $this->getJson('/api/payments/methods')->assertJsonPath('methods', ['card', 'wallet', 'fawry']);
        $this->postJson('/api/calls', [
            'doctor_id' => $doctor->doctorProfile->id, 'duration_minutes' => 30,
            'scheduled_at' => '2026-12-21T10:00:00Z', 'method' => 'fawry',
        ])->assertCreated()->assertJsonPath('payment.status', 'pending')->assertJsonPath('payment.amount', '150.00');
        Http::assertSent(fn ($r) => $r['payment_methods'] === [333]);

        Carbon::setTestNow(now()->addHours(5));
        $this->artisan('payments:process')->assertSuccessful();
        $this->assertSame('pending', Payment::first()->status);   // still waiting for the kiosk payment

        Carbon::setTestNow(now()->addHours(20));
        $this->artisan('payments:process')->assertSuccessful();
        $this->assertSame('failed', Payment::first()->status);
        $this->assertDatabaseHas('calls', ['status' => 'cancelled']);
    }
}
