<?php

namespace Tests\Concerns;

use App\Models\DoctorProfile;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Shared builders for the consultation tests (availability, doctor chats, calls, payments). */
trait MakesConsultations
{
    /** Monday 14 Dec 2026, 10:00 in Cairo (08:00 UTC). */
    protected function freezeMonday(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00:00', 'UTC'));
    }

    protected function makeDoctor(array $profile = [], string $status = 'active'): User
    {
        $user = User::factory()->create(['role' => 'doctor', 'first_name' => 'Sara', 'last_name' => 'Hassan', 'birth_date' => '1985-05-20']);
        DoctorProfile::create(array_merge([
            'user_id' => $user->id, 'specialization' => 'General Psychiatry',
            'national_id_front' => 'id-front.jpg', 'national_id_back' => 'id-back.jpg', 'certificate_img' => 'cert.jpg',
            'phone' => '01012345678', 'clinic_url' => null,
            'call_price' => 300, 'chat_price' => 100, 'photo' => 'doctors/photos/p.jpg', 'status' => $status,
            'submitted_at' => now(),
        ], $profile));

        return $user->fresh();
    }

    protected function makePatient(string $first = 'Ali', string $last = 'Mostafa'): User
    {
        $user = User::factory()->create(['role' => 'patient', 'first_name' => $first, 'last_name' => $last]);
        Patient::factory()->create(['user_id' => $user->id]);

        return $user->fresh();
    }

    /** Monday 12:00-14:00 Cairo: 60-minute calls can start at 10:00, 10:30 and 11:00 UTC on 14 Dec 2026. */
    protected function giveMondaySchedule(User $doctor): void
    {
        $doctor->doctorProfile->schedules()->create([
            'day_of_week' => 'mon', 'start_time' => '12:00', 'end_time' => '14:00',
        ]);
    }
}
