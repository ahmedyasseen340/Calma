<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletion;
use App\Models\User;
use App\Services\AccountEraser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * "Delete Account": a patient or a doctor deletes their own account, for good (see AccountEraser).
 * The optional reason ("Why are you leaving?") is kept in account_deletions, with no personal data.
 */
class AccountController extends Controller
{
    // POST /api/auth/delete-account
    //   { current_password, confirm: true, reason?: not_useful|privacy_concerns|found_another_app, details? }
    public function destroy(Request $request, AccountEraser $eraser): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'confirm' => ['accepted'],   // "I understand my account can't be recovered."
            'reason' => ['nullable', Rule::in(AccountDeletion::REASONS)],
            'details' => ['nullable', 'string', 'max:1000'],   // "Tell us more…"
        ], ['confirm.accepted' => 'لازم توافق إن الحساب مش هيرجع تاني.']);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['كلمة المرور غير صحيحة.'],
            ]);
        }

        $role = $user->role;
        $eraser->erase($user);

        if ($role !== User::ROLE_ADMIN && (($data['reason'] ?? null) || ($data['details'] ?? null))) {
            AccountDeletion::create([
                'role' => $role,
                'reason' => $data['reason'] ?? null,
                'details' => $data['details'] ?? null,
            ]);
        }

        return response()->json(['message' => 'تم مسح حسابك وكل بياناتك نهائياً.']);
    }
}
