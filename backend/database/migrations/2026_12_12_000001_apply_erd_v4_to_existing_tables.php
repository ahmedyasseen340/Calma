<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ERD & Schema v4 (approved by the supervisor), part 1: the tables that already exist.
 *
 *  users            first_name + last_name  -> name ; dob moves here as birth_date (age > 16)
 *  patients         dob removed (it is users.birth_date now)
 *  doctor_profiles  dob, phone, clinic_url removed ; contact_links (json: phones, clinic_url) back ;
 *                   bio becomes TEXT ; call_price and chat_price added
 *  chat_messages    audio_path, emotion, emotion_score -> voice_path, voice_analysis (json)
 *
 * Written to run on a database that already has data (Supabase): values are copied before the old
 * columns are dropped, nothing is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------- users ----------
        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable()->after('id');
            $table->date('birth_date')->nullable()->after('password'); // admins may have none
        });

        $patientDob = DB::table('patients')->pluck('dob', 'user_id');
        $doctorDob = DB::table('doctor_profiles')->pluck('dob', 'user_id');

        DB::table('users')->orderBy('id')->select('id', 'first_name', 'last_name')->each(function ($u) use ($patientDob, $doctorDob) {
            DB::table('users')->where('id', $u->id)->update([
                'name' => trim($u->first_name.' '.$u->last_name),
                'birth_date' => $patientDob[$u->id] ?? $doctorDob[$u->id] ?? null,
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['first_name', 'last_name']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
        });

        // ---------- patients ----------
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('dob');
        });

        // ---------- doctor_profiles ----------
        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->json('contact_links')->nullable()->after('certificate_img'); // {"phones": [...], "clinic_url": "..."}
            $table->decimal('call_price', 10, 2)->nullable()->after('contact_links'); // EGP, one paid call
            $table->decimal('chat_price', 10, 2)->nullable()->after('call_price');    // EGP, to continue the chat
        });

        DB::table('doctor_profiles')->orderBy('id')->select('id', 'phone', 'clinic_url')->each(function ($row) {
            DB::table('doctor_profiles')->where('id', $row->id)->update([
                'contact_links' => json_encode([
                    'phones' => $row->phone ? [$row->phone] : [],
                    'clinic_url' => $row->clinic_url,
                ]),
            ]);
        });

        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->dropColumn(['dob', 'phone', 'clinic_url']);
        });
        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->text('bio')->nullable()->change(); // still max 300 characters, checked by the API
        });

        // ---------- chat_messages ----------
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
    }

    public function down(): void
    {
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

        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->date('dob')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('clinic_url')->nullable();
        });
        $birth = DB::table('users')->pluck('birth_date', 'id');
        DB::table('doctor_profiles')->orderBy('id')->each(function ($row) use ($birth) {
            $links = json_decode((string) $row->contact_links, true) ?: [];
            DB::table('doctor_profiles')->where('id', $row->id)->update([
                'dob' => $birth[$row->user_id] ?? null,
                'phone' => $links['phones'][0] ?? null,
                'clinic_url' => $links['clinic_url'] ?? null,
            ]);
        });
        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->dropColumn(['contact_links', 'call_price', 'chat_price']);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->date('dob')->nullable();
        });
        DB::table('patients')->orderBy('id')->each(function ($row) use ($birth) {
            DB::table('patients')->where('id', $row->id)->update(['dob' => $birth[$row->user_id] ?? null]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
        });
        DB::table('users')->orderBy('id')->each(function ($u) {
            $parts = explode(' ', (string) $u->name, 2);
            DB::table('users')->where('id', $u->id)->update(['first_name' => $parts[0], 'last_name' => $parts[1] ?? '']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['name', 'birth_date']);
        });
    }
};
