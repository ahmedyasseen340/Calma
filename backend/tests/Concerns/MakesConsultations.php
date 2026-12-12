<?php

namespace Tests\Concerns;

use App\Models\DoctorProfile;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Shared builders for the v4 consultation tests (schedules, chats, calls, payments). */
trait MakesConsultations
{
    /** Monday 14 Dec 2026, 10:00 in Cairo (08:00 UTC). */
    protected function freezeMonday(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00', 'UTC'));
    }

    protected function makeDoctor(array $profile = [], string $status = 'active'): User
    {
        $user = User::factory()->create(['role' => 'doctor', 'name' => 'Sara Hassan', 'birth_date' => '1985-05-20']);
        DoctorProfile::create(array_merge([
            'user_id' => $user->id, 'specialization' => 'Psychiatry',
            'id_card_img' => 'id.jpg', 'certificate_img' => 'cert.jpg',
            'contact_links' => ['phones' => ['01012345678'], 'clinic_url' => null],
            'call_price' => 300, 'chat_price' => 100, 'photo' => 'doctors/photos/p.jpg', 'status' => $status,
        ], $profile));

        return $user->fresh();
    }

    protected function makePatient(string $name = 'Ali Mostafa'): User
    {
        $user = User::factory()->create(['role' => 'patient', 'name' => $name]);
        Patient::factory()->create(['user_id' => $user->id]);

        return $user->fresh();
    }

    /** Monday 12:00-14:00 Cairo, 60-minute calls: slots at 10:00 and 11:00 UTC on 14 Dec 2026. */
    protected function giveMondaySchedule(User $doctor): void
    {
        $doctor->doctorProfile->schedules()->create([
            'day_of_week' => 'mon', 'start_time' => '12:00', 'end_time' => '14:00', 'slot_minutes' => 60, 'is_active' => true,
        ]);
    }
}
