<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesConsultations;
use Tests\TestCase;

class DoctorScheduleTest extends TestCase
{
    use MakesConsultations, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_doctor_adds_edits_lists_and_deletes_working_hours(): void
    {
        Sanctum::actingAs($this->makeDoctor());

        $id = $this->postJson('/api/doctor/schedules', [
            'day_of_week' => 'sat', 'start_time' => '10:00', 'end_time' => '14:00', 'slot_minutes' => 45,
        ])->assertCreated()
            ->assertJsonPath('schedule.start_time', '10:00')
            ->assertJsonPath('schedule.is_active', true)
            ->json('schedule.id');

        $this->postJson("/api/doctor/schedules/{$id}", ['end_time' => '16:00', 'is_active' => false])
            ->assertOk()->assertJsonPath('schedule.end_time', '16:00')->assertJsonPath('schedule.is_active', false);

        $this->getJson('/api/doctor/schedules')->assertOk()->assertJsonCount(1, 'schedules')
            ->assertJsonPath('timezone', 'Africa/Cairo');

        $this->deleteJson("/api/doctor/schedules/{$id}")->assertOk();
        $this->assertDatabaseCount('doctor_schedules', 0);
    }

    public function test_times_must_make_sense_and_not_overlap(): void
    {
        Sanctum::actingAs($this->makeDoctor());
        $ok = ['day_of_week' => 'sun', 'start_time' => '10:00', 'end_time' => '12:00', 'slot_minutes' => 30];

        $this->postJson('/api/doctor/schedules', ['day_of_week' => 'friday'] + $ok)->assertJsonValidationErrors('day_of_week');
        $this->postJson('/api/doctor/schedules', ['end_time' => '09:00'] + $ok)->assertJsonValidationErrors('end_time');
        $this->postJson('/api/doctor/schedules', ['slot_minutes' => 5] + $ok)->assertJsonValidationErrors('slot_minutes');
        $this->postJson('/api/doctor/schedules', ['end_time' => '10:20'] + $ok)->assertJsonValidationErrors('slot_minutes');

        $this->postJson('/api/doctor/schedules', $ok)->assertCreated();
        $this->postJson('/api/doctor/schedules', ['start_time' => '11:00', 'end_time' => '13:00'] + $ok)
            ->assertJsonValidationErrors('start_time');
        $this->postJson('/api/doctor/schedules', ['start_time' => '12:00', 'end_time' => '13:00'] + $ok)->assertCreated(); // touching is fine
    }

    public function test_a_doctor_cannot_touch_another_doctors_schedule_and_patients_cannot_edit(): void
    {
        $a = $this->makeDoctor();
        $this->giveMondaySchedule($a);
        $schedule = $a->doctorProfile->schedules()->first();

        $b = User::factory()->create(['role' => 'doctor']);
        $b->doctorProfile()->create(['specialization' => 'x', 'id_card_img' => 'i', 'certificate_img' => 'c', 'status' => 'active']);
        Sanctum::actingAs($b);
        $this->postJson("/api/doctor/schedules/{$schedule->id}", ['slot_minutes' => 30])->assertNotFound();
        $this->deleteJson("/api/doctor/schedules/{$schedule->id}")->assertNotFound();

        Sanctum::actingAs($this->makePatient());
        $this->getJson('/api/doctor/schedules')->assertForbidden();
    }

    public function test_patient_sees_the_schedule_and_free_slots_in_utc(): void
    {
        $this->freezeMonday();
        $doctor = $this->makeDoctor();
        $this->giveMondaySchedule($doctor);
        Sanctum::actingAs($this->makePatient());

        $id = $doctor->doctorProfile->id;
        $this->getJson("/api/doctors/{$id}")->assertOk()
            ->assertJsonPath('doctor.call_price', '300.00')
            ->assertJsonPath('doctor.schedules.0.day_of_week', 'mon');

        $this->getJson("/api/doctors/{$id}/slots?date=2026-12-14")->assertOk()
            ->assertJsonCount(2, 'slots')
            ->assertJsonPath('slots.0.starts_at', '2026-12-14T10:00:00Z')
            ->assertJsonPath('slots.0.local_time', '12:00')
            ->assertJsonPath('slots.1.ends_at', '2026-12-14T12:00:00Z')
            ->assertJsonPath('slots.0.available', true);

        $this->getJson("/api/doctors/{$id}/slots?date=2026-12-15")->assertOk()->assertJsonCount(0, 'slots');
        $this->getJson("/api/doctors/{$id}/slots?date=2026-12-01")->assertJsonValidationErrors('date');
    }
}
