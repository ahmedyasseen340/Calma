<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The live database (Supabase) already has data in the old shape.
 * The two new migrations must keep it: names, birth dates, ID cards, clinic phones and links, voice notes,
 * and rolling them back must give the old shape back with the same data.
 */
class FigmaSchemaMigrationTest extends TestCase
{
    public function test_the_new_migrations_keep_existing_data_and_roll_back(): void
    {
        Artisan::call('migrate:fresh');
        Artisan::call('migrate:rollback', ['--step' => 2]);
        $this->assertTrue(Schema::hasColumn('patients', 'dob'));

        $now = now();
        $patientUser = DB::table('users')->insertGetId(['first_name' => 'Mona', 'last_name' => 'Adel', 'email' => 'mona@example.com',
            'password' => 'x', 'role' => 'patient', 'created_at' => $now, 'updated_at' => $now]);
        $doctorUser = DB::table('users')->insertGetId(['first_name' => 'Omar', 'last_name' => 'Said', 'email' => 'omar@example.com',
            'password' => 'x', 'role' => 'doctor', 'created_at' => '2026-11-01 09:00:00', 'updated_at' => $now]);
        $patient = DB::table('patients')->insertGetId(['user_id' => $patientUser, 'dob' => '2000-03-04', 'gender' => 'female',
            'marital_status' => 'single']);
        DB::table('doctor_profiles')->insert(['user_id' => $doctorUser, 'specialization' => 'General Psychiatry', 'dob' => '1980-01-02',
            'id_card_img' => 'doctors/id_cards/a.jpg', 'certificate_img' => 'b', 'phone' => '01000000000', 'clinic_url' => 'https://clinic.example.com',
            'status' => 'active']);
        DB::table('chat_messages')->insert(['patient_id' => $patient, 'message' => 'hi', 'audio_path' => 'voice/1.m4a',
            'emotion' => 'sad', 'emotion_score' => 0.8]);
        DB::table('posts')->insert(['user_id' => $patientUser, 'content' => 'old post', 'created_at' => $now]);

        Artisan::call('migrate');

        // users: first and last name stay, birth_date moves here
        $mona = DB::table('users')->find($patientUser);
        $this->assertSame('Mona', $mona->first_name);
        $this->assertSame('Adel', $mona->last_name);
        $this->assertSame('2000-03-04', substr($mona->birth_date, 0, 10));
        $this->assertSame('1980-01-02', substr(DB::table('users')->find($doctorUser)->birth_date, 0, 10));
        $this->assertFalse(Schema::hasColumn('users', 'name'));
        $this->assertFalse(Schema::hasColumn('patients', 'dob'));
        $this->assertFalse(Schema::hasColumn('doctor_profiles', 'dob'));

        // doctor_profiles: the ID card becomes the front side, the phone and link stay as they were
        $doctor = DB::table('doctor_profiles')->first();
        $this->assertSame('doctors/id_cards/a.jpg', $doctor->national_id_front);
        $this->assertNull($doctor->national_id_back);
        $this->assertSame('01000000000', $doctor->phone);
        $this->assertSame('https://clinic.example.com', $doctor->clinic_url);
        $this->assertSame('2026-11-01 09:00:00', substr($doctor->submitted_at, 0, 19));
        $this->assertFalse(Schema::hasColumn('doctor_profiles', 'id_card_img'));
        $this->assertFalse(Schema::hasColumn('doctor_profiles', 'contact_links'));

        $voice = DB::table('chat_messages')->first();
        $this->assertSame('voice/1.m4a', $voice->voice_path);
        $this->assertSame('sad', json_decode($voice->voice_analysis, true)['emotion']);

        $this->assertTrue(Schema::hasColumn('posts', 'updated_at'));
        $this->assertNull(DB::table('posts')->first()->updated_at);

        foreach (['doctor_schedules', 'doctor_chats', 'doctor_chat_messages', 'calls', 'payments', 'doctor_payouts', 'account_deletions'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        $this->assertTrue(Schema::hasColumns('calls', ['chat_id', 'duration_minutes', 'status', 'scheduled_at']));
        $this->assertFalse(Schema::hasColumn('calls', 'type'));
        $this->assertTrue(Schema::hasColumns('doctor_chats', ['trial_ends_at', 'paid_until']));

        // and back again
        Artisan::call('migrate:rollback', ['--step' => 2]);
        $this->assertSame('2000-03-04', substr(DB::table('patients')->first()->dob, 0, 10));
        $back = DB::table('doctor_profiles')->first();
        $this->assertSame('doctors/id_cards/a.jpg', $back->id_card_img);
        $this->assertSame('1980-01-02', substr($back->dob, 0, 10));
        $this->assertSame('voice/1.m4a', DB::table('chat_messages')->first()->audio_path);
        $this->assertFalse(Schema::hasColumn('users', 'birth_date'));
        $this->assertFalse(Schema::hasTable('calls'));
        $this->assertFalse(Schema::hasTable('account_deletions'));

        Artisan::call('migrate:fresh');
    }
}
