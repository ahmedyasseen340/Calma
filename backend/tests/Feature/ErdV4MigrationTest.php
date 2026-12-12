<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The live database (Supabase) already has data in the old shape.
 * The v4 migrations must keep it: names, birth dates, doctor phones/clinic links and voice notes.
 */
class ErdV4MigrationTest extends TestCase
{
    public function test_v4_migrations_keep_existing_data_and_roll_back(): void
    {
        Artisan::call('migrate:fresh');
        Artisan::call('migrate:rollback', ['--step' => 2]);
        $this->assertTrue(Schema::hasColumn('users', 'first_name'));

        $now = now();
        $patientUser = DB::table('users')->insertGetId(['first_name' => 'Mona', 'last_name' => 'Adel', 'email' => 'mona@example.com',
            'password' => 'x', 'role' => 'patient', 'created_at' => $now, 'updated_at' => $now]);
        $doctorUser = DB::table('users')->insertGetId(['first_name' => 'Omar', 'last_name' => 'Said', 'email' => 'omar@example.com',
            'password' => 'x', 'role' => 'doctor', 'created_at' => $now, 'updated_at' => $now]);
        $patient = DB::table('patients')->insertGetId(['user_id' => $patientUser, 'dob' => '2000-03-04', 'gender' => 'female',
            'marital_status' => 'single']);
        DB::table('doctor_profiles')->insert(['user_id' => $doctorUser, 'specialization' => 'CBT', 'dob' => '1980-01-02',
            'id_card_img' => 'a', 'certificate_img' => 'b', 'phone' => '01000000000', 'clinic_url' => 'https://clinic.example.com',
            'status' => 'active']);
        DB::table('chat_messages')->insert(['patient_id' => $patient, 'message' => 'hi', 'audio_path' => 'voice/1.m4a',
            'emotion' => 'sad', 'emotion_score' => 0.8]);

        Artisan::call('migrate');

        $mona = DB::table('users')->find($patientUser);
        $this->assertSame('Mona Adel', $mona->name);
        $this->assertSame('2000-03-04', substr($mona->birth_date, 0, 10));
        $this->assertSame('1980-01-02', substr(DB::table('users')->find($doctorUser)->birth_date, 0, 10));
        $this->assertFalse(Schema::hasColumn('users', 'first_name'));
        $this->assertFalse(Schema::hasColumn('patients', 'dob'));

        $links = json_decode(DB::table('doctor_profiles')->first()->contact_links, true);
        $this->assertSame(['01000000000'], $links['phones']);
        $this->assertSame('https://clinic.example.com', $links['clinic_url']);

        $voice = DB::table('chat_messages')->first();
        $this->assertSame('voice/1.m4a', $voice->voice_path);
        $this->assertSame('sad', json_decode($voice->voice_analysis, true)['emotion']);

        foreach (['doctor_schedules', 'doctor_chats', 'doctor_chat_messages', 'calls', 'payments', 'doctor_payouts'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }

        // and back again
        Artisan::call('migrate:rollback', ['--step' => 2]);
        $this->assertSame('Mona', DB::table('users')->find($patientUser)->first_name);
        $this->assertSame('01000000000', DB::table('doctor_profiles')->first()->phone);
        $this->assertFalse(Schema::hasTable('calls'));

        Artisan::call('migrate:fresh');
    }
}
