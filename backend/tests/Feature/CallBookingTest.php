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

/** "Book a Call" (30 min or 1 hour, voice), "Calls History", the doctor's "My Appointments". */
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

    private function book(int $doctorId, string $at = '2026-12-14T10:00:00Z', int $minutes = 60, string $method = 'card')
    {
        return $this->postJson('/api/calls', [
            'doctor_id' => $doctorId, 'duration_minutes' => $minutes, 'scheduled_at' => $at, 'method' => $method,
        ]);
    }

    public function test_patient_books_a_one_hour_voice_call_and_it_becomes_upcoming_when_paid(): void
    {
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        Sanctum::actingAs($this->makePatient());

        $this->book($doctor->doctorProfile->id)
            ->assertCreated()
            ->assertJsonPath('call.status', 'upcoming')
            ->assertJsonPath('call.type', 'voice')
            ->assertJsonPath('call.duration_minutes', 60)
            ->assertJsonPath('call.doctor.specialization', 'General Psychiatry')
            ->assertJsonPath('call.payment.status', 'paid')
            ->assertJsonPath('payment.type', 'call')
            ->assertJsonPath('payment.amount', '300.00')
            ->assertJsonPath('payment.method', 'card')
            ->assertJsonPath('payment.gateway', 'paymob');

        $this->assertDatabaseCount('doctor_chats', 1);   // the call lives inside the chat (which starts its free trial)
        $this->assertDatabaseCount('doctor_payouts', 0); // created only when the call is completed

        // 12:00 and 12:30 overlap the booked hour; 13:00 is still free
        $this->getJson("/api/doctors/{$doctor->doctorProfile->id}/slots?date=2026-12-14")
            ->assertJsonPath('slots.0.available', false)
            ->assertJsonPath('slots.1.available', false)
            ->assertJsonPath('slots.2.available', true);
    }

    public function test_a_30_minute_call_costs_half_and_takes_half_the_time(): void
    {
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        Sanctum::actingAs($this->makePatient());

        $this->book($doctor->doctorProfile->id, '2026-12-14T11:30:00Z', 30)
            ->assertCreated()
            ->assertJsonPath('call.duration_minutes', 30)
            ->assertJsonPath('payment.amount', '150.00');

        $this->getJson("/api/doctors/{$doctor->doctorProfile->id}/slots?date=2026-12-14&duration=30")
            ->assertJsonPath('slots.2.available', true)    // 13:00 Cairo
            ->assertJsonPath('slots.3.available', false);  // 13:30 Cairo (booked)

        $this->book($doctor->doctorProfile->id, '2026-12-14T10:00:00Z', 45)->assertJsonValidationErrors('duration_minutes');
        $this->book($doctor->doctorProfile->id, '2026-12-14T11:30:00Z', 60)->assertJsonValidationErrors('scheduled_at'); // runs past 14:00
    }

    public function test_a_time_cannot_be_booked_twice_or_outside_the_hours(): void
    {
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        $id = $doctor->doctorProfile->id;

        Sanctum::actingAs($this->makePatient());
        $this->book($id)->assertCreated();

        Sanctum::actingAs($this->makePatient('Other'));
        $this->book($id)->assertJsonValidationErrors('scheduled_at');                         // taken
        $this->book($id, '2026-12-14T10:30:00Z')->assertJsonValidationErrors('scheduled_at'); // overlaps the taken hour
        $this->book($id, '2026-12-14T11:15:00Z')->assertJsonValidationErrors('scheduled_at'); // not on the half hour
        $this->book($id, '2026-12-14T15:00:00Z')->assertJsonValidationErrors('scheduled_at'); // outside the hours
        $this->book($id, '2026-12-14T06:00:00Z')->assertJsonValidationErrors('scheduled_at'); // in the past
        $this->book($id, '2026-12-14T11:00:00Z')->assertCreated();
    }

    public function test_fawry_is_only_for_calls_at_least_24_hours_ahead(): void
    {
        config(['calma.payments_driver' => 'fake']);
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        Sanctum::actingAs($this->makePatient());

        $this->book($doctor->doctorProfile->id, '2026-12-14T10:00:00Z', 60, 'fawry')->assertJsonValidationErrors('method');
        $this->book($doctor->doctorProfile->id, '2026-12-21T10:00:00Z', 60, 'fawry')->assertCreated()
            ->assertJsonPath('payment.method', 'fawry');
        $this->book($doctor->doctorProfile->id, '2026-12-14T10:00:00Z', 60, 'instapay')->assertJsonValidationErrors('method');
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
        $this->getJson('/api/calls?date=2026-12-14')->assertOk()
            ->assertJsonPath('summary.total', 1)->assertJsonPath('summary.left', 1);   // "1 call · 1 left"
        $this->postJson("/api/calls/{$call}/start")->assertStatus(409);           // too early (10:00 Cairo, call at 12:00)

        Carbon::setTestNow(Carbon::parse('2026-12-14 09:55:00', 'UTC'));
        Sanctum::actingAs($patient);
        $this->postJson("/api/calls/{$call}/start")->assertForbidden();          // only the doctor starts

        Sanctum::actingAs($doctor);
        $this->postJson("/api/calls/{$call}/start")->assertOk()->assertJsonPath('call.status', 'ongoing');

        Carbon::setTestNow(Carbon::parse('2026-12-14 10:50:00', 'UTC'));
        Sanctum::actingAs($patient);
        $this->postJson("/api/calls/{$call}/end")->assertOk()
            ->assertJsonPath('call.status', 'completed')
            ->assertJsonPath('call.talked_minutes', 55);   // "55 min" in Calls History

        $this->getJson('/api/calls?status=completed')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/calls?status=missed')->assertOk()->assertJsonCount(0, 'data');

        $payout = DoctorPayout::first();
        $this->assertSame('held', $payout->status);
        $this->assertSame('300.00', $payout->amount);
        $this->assertSame('2026-12-16 10:50:00', $payout->due_at->utc()->toDateTimeString());

        Sanctum::actingAs($doctor);
        $this->getJson('/api/calls?date=2026-12-14')->assertJsonPath('summary.total', 1)->assertJsonPath('summary.left', 0);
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
        $doctor->doctorProfile->schedules()->create(['day_of_week' => 'tue', 'start_time' => '12:00', 'end_time' => '13:00']);
        Sanctum::actingAs($this->makePatient());

        $call = $this->book($doctor->doctorProfile->id, '2026-12-15T10:00:00Z')->json('call.id');
        $this->postJson("/api/calls/{$call}/cancel")->assertOk()->assertJsonPath('call.status', 'cancelled');
        $this->assertSame(Payment::STATUS_REFUNDED, Payment::first()->status);
        $this->getJson('/api/calls?status=cancelled')->assertJsonCount(1, 'data');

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
