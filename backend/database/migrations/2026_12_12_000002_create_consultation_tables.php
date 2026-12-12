<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERD & Schema v4, part 2: the doctor consultation and payments tables (all NEW in v4).
 *
 *  doctor_schedules      weekly working hours of a doctor, cut into slots of slot_minutes
 *  doctor_chats          one chat per (patient, doctor) pair; paid_until = end of the paid chat access
 *  doctor_chat_messages  messages inside a doctor chat (text and/or a private file)
 *  calls                 voice / video calls booked inside a chat
 *  payments              what the patient pays: a call (call_id) or chat access (chat_id)
 *  doctor_payouts        the doctor's share of a payment, released 2 days after the session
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
            $table->unsignedSmallInteger('slot_minutes'); // session length
            $table->boolean('is_active')->default(true);
            $table->index(['doctor_id', 'day_of_week']);
        });

        Schema::create('doctor_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('doctor_profiles')->cascadeOnDelete();
            $table->enum('status', ['active', 'closed'])->default('active');
            $table->timestamp('paid_until')->nullable();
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
            $table->enum('type', ['voice', 'video']);
            $table->enum('status', ['pending', 'ongoing', 'completed', 'missed', 'cancelled'])->default('pending');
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
            $table->enum('method', ['card', 'instapay', 'vodafone_cash']);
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
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_payouts');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('calls');
        Schema::dropIfExists('doctor_chat_messages');
        Schema::dropIfExists('doctor_chats');
        Schema::dropIfExists('doctor_schedules');
    }
};
