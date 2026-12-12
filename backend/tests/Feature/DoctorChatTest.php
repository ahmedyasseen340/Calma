<?php

namespace Tests\Feature;

use App\Models\DoctorChat;
use App\Models\DoctorPayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesConsultations;
use Tests\TestCase;

class DoctorChatTest extends TestCase
{
    use MakesConsultations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['calma.payments_driver' => 'fake', 'calma.free_chat_messages' => 2, 'calma.chat_access_days' => 7]);
    }

    public function test_patient_opens_one_chat_per_doctor(): void
    {
        $doctor = $this->makeDoctor();
        Sanctum::actingAs($this->makePatient());

        $id = $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])
            ->assertCreated()
            ->assertJsonPath('chat.status', 'active')
            ->assertJsonPath('chat.is_paid', false)
            ->assertJsonPath('chat.free_messages_left', 2)
            ->assertJsonPath('chat.doctor.name', 'Sara Hassan')
            ->json('chat.id');

        $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])
            ->assertOk()->assertJsonPath('chat.id', $id);
        $this->assertDatabaseCount('doctor_chats', 1);
    }

    public function test_a_pending_doctor_cannot_be_contacted(): void
    {
        $doctor = $this->makeDoctor([], 'pending');
        Sanctum::actingAs($this->makePatient());

        $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])->assertNotFound();
    }

    public function test_free_messages_then_the_patient_pays_the_chat_price_to_continue(): void
    {
        $doctor = $this->makeDoctor();
        $patient = $this->makePatient();
        Sanctum::actingAs($patient);
        $chat = $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])->json('chat.id');

        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'السلام عليكم'])->assertCreated();
        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'محتاج استشارة'])->assertCreated();
        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'تالت رسالة'])
            ->assertStatus(402)->assertJsonPath('requires_payment', true)->assertJsonPath('chat_price', '100.00');

        $this->postJson("/api/doctor-chats/{$chat}/pay", ['method' => 'vodafone_cash'])
            ->assertCreated()
            ->assertJsonPath('payment.type', 'chat')
            ->assertJsonPath('payment.status', 'paid')
            ->assertJsonPath('payment.amount', '100.00')
            ->assertJsonPath('payment.method', 'vodafone_cash')
            ->assertJsonPath('chat.is_paid', true);

        $model = DoctorChat::find($chat);
        $this->assertTrue($model->paid_until->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));
        $this->assertDatabaseHas('doctor_payouts', ['amount' => '100.00', 'status' => 'held']);
        $this->assertTrue(DoctorPayout::first()->due_at->isSameDay(now()->addDays(2)));

        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'تالت رسالة'])->assertCreated();
    }

    public function test_doctor_answers_reads_and_files_stay_private(): void
    {
        $doctor = $this->makeDoctor();
        $patient = $this->makePatient();
        Sanctum::actingAs($patient);
        $chat = $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])->json('chat.id');

        $msg = $this->post("/api/doctor-chats/{$chat}/messages", ['file' => UploadedFile::fake()->create('report.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('message.has_file', true)->assertJsonMissingPath('message.file_path')
            ->json('message.id');

        Sanctum::actingAs($doctor);
        $this->getJson('/api/doctor-chats')->assertOk()->assertJsonPath('data.0.unread_count', 1)
            ->assertJsonPath('data.0.patient.name', 'Ali Mostafa');
        $this->getJson("/api/doctor-chats/{$chat}/messages")->assertOk()->assertJsonPath('data.0.sender', 'patient');
        $this->getJson('/api/doctor-chats')->assertJsonPath('data.0.unread_count', 0);
        $this->get("/api/doctor-chats/{$chat}/messages/{$msg}/file")->assertOk();

        // the doctor can answer even when the patient has not paid
        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'أهلاً بيك'])->assertCreated()->assertJsonPath('message.sender', 'doctor');

        // somebody else sees nothing
        Sanctum::actingAs($this->makePatient('Other'));
        $this->getJson("/api/doctor-chats/{$chat}")->assertNotFound();
        $this->getJson("/api/doctor-chats/{$chat}/messages/{$msg}/file")->assertNotFound();
        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'x'])->assertNotFound();
    }

    public function test_doctor_closes_the_chat_and_a_message_needs_text_or_a_file(): void
    {
        $doctor = $this->makeDoctor();
        $patient = $this->makePatient();
        Sanctum::actingAs($patient);
        $chat = $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])->json('chat.id');
        $this->postJson("/api/doctor-chats/{$chat}/messages", [])->assertJsonValidationErrors('message');
        $this->postJson("/api/doctor-chats/{$chat}/close")->assertForbidden();

        Sanctum::actingAs($doctor);
        $this->postJson("/api/doctor-chats/{$chat}/close")->assertOk()->assertJsonPath('chat.status', 'closed');

        Sanctum::actingAs($patient);
        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'hello'])->assertStatus(409);
    }

    public function test_chat_cannot_be_paid_without_a_price_or_with_an_unknown_method(): void
    {
        $doctor = $this->makeDoctor(['chat_price' => null]);
        Sanctum::actingAs($this->makePatient());
        $chat = $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])->json('chat.id');

        $this->postJson("/api/doctor-chats/{$chat}/pay", ['method' => 'bitcoin'])->assertJsonValidationErrors('method');
        $this->postJson("/api/doctor-chats/{$chat}/pay", ['method' => 'card'])->assertStatus(422);
        $this->assertDatabaseCount('payments', 0);
    }
}
