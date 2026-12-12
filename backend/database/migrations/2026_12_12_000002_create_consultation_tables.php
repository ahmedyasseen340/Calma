<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calma schema from the Figma screens, part 2: the new tables.
 *
 *  doctor_schedules      "Set your availability": one time range per day of the week (no row = Unavailable)
 *  doctor_chats          one chat per (patient, doctor): 2-day free trial, then a monthly chat plan (paid_until)
 *  doctor_chat_messages  messages inside a doctor chat (text and/or a private file)
 *  calls                 voice calls of 30 or 60 minutes, booked on a day and time ("Book a Call")
 *  payments              what the patient pays: a call or a month of chat; card, mobile wallet or Fawry
 *  doctor_payouts        the doctor's share of a payment, released 2 days after the session (ERD v4)
 *  account_deletions     the optional reason a user gave when deleting the account (no personal data)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained('doctor_profiles')->cascadeOnDelete();
            $table->enum('day_of_week', ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri']);
            $table->time('start_time');
            $table->time('end_time');
            $table->unique(['doctor_id', 'day_of_week']);
        });

        Schema::create('doctor_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('doctor_profiles')->cascadeOnDelete();
            $table->timestamp('trial_ends_at');            // "2-day free chatting trial"
            $table->timestamp('paid_until')->nullable();   // end of the paid month ("Renews on")
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['patient_id', 'doctor_id']);
            $table->index('doctor_id');
        });

        Schema::create('doctor_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_id')->constrained('doctor_chats')->cascadeOnDelete();
            $table->enum('sender', ['patient', 'doctor']);
            $table->text('message')->nullable(); // a message can be a file only
            $table->string('file_path')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['chat_id', 'id']);
        });

        Schema::create('calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_id')->constrained('doctor_chats')->cascadeOnDelete();
            $table->unsignedSmallInteger('duration_minutes'); // 30 or 60 (the plan the patient chose)
            $table->enum('status', ['pending', 'upcoming', 'ongoing', 'completed', 'missed', 'cancelled'])->default('pending');
            $table->timestamp('scheduled_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_id')->nullable()->unique()->constrained('calls')->nullOnDelete();
            $table->foreignId('chat_id')->nullable()->constrained('doctor_chats')->nullOnDelete();
            $table->enum('type', ['call', 'chat']);
            $table->decimal('amount', 10, 2); // paid by the patient, EGP
            $table->enum('method', ['card', 'wallet', 'fawry']);
            $table->enum('gateway', ['paymob', 'stripe']);
            $table->string('gateway_ref')->nullable();
            $table->enum('status', ['pending', 'paid', 'failed', 'refunded'])->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['status', 'created_at']);
            $table->index('gateway_ref');
        });

        Schema::create('doctor_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->unique()->constrained('payments')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->timestamp('due_at'); // 2 days after the session
            $table->enum('status', ['held', 'released', 'cancelled'])->default('held');
            $table->timestamp('released_at')->nullable();
            $table->index(['status', 'due_at']);
        });

        Schema::create('account_deletions', function (Blueprint $table) {
            $table->id();
            $table->enum('role', ['patient', 'doctor']);
            $table->enum('reason', ['not_useful', 'privacy_concerns', 'found_another_app'])->nullable();
            $table->text('details')->nullable(); // "Tell us more…"
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletions');
        Schema::dropIfExists('doctor_payouts');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('calls');
        Schema::dropIfExists('doctor_chat_messages');
        Schema::dropIfExists('doctor_chats');
        Schema::dropIfExists('doctor_schedules');
    }
};
