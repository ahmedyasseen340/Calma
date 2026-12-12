<?php

namespace Tests\Feature;

use App\Models\DoctorProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** "Doctor Registration" steps 1-6: personal info, specialty, contact info, documents, availability, review. */
class DoctorRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'first_name' => 'Sara', 'last_name' => 'Hassan',
            'email' => 'sara@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'doctor',
            'birth_date' => '1985-05-20',
            'specialization' => 'Depression & Mood Disorders',
            'phone' => '+201001234567',
            'clinic_url' => 'https://clinic.example.com',
            'bio' => 'استشاري طب نفسي',
            'national_id_front' => UploadedFile::fake()->image('id-front.jpg'),
            'national_id_back' => UploadedFile::fake()->image('id-back.jpg'),
            'certificate_img' => UploadedFile::fake()->create('cert.pdf', 100, 'application/pdf'),
            'photo' => UploadedFile::fake()->image('me.jpg'),
            'availability' => [
                ['day_of_week' => 'mon', 'start_time' => '16:00', 'end_time' => '21:00'],
                ['day_of_week' => 'wed', 'start_time' => '10:00', 'end_time' => '14:00'],
            ],
            'call_price' => '300',
            'chat_price' => '150',
        ], $override);
    }

    private function register(array $override = [])
    {
        return $this->post('/api/auth/register', $this->payload($override), ['Accept' => 'application/json']);
    }

    public function test_doctor_registers_with_every_step_and_waits_for_approval(): void
    {
        $this->register()
            ->assertCreated()
            ->assertJsonPath('user.name', 'Sara Hassan')
            ->assertJsonPath('user.birth_date', '1985-05-20')
            ->assertJsonPath('user.doctor_profile.specialization', 'Depression & Mood Disorders')
            ->assertJsonPath('user.doctor_profile.phone', '+201001234567')
            ->assertJsonPath('user.doctor_profile.clinic_url', 'https://clinic.example.com')
            ->assertJsonPath('user.doctor_profile.call_price', '300.00')
            ->assertJsonPath('user.doctor_profile.chat_price', '150.00')
            ->assertJsonPath('user.doctor_profile.status', 'pending')
            ->assertJsonStructure(['user' => ['doctor_profile' => ['photo_url', 'submitted_at']]])
            ->assertJsonMissingPath('user.doctor_profile.photo')
            ->assertJsonMissingPath('user.doctor_profile.national_id_front');

        $profile = DoctorProfile::first();
        Storage::disk('public')->assertExists($profile->photo);              // visible to patients
        Storage::disk('local')->assertExists($profile->national_id_front);   // private
        Storage::disk('local')->assertExists($profile->national_id_back);
        Storage::disk('local')->assertExists($profile->certificate_img);     // a PDF is fine
        $this->assertNotNull($profile->submitted_at);
        $this->assertSame(['mon', 'wed'], $profile->schedules()->orderBy('id')->pluck('day_of_week')->all());
    }

    public function test_clinic_link_and_bio_are_optional(): void
    {
        $this->register(['clinic_url' => null, 'bio' => null])->assertCreated();

        $this->assertNull(DoctorProfile::first()->clinic_url);
        $this->assertNull(DoctorProfile::first()->bio);
    }

    public function test_bio_can_be_300_characters_but_not_301(): void
    {
        $this->register(['bio' => str_repeat('ب', 300)])->assertCreated();

        $this->register(['email' => 'other@example.com', 'bio' => str_repeat('ب', 301)])
            ->assertUnprocessable()->assertJsonValidationErrors('bio');
    }

    public function test_documents_photo_phone_and_specialty_are_required_and_validated(): void
    {
        foreach (['photo', 'national_id_front', 'national_id_back', 'certificate_img', 'phone', 'specialization'] as $field) {
            $payload = $this->payload();
            unset($payload[$field]);
            $this->post('/api/auth/register', $payload, ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        $this->register(['photo' => UploadedFile::fake()->create('me.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->register(['phone' => 'not-a-phone'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->register(['clinic_url' => 'not a link'])->assertUnprocessable()->assertJsonValidationErrors('clinic_url');
        $this->register(['specialization' => 'Cardiology'])->assertUnprocessable()->assertJsonValidationErrors('specialization');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_availability_and_prices_are_required_and_must_make_sense(): void
    {
        $this->register(['availability' => null])->assertUnprocessable()->assertJsonValidationErrors('availability');
        $this->register(['call_price' => null])->assertUnprocessable()->assertJsonValidationErrors('call_price');
        $this->register(['chat_price' => '-5'])->assertUnprocessable()->assertJsonValidationErrors('chat_price');

        // end before start, the same day twice, a range shorter than the shortest call
        $this->register(['availability' => [['day_of_week' => 'mon', 'start_time' => '16:00', 'end_time' => '15:00']]])
            ->assertUnprocessable()->assertJsonValidationErrors('availability.0.end_time');
        $this->register(['availability' => [
            ['day_of_week' => 'mon', 'start_time' => '10:00', 'end_time' => '12:00'],
            ['day_of_week' => 'mon', 'start_time' => '16:00', 'end_time' => '18:00'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('availability.1.day_of_week');
        $this->register(['availability' => [['day_of_week' => 'mon', 'start_time' => '16:00', 'end_time' => '16:15']]])
            ->assertUnprocessable()->assertJsonValidationErrors('availability.0.end_time');
        $this->register(['availability' => [['day_of_week' => 'someday', 'start_time' => '16:00', 'end_time' => '18:00']]])
            ->assertUnprocessable()->assertJsonValidationErrors('availability.0.day_of_week');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('doctor_profiles', 0);
    }

    public function test_a_doctor_must_be_older_than_16_too(): void
    {
        $this->register(['birth_date' => now()->subYears(15)->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('birth_date');
    }
}
