<?php

namespace App\Services;

use App\Models\DoctorChatMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes an account for good: the user row (the database removes the profile, chat messages, mood logs,
 * completed challenges and posts through ON DELETE CASCADE), the login tokens, the reset code,
 * and the private files (voice recordings, doctor chat files, national ID, certificate) and the doctor's photo.
 * Payments stay (their chat_id / call_id become NULL) because they are money records.
 */
class AccountEraser
{
    public function erase(User $user): void
    {
        $privateFiles = [];
        $publicFiles = [];

        if ($user->isPatient() && $user->patient) {
            $patient = $user->patient;
            $privateFiles = [
                ...$patient->chatMessages()->whereNotNull('voice_path')->pluck('voice_path')->all(),
                ...DoctorChatMessage::whereIn('chat_id', $patient->doctorChats()->select('id'))
                    ->whereNotNull('file_path')->pluck('file_path')->all(),
            ];
        }

        if ($user->isDoctor() && $user->doctorProfile) {
            $profile = $user->doctorProfile;
            $privateFiles = [
                $profile->national_id_front,
                $profile->national_id_back,
                $profile->certificate_img,
                ...DoctorChatMessage::whereIn('chat_id', $profile->chats()->select('id'))
                    ->whereNotNull('file_path')->pluck('file_path')->all(),
            ];
            $publicFiles = [$profile->photo];
        }

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->delete();
        });

        Storage::delete(array_filter($privateFiles));
        Storage::disk('public')->delete(array_filter($publicFiles));
    }
}
