<?php

namespace Tests\Feature;

use App\Models\Call;
use App\Models\DoctorPayout;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesConsultations;
use Tests\TestCase;

class CallBookingTest extends TestCase
{
    use MakesConsultations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['calma.payments_driver' => 'fake']);
        $this->freezeMonday();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function book(int $doctorId, string $at = '2026-12-14T10:00:00Z', string $type = 'video')
    {
        return $this->postJson('/api/calls', [
            'doctor_id' => $doctorId, 'type' => $type, 'scheduled_at' => $at, 'method' => 'card',
        ]);
    }

    public function test_patient_books_a_free_slot_and_pays_the_call_price(): void
    {
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        Sanctum::actingAs($this->makePatient());

        $this->book($doctor->doctorProfile->id)
            ->assertCreated()
            ->assertJsonPath('call.status', 'pending')
            ->assertJsonPath('call.type', 'video')
            ->assertJsonPath('call.payment.status', 'paid')
            ->assertJsonPath('payment.type', 'call')
            ->assertJsonPath('payment.amount', '300.00')
            ->assertJsonPath('payment.gateway', 'paymob');

        $this->assertDatabaseCount('doctor_chats', 1);   // the call lives inside the chat
        $this->assertDatabaseCount('doctor_payouts', 0); // created only when the call is completed

        // the slot is now taken
        $this->getJson("/api/doctors/{$doctor->doctorProfile->id}/slots?date=2026-12-14")
            ->assertJsonPath('slots.0.available', false)
            ->assertJsonPath('slots.1.available', true);
    }

    public function test_a_slot_cannot_be_booked_twice_or_outside_the_schedule(): void
    {
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        $id = $doctor->doctorProfile->id;

        Sanctum::actingAs($this->makePatient());
        $this->book($id)->assertCreated();

        Sanctum::actingAs($this->makePatient('Other'));
        $this->book($id)->assertJsonValidationErrors('scheduled_at');                         // taken
        $this->book($id, '2026-12-14T10:30:00Z')->assertJsonValidationErrors('scheduled_at'); // not a slot start
        $this->book($id, '2026-12-14T15:00:00Z')->assertJsonValidationErrors('scheduled_at'); // outside the hours
        $this->book($id, '2026-12-14T06:00:00Z')->assertJsonValidationErrors('scheduled_at'); // in the past
        $this->book($id, '2026-12-14T11:00:00Z')->assertCreated();
    }

    public function test_doctor_starts_and_ends_the_call_and_the_payout_is_due_two_days_later(): void
    {
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        $patient = $this->makePatient();
        Sanctum::actingAs($patient);
        $call = $this->book($doctor->doctorProfile->id)->json('call.id');

        Sanctum::actingAs($doctor);
        $this->getJson('/api/calls?upcoming=1')->assertOk()->assertJsonPath('data.0.id', $call);
        $this->postJson("/api/calls/{$call}/start")->assertStatus(409);           // too early (10:00 Cairo, call at 12:00)

        Carbon::setTestNow(Carbon::parse('2026-12-14 09:55:00', 'UTC'));
        Sanctum::actingAs($patient);
        $this->postJson("/api/calls/{$call}/start")->assertForbidden();          // only the doctor starts

        Sanctum::actingAs($doctor);
        $this->postJson("/api/calls/{$call}/start")->assertOk()->assertJsonPath('call.status', 'ongoing');

        Carbon::setTestNow(Carbon::parse('2026-12-14 10:50:00', 'UTC'));
        Sanctum::actingAs($patient);
        $this->postJson("/api/calls/{$call}/end")->assertOk()->assertJsonPath('call.status', 'completed');

        $payout = DoctorPayout::first();
        $this->assertSame('held', $payout->status);
        $this->assertSame('300.00', $payout->amount);
        $this->assertSame('2026-12-16 10:50:00', $payout->due_at->utc()->toDateTimeString());

        Sanctum::actingAs($doctor);
        $this->getJson('/api/doctor/payouts')->assertOk()
            ->assertJsonPath('summary.held', 300)
            ->assertJsonPath('payouts.data.0.status', 'held');

        // two days later the hourly job releases it
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00', 'UTC'));
        $this->artisan('payments:process')->assertSuccessful();
        $this->assertSame('released', $payout->fresh()->status);
        $this->getJson('/api/doctor/payouts')->assertJsonPath('summary.released', 300);
    }

    public function test_patient_cancels_early_enough_and_gets_the_money_back(): void
    {
        $doctor = $this->makeDoctor();
        $doctor->doctorProfile->schedules()->create(['day_of_week' => 'tue', 'start_time' => '12:00', 'end_time' => '13:00', 'slot_minutes' => 60]);
        Sanctum::actingAs($this->makePatient());

        $call = $this->book($doctor->doctorProfile->id, '2026-12-15T10:00:00Z')->json('call.id');
        $this->postJson("/api/calls/{$call}/cancel")->assertOk()->assertJsonPath('call.status', 'cancelled');
        $this->assertSame(Payment::STATUS_REFUNDED, Payment::first()->status);

        // a call less than 12 hours away cannot be cancelled by the patient
        $late = $this->book($doctor->doctorProfile->id, '2026-12-15T10:00:00Z')->assertCreated()->json('call.id');
        Carbon::setTestNow(Carbon::parse('2026-12-15 01:00:00', 'UTC'));
        $this->postJson("/api/calls/{$late}/cancel")->assertStatus(409);

        // the doctor can
        Sanctum::actingAs($doctor);
        $this->postJson("/api/calls/{$late}/cancel")->assertOk();
    }

    public function test_doctor_without_a_call_price_cannot_be_booked_and_strangers_see_nothing(): void
    {
        $doctor = $this->makeDoctor(['call_price' => null]);
        $this->giveMondaySchedule($doctor);
        Sanctum::actingAs($this->makePatient());
        $this->book($doctor->doctorProfile->id)->assertStatus(422);

        $doctor->doctorProfile->update(['call_price' => 250]);
        $call = $this->book($doctor->doctorProfile->id)->json('call.id');

        Sanctum::actingAs($this->makePatient('Stranger'));
        $this->getJson("/api/calls/{$call}")->assertNotFound();
        $this->getJson('/api/calls')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_hourly_job_marks_missed_calls_and_admin_can_refund(): void
    {
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        Sanctum::actingAs($this->makePatient());
        $call = $this->book($doctor->doctorProfile->id)->json('call.id');

        Carbon::setTestNow(Carbon::parse('2026-12-14 11:00:00', 'UTC'));
        $this->artisan('payments:process')->assertSuccessful();
        $this->assertSame(Call::STATUS_MISSED, Call::find($call)->status);

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $payment = Payment::first();
        $this->getJson('/api/admin/stats')->assertJsonPath('calls.missed', 1)->assertJsonPath('payments.paid_total', 300);
        $this->postJson("/api/admin/payments/{$payment->id}/refund")->assertOk()->assertJsonPath('payment.status', 'refunded');
        $this->postJson("/api/admin/payments/{$payment->id}/refund")->assertStatus(409);
    }
}
