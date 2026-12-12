<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesConsultations;
use Tests\TestCase;

/** "Appointments & Pricing" (doctor) and "Book a Call" times (patient). */
class DoctorAvailabilityTest extends TestCase
{
    use MakesConsultations, RefreshDatabase;

    public function test_doctor_sets_the_whole_week_and_the_prices_at_once(): void
    {
        $doctor = $this->makeDoctor();
        Sanctum::actingAs($doctor);

        $this->putJson('/api/doctor/availability', [
            'availability' => [
                ['day_of_week' => 'mon', 'start_time' => '16:00', 'end_time' => '21:00'],
                ['day_of_week' => 'thu', 'start_time' => '09:30', 'end_time' => '12:00'],
            ],
            'call_price' => 350, 'chat_price' => 120,
        ])->assertOk()
            ->assertJsonPath('availability.0', ['day_of_week' => 'mon', 'available' => true, 'start_time' => '16:00', 'end_time' => '21:00'])
            ->assertJsonPath('availability.1.available', false)
            ->assertJsonPath('availability.3.start_time', '09:30')
            ->assertJsonPath('plans.0.price', 120)
            ->assertJsonPath('plans.1.price', 350)
            ->assertJsonPath('plans.2.price', 175)
            ->assertJsonPath('timezone', 'Africa/Cairo');

        // sending the week again replaces it; a day left out is "Unavailable"
        $this->postJson('/api/doctor/availability', [
            'availability' => [['day_of_week' => 'sat', 'start_time' => '10:00', 'end_time' => '11:00']],
        ])->assertOk();

        $this->getJson('/api/doctor/availability')->assertOk()
            ->assertJsonPath('availability.0.available', false)
            ->assertJsonPath('availability.5', ['day_of_week' => 'sat', 'available' => true, 'start_time' => '10:00', 'end_time' => '11:00'])
            ->assertJsonPath('call_price', '350.00');   // prices not sent stay as they were

        // sending only the prices keeps the week
        $this->putJson('/api/doctor/availability', ['chat_price' => 90])->assertOk()->assertJsonPath('availability.5.available', true);
        $this->assertSame(1, $doctor->doctorProfile->schedules()->count());

        // an empty list makes the doctor unavailable all week
        $this->putJson('/api/doctor/availability', ['availability' => []])->assertOk();
        $this->assertSame(0, $doctor->doctorProfile->schedules()->count());
    }

    public function test_times_and_prices_must_make_sense(): void
    {
        Sanctum::actingAs($this->makeDoctor());
        $day = fn (array $o = []) => ['availability' => [array_merge(['day_of_week' => 'sun', 'start_time' => '10:00', 'end_time' => '12:00'], $o)]];

        $this->putJson('/api/doctor/availability', $day(['end_time' => '09:00']))->assertJsonValidationErrors('availability.0.end_time');
        $this->putJson('/api/doctor/availability', $day(['end_time' => '10:20']))->assertJsonValidationErrors('availability.0.end_time');
        $this->putJson('/api/doctor/availability', $day(['start_time' => '25:00']))->assertJsonValidationErrors('availability.0.start_time');
        $this->putJson('/api/doctor/availability', $day(['day_of_week' => 'xyz']))->assertJsonValidationErrors('availability.0.day_of_week');
        $this->putJson('/api/doctor/availability', ['availability' => [
            ['day_of_week' => 'sun', 'start_time' => '10:00', 'end_time' => '12:00'],
            ['day_of_week' => 'sun', 'start_time' => '14:00', 'end_time' => '16:00'],
        ]])->assertJsonValidationErrors('availability.1.day_of_week');
        $this->putJson('/api/doctor/availability', ['call_price' => 0])->assertJsonValidationErrors('call_price');
        $this->putJson('/api/doctor/availability', ['chat_price' => 'free'])->assertJsonValidationErrors('chat_price');
    }

    public function test_only_a_doctor_uses_it(): void
    {
        Sanctum::actingAs($this->makePatient());
        $this->getJson('/api/doctor/availability')->assertForbidden();
        $this->putJson('/api/doctor/availability', ['call_price' => 100])->assertForbidden();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->makeDoctor([], 'pending'));
        $this->getJson('/api/doctor/availability')->assertForbidden();
    }

    public function test_patient_sees_start_times_every_30_minutes_in_utc(): void
    {
        $this->freezeMonday();
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);   // Monday 12:00-14:00 Cairo
        Sanctum::actingAs($this->makePatient());

        $id = $doctor->doctorProfile->id;

        // a 1-hour call can start at 12:00, 12:30 and 13:00 Cairo
        $this->getJson("/api/doctors/{$id}/slots?date=2026-12-14")->assertOk()
            ->assertJsonPath('duration_minutes', 60)
            ->assertJsonPath('price', 300)
            ->assertJsonCount(3, 'slots')
            ->assertJsonPath('slots.0.starts_at', '2026-12-14T10:00:00Z')
            ->assertJsonPath('slots.0.local_time', '12:00')
            ->assertJsonPath('slots.1.local_time', '12:30')
            ->assertJsonPath('slots.2.ends_at', '2026-12-14T12:00:00Z')
            ->assertJsonPath('slots.0.available', true);

        // a 30-minute call has four start times and costs half
        $this->getJson("/api/doctors/{$id}/slots?date=2026-12-14&duration=30")->assertOk()
            ->assertJsonPath('price', 150)
            ->assertJsonCount(4, 'slots')
            ->assertJsonPath('slots.3.local_time', '13:30');

        $this->getJson("/api/doctors/{$id}/slots?date=2026-12-14&duration=45")->assertJsonValidationErrors('duration');
        $this->getJson("/api/doctors/{$id}/slots?date=2026-12-15")->assertOk()->assertJsonCount(0, 'slots');
        $this->getJson("/api/doctors/{$id}/slots?date=2026-12-01")->assertJsonValidationErrors('date');
    }
}
