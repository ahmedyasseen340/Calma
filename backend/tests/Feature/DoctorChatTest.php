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

/** "Start Free Trial" (2 days), "Your free trial has ended. Choose a plan", "My Subscriptions". */
class DoctorChatTest extends TestCase
{
    use MakesConsultations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['calma.payments_driver' => 'fake', 'calma.chat_trial_days' => 2, 'calma.chat_plan_months' => 1]);
        $this->freezeMonday();
    }

    public function test_patient_starts_the_free_trial_once_per_doctor(): void
    {
        $doctor = $this->makeDoctor();
        Sanctum::actingAs($this->makePatient());

        $id = $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])
            ->assertCreated()
            ->assertJsonPath('chat.state', 'trial')
            ->assertJsonPath('chat.can_send', true)
            ->assertJsonPath('chat.is_paid', false)
            ->assertJsonPath('chat.trial_seconds_left', 2 * 24 * 3600)
            ->assertJsonPath('chat.doctor.name', 'Sara Hassan')
            ->json('chat.id');

        $this->assertTrue(DoctorChat::find($id)->trial_ends_at->eq(now()->addDays(2)));

        // opening it again gives the same chat; the trial does not start over
        $this->travel(3)->days();
        $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])
            ->assertOk()->assertJsonPath('chat.id', $id)->assertJsonPath('chat.state', 'trial_ended');
        $this->assertDatabaseCount('doctor_chats', 1);
    }

    public function test_a_pending_doctor_cannot_be_contacted(): void
    {
        $doctor = $this->makeDoctor([], 'pending');
        Sanctum::actingAs($this->makePatient());

        $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])->assertNotFound();
    }

    public function test_after_the_trial_both_sides_wait_until_the_patient_pays_the_monthly_plan(): void
    {
        $doctor = $this->makeDoctor();
        $patient = $this->makePatient();
        Sanctum::actingAs($patient);
        $chat = $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])->json('chat.id');

        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'السلام عليكم'])->assertCreated();

        // two days later the trial is over
        $this->travel(2)->days();
        $this->travel(1)->minutes();
        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'لسه محتاج استشارة'])
            ->assertStatus(402)
            ->assertJsonPath('requires_payment', true)
            ->assertJsonPath('state', 'trial_ended')
            ->assertJsonPath('plans.0.plan', 'chat')
            ->assertJsonPath('plans.0.price', 100);

        Sanctum::actingAs($doctor);
        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'أهلاً'])->assertStatus(402);
        $this->getJson("/api/doctor-chats/{$chat}/messages")->assertOk()->assertJsonCount(1, 'data');   // the history stays

        Sanctum::actingAs($patient);
        $this->postJson("/api/doctor-chats/{$chat}/pay", ['method' => 'wallet'])
            ->assertCreated()
            ->assertJsonPath('payment.type', 'chat')
            ->assertJsonPath('payment.status', 'paid')
            ->assertJsonPath('payment.amount', '100.00')
            ->assertJsonPath('payment.method', 'wallet')
            ->assertJsonPath('chat.state', 'subscribed')
            ->assertJsonPath('chat.is_paid', true);

        $model = DoctorChat::find($chat);
        $this->assertTrue($model->paid_until->eq(now()->addMonthNoOverflow()));
        $this->assertDatabaseHas('doctor_payouts', ['amount' => '100.00', 'status' => 'held']);
        $this->assertTrue(DoctorPayout::first()->due_at->isSameDay(now()->addDays(2)));

        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'لسه محتاج استشارة'])->assertCreated();

        // paying again before the month ends adds one more month after the current one
        $this->postJson("/api/doctor-chats/{$chat}/pay", ['method' => 'card'])->assertCreated();
        $this->assertTrue($model->fresh()->paid_until->eq(now()->addMonthNoOverflow()->addMonthNoOverflow()));

        // "My Subscriptions"
        $this->getJson('/api/subscriptions')->assertOk()
            ->assertJsonCount(1, 'subscriptions')
            ->assertJsonPath('subscriptions.0.plan', 'chat')
            ->assertJsonPath('subscriptions.0.state', 'subscribed')
            ->assertJsonPath('subscriptions.0.doctor.name', 'Sara Hassan')
            ->assertJsonCount(2, 'payment_history')
            ->assertJsonPath('payment_history.0.plan', 'chat');

        // when the paid months end, the chat waits for a new payment again
        $this->travel(65)->days();
        $this->getJson("/api/doctor-chats/{$chat}")->assertOk()->assertJsonPath('chat.state', 'expired')->assertJsonPath('chat.can_send', false);
        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'x'])->assertStatus(402)->assertJsonPath('state', 'expired');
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

        // the doctor answers during the trial
        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'أهلاً بيك'])->assertCreated()->assertJsonPath('message.sender', 'doctor');
        $this->postJson("/api/doctor-chats/{$chat}/pay", ['method' => 'card'])->assertForbidden();   // only the patient pays

        // somebody else sees nothing
        Sanctum::actingAs($this->makePatient('Other'));
        $this->getJson("/api/doctor-chats/{$chat}")->assertNotFound();
        $this->getJson("/api/doctor-chats/{$chat}/messages/{$msg}/file")->assertNotFound();
        $this->postJson("/api/doctor-chats/{$chat}/messages", ['message' => 'x'])->assertNotFound();
    }

    public function test_a_message_needs_text_or_a_file(): void
    {
        $doctor = $this->makeDoctor();
        Sanctum::actingAs($this->makePatient());
        $chat = $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])->json('chat.id');

        $this->postJson("/api/doctor-chats/{$chat}/messages", [])->assertJsonValidationErrors('message');
    }

    public function test_chat_cannot_be_paid_without_a_price_or_with_an_unknown_method(): void
    {
        $doctor = $this->makeDoctor(['chat_price' => null]);
        Sanctum::actingAs($this->makePatient());
        $chat = $this->postJson('/api/doctor-chats', ['doctor_id' => $doctor->doctorProfile->id])->json('chat.id');

        $this->postJson("/api/doctor-chats/{$chat}/pay", ['method' => 'bitcoin'])->assertJsonValidationErrors('method');
        $this->postJson("/api/doctor-chats/{$chat}/pay", ['method' => 'instapay'])->assertJsonValidationErrors('method');
        $this->postJson("/api/doctor-chats/{$chat}/pay", ['method' => 'card'])->assertStatus(422);
        $this->assertDatabaseCount('payments', 0);
    }
}
