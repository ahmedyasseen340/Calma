<?php

namespace Tests\Feature;

use App\Models\DoctorProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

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
            'name' => 'Sara Hassan',
            'email' => 'sara@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'doctor',
            'birth_date' => '1985-05-20',
            'specialization' => 'Psychiatry',
            'contact_links' => ['phones' => ['01012345678'], 'clinic_url' => 'https://clinic.example.com'],
            'call_price' => '300',
            'chat_price' => '150',
            'bio' => 'استشاري طب نفسي',
            'photo' => UploadedFile::fake()->image('me.jpg'),
            'id_card_img' => UploadedFile::fake()->image('id.jpg'),
            'certificate_img' => UploadedFile::fake()->image('cert.jpg'),
        ], $override);
    }

    private function register(array $override = [])
    {
        return $this->post('/api/auth/register', $this->payload($override), ['Accept' => 'application/json']);
    }

    public function test_doctor_registers_with_phone_clinic_link_photo_and_bio(): void
    {
        $this->register()
            ->assertCreated()
            ->assertJsonPath('user.doctor_profile.contact_links.phones.0', '01012345678')
            ->assertJsonPath('user.doctor_profile.contact_links.clinic_url', 'https://clinic.example.com')
            ->assertJsonPath('user.doctor_profile.call_price', '300.00')
            ->assertJsonPath('user.doctor_profile.chat_price', '150.00')
            ->assertJsonPath('user.birth_date', '1985-05-20')
            ->assertJsonPath('user.doctor_profile.status', 'pending')
            ->assertJsonStructure(['user' => ['doctor_profile' => ['photo_url']]])
            ->assertJsonMissingPath('user.doctor_profile.photo');

        $profile = DoctorProfile::first();
        Storage::disk('public')->assertExists($profile->photo);   // visible to patients
        Storage::disk('local')->assertExists($profile->id_card_img); // private
    }

    public function test_clinic_link_and_bio_are_optional(): void
    {
        $this->register(['contact_links' => ['phones' => ['01012345678']], 'bio' => null, 'call_price' => null, 'chat_price' => null])->assertCreated();

        $this->assertNull(DoctorProfile::first()->contact_links['clinic_url']);
        $this->assertNull(DoctorProfile::first()->call_price);
        $this->assertNull(DoctorProfile::first()->bio);
    }

    public function test_bio_can_be_300_characters_but_not_301(): void
    {
        $this->register(['bio' => str_repeat('ب', 300)])->assertCreated();

        $this->register(['email' => 'other@example.com', 'bio' => str_repeat('ب', 301),
            'photo' => UploadedFile::fake()->image('me2.jpg'),
            'id_card_img' => UploadedFile::fake()->image('id2.jpg'),
            'certificate_img' => UploadedFile::fake()->image('c2.jpg')])
            ->assertUnprocessable()->assertJsonValidationErrors('bio');
    }

    public function test_photo_and_phone_are_required_and_validated(): void
    {
        $payload = $this->payload();
        unset($payload['photo']);
        $this->post('/api/auth/register', $payload, ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');

        $this->register(['photo' => UploadedFile::fake()->create('me.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');

        $this->register(['contact_links' => ['phones' => ['not-a-phone']]])
            ->assertUnprocessable()->assertJsonValidationErrors('contact_links.phones.0');

        $this->register(['contact_links' => ['phones' => []]])
            ->assertUnprocessable()->assertJsonValidationErrors('contact_links.phones');

        $this->register(['contact_links' => ['phones' => ['01012345678'], 'clinic_url' => 'not a link']])
            ->assertUnprocessable()->assertJsonValidationErrors('contact_links.clinic_url');

        $this->register(['call_price' => '-5'])
            ->assertUnprocessable()->assertJsonValidationErrors('call_price');
    }

    public function test_contact_links_can_be_a_json_string_or_the_short_phone_field(): void
    {
        $this->register(['contact_links' => '{"phones":["+201011112222"],"clinic_url":null}'])->assertCreated();
        $this->assertSame(['+201011112222'], DoctorProfile::first()->contact_links['phones']);

        $payload = $this->payload(['email' => 'short@example.com', 'phone' => '01033334444', 'clinic_url' => 'https://c.example.com']);
        unset($payload['contact_links']);
        $this->post('/api/auth/register', $payload, ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(['phones' => ['01033334444'], 'clinic_url' => 'https://c.example.com'], DoctorProfile::latest('id')->first()->contact_links);
    }

    public function test_a_doctor_must_be_older_than_16_too(): void
    {
        $this->register(['birth_date' => now()->subYears(15)->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('birth_date');
    }
}
