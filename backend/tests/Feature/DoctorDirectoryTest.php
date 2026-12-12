<?php

namespace Tests\Feature;

use App\Models\DoctorProfile;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** "Doctors" (search by name or specialty) and "Doctor Profile" (About, plans, availability). */
class DoctorDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function doctor(string $status, string $specialization = 'General Psychiatry', string $first = 'Sara'): DoctorProfile
    {
        $u = User::factory()->create(['role' => 'doctor', 'first_name' => $first, 'last_name' => 'Hassan', 'birth_date' => '1985-05-20']);

        return DoctorProfile::create([
            'user_id' => $u->id, 'specialization' => $specialization,
            'national_id_front' => 'private/id.jpg', 'national_id_back' => 'private/id-back.jpg', 'certificate_img' => 'private/cert.jpg',
            'phone' => '01012345678', 'clinic_url' => 'https://clinic.example.com',
            'photo' => 'doctors/photos/p.jpg', 'bio' => 'bio text', 'status' => $status,
            'call_price' => 300, 'chat_price' => 100,
        ]);
    }

    private function asPatient(): void
    {
        $u = User::factory()->create(['role' => 'patient']);
        Patient::factory()->create(['user_id' => $u->id]);
        Sanctum::actingAs($u);
    }

    public function test_patient_sees_only_active_doctors(): void
    {
        $this->doctor('active', 'General Psychiatry', 'Active');
        $this->doctor('pending', 'General Psychiatry', 'Pending');
        $this->doctor('rejected', 'General Psychiatry', 'Rejected');
        $this->asPatient();

        $response = $this->getJson('/api/doctors')->assertOk()->assertJsonCount(1, 'data');

        $this->assertSame('Active Hassan', $response->json('data.0.name'));
        $this->assertStringNotContainsString('Pending', $response->getContent());
        $this->assertStringNotContainsString('Rejected', $response->getContent());
    }

    public function test_the_card_has_the_contact_info_and_nothing_private(): void
    {
        $this->doctor('active');
        $this->asPatient();

        $response = $this->getJson('/api/doctors')->assertOk();

        $doctor = $response->json('data.0');
        $this->assertSame(['id', 'name', 'specialization', 'bio', 'phone', 'clinic_url', 'call_price', 'chat_price', 'photo_url'], array_keys($doctor));
        $this->assertSame('01012345678', $doctor['phone']);
        $this->assertSame('https://clinic.example.com', $doctor['clinic_url']);

        foreach (['birth_date', 'status', 'private/id', 'private/cert.jpg', 'email', '1985', 'national_id'] as $secret) {
            $this->assertStringNotContainsString($secret, $response->getContent());
        }
    }

    public function test_search_by_name_or_specialty_and_filter_by_specialty(): void
    {
        $this->doctor('active', 'Child & Adolescent Psychiatry', 'Mona');
        $this->doctor('active', 'Addiction Psychiatry', 'Karim');
        $this->asPatient();

        $this->getJson('/api/doctors?search=mona')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Mona Hassan');
        $this->getJson('/api/doctors?search=KARIM HAS')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Karim Hassan');
        $this->getJson('/api/doctors?search=addiction')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Karim Hassan');
        $this->getJson('/api/doctors?search=psychiatry')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/doctors?specialization='.urlencode('Child & Adolescent Psychiatry'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Mona Hassan');
        $this->getJson('/api/doctors')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_the_profile_shows_the_trial_the_plans_and_the_week(): void
    {
        $active = $this->doctor('active');
        $active->schedules()->create(['day_of_week' => 'mon', 'start_time' => '16:00', 'end_time' => '21:00']);
        $pending = $this->doctor('pending');
        $this->asPatient();

        $response = $this->getJson("/api/doctors/{$active->id}")->assertOk()
            ->assertJsonPath('doctor.specialization', 'General Psychiatry')
            ->assertJsonPath('doctor.free_trial_days', 2)
            ->assertJsonPath('doctor.plans.0.plan', 'chat')
            ->assertJsonPath('doctor.plans.0.price', 100)
            ->assertJsonPath('doctor.plans.1.plan', 'call_60')
            ->assertJsonPath('doctor.plans.1.price', 300)
            ->assertJsonPath('doctor.plans.2.plan', 'call_30')
            ->assertJsonPath('doctor.plans.2.price', 150)
            ->assertJsonCount(7, 'doctor.availability')
            ->assertJsonPath('doctor.availability.0', ['day_of_week' => 'mon', 'available' => true, 'start_time' => '16:00', 'end_time' => '21:00'])
            ->assertJsonPath('doctor.availability.1.available', false);

        $this->assertStringNotContainsString('private/', $response->getContent());
        $this->getJson("/api/doctors/{$pending->id}")->assertNotFound();
    }

    public function test_only_patients_can_browse_doctors(): void
    {
        $this->getJson('/api/doctors')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->getJson('/api/doctors')->assertForbidden();
    }
}
