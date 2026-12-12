<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\DoctorPayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The doctor's money: each paid call or chat gives a payout, released 2 days after the session. */
class PayoutController extends Controller
{
    // GET /api/doctor/payouts?status=held
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'in:held,released,cancelled']]);
        $profile = $request->user()->doctorProfile;
        abort_unless($profile, 403);

        $mine = fn (): Builder => DoctorPayout::query()->whereHas('payment', fn ($p) => $p
            ->whereHas('chat', fn ($c) => $c->where('doctor_id', $profile->id))
            ->orWhereHas('call.chat', fn ($c) => $c->where('doctor_id', $profile->id)));

        return response()->json([
            'summary' => [
                'held' => (float) $mine()->where('status', DoctorPayout::STATUS_HELD)->sum('amount'),
                'released' => (float) $mine()->where('status', DoctorPayout::STATUS_RELEASED)->sum('amount'),
                'next_due_at' => $mine()->where('status', DoctorPayout::STATUS_HELD)->min('due_at'),
            ],
            'payouts' => $mine()
                ->with('payment:id,type,amount,method,paid_at,call_id,chat_id')
                ->when($request->status, fn ($q, $s) => $q->where('status', $s))
                ->latest('id')
                ->paginate(20),
        ]);
    }
}
