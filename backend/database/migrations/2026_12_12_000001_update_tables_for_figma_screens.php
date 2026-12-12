<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Calma schema from the Figma screens (Calma-UI-Design), part 1: the tables that already exist.
 * The screens are the source; ERD v4 is kept wherever the screens agree with it.
 *
 *  users            first_name + last_name stay ("First Name", "Second Name");
 *                   birth_date added here ("Date of Birth" on both registrations), patients/doctors dob removed
 *  doctor_profiles  id_card_img -> national_id_front, national_id_back added ("National ID (front and back)");
 *                   phone + clinic_url stay ("Clinic Phone Number", "Clinic Website URL");
 *                   call_price ("Voice call · 1 hour") and chat_price ("Chat") added;
 *                   submitted_at added ("Submitted Date" in the admin requests list)
 *  chat_messages    audio_path, emotion, emotion_score -> voice_path, voice_analysis (json)   (ERD v4)
 *  posts            updated_at added ("Edit Post")
 *
 * Written to run on a database that already has data (Supabase): values are copied before the old
 * columns are dropped, nothing is lost, and down() puts everything back.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------- users ----------
        Schema::table('users', function (Blueprint $table) {
            $table->date('birth_date')->nullable()->after('password'); // admins have none
        });

        $patientDob = DB::table('patients')->pluck('dob', 'user_id');
        $doctorDob = DB::table('doctor_profiles')->pluck('dob', 'user_id');

        foreach ($patientDob->union($doctorDob) as $userId => $dob) {
            DB::table('users')->where('id', $userId)->update(['birth_date' => $dob]);
        }

        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('dob');
        });

        // ---------- doctor_profiles ----------
        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->renameColumn('id_card_img', 'national_id_front');
        });

        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->string('national_id_back')->nullable()->after('national_id_front'); // null for doctors who registered before
            $table->decimal('call_price', 10, 2)->nullable()->after('bio');  // EGP, one 1-hour voice call (30 minutes = half)
            $table->decimal('chat_price', 10, 2)->nullable()->after('call_price'); // EGP, one month of chat
            $table->timestamp('submitted_at')->nullable()->after('status');
        });

        $created = DB::table('users')->pluck('created_at', 'id');
        DB::table('doctor_profiles')->orderBy('id')->select('id', 'user_id')->each(function ($row) use ($created) {
            DB::table('doctor_profiles')->where('id', $row->id)->update(['submitted_at' => $created[$row->user_id] ?? now()]);
        });

        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->dropColumn('dob');
        });

        // ---------- chat_messages (ERD v4) ----------
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->string('voice_path')->nullable()->after('message');
            $table->json('voice_analysis')->nullable()->after('voice_path');
        });

        DB::table('chat_messages')->whereNotNull('audio_path')->orderBy('id')
            ->select('id', 'audio_path', 'emotion', 'emotion_score')
            ->each(function ($row) {
                DB::table('chat_messages')->where('id', $row->id)->update([
                    'voice_path' => $row->audio_path,
                    'voice_analysis' => json_encode([
                        'emotion' => $row->emotion,
                        'emotion_score' => $row->emotion_score !== null ? (float) $row->emotion_score : null,
                    ]),
                ]);
            });

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropColumn(['audio_path', 'emotion', 'emotion_score']);
        });

        // ---------- posts ----------
        Schema::table('posts', function (Blueprint $table) {
            $table->timestamp('updated_at')->nullable()->after('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('updated_at');
        });

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->string('audio_path')->nullable();
            $table->enum('emotion', ['happy', 'sad', 'angry', 'anxious', 'neutral'])->nullable();
            $table->decimal('emotion_score', 4, 3)->nullable();
        });
        DB::table('chat_messages')->whereNotNull('voice_path')->orderBy('id')->each(function ($row) {
            $a = json_decode((string) $row->voice_analysis, true) ?: [];
            DB::table('chat_messages')->where('id', $row->id)->update([
                'audio_path' => $row->voice_path,
                'emotion' => $a['emotion'] ?? null,
                'emotion_score' => $a['emotion_score'] ?? null,
            ]);
        });
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropColumn(['voice_path', 'voice_analysis']);
        });

        $birth = DB::table('users')->pluck('birth_date', 'id');

        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->date('dob')->nullable();
        });
        DB::table('doctor_profiles')->orderBy('id')->each(function ($row) use ($birth) {
            DB::table('doctor_profiles')->where('id', $row->id)->update(['dob' => $birth[$row->user_id] ?? null]);
        });
        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->dropColumn(['national_id_back', 'call_price', 'chat_price', 'submitted_at']);
        });
        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->renameColumn('national_id_front', 'id_card_img');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->date('dob')->nullable();
        });
        DB::table('patients')->orderBy('id')->each(function ($row) use ($birth) {
            DB::table('patients')->where('id', $row->id)->update(['dob' => $birth[$row->user_id] ?? null]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('birth_date');
        });
    }
};
