<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Audio;
use App\Models\Call;
use App\Models\DoctorPayout;
use App\Models\DoctorProfile;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Post;
use Illuminate\Http\JsonResponse;

class StatsController extends Controller
{
    // GET /api/admin/stats : numbers for the admin dashboard
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'patients' => Patient::count(),
            'doctors' => [
                'active' => DoctorProfile::where('status', DoctorProfile::STATUS_ACTIVE)->count(),
                'pending' => DoctorProfile::where('status', DoctorProfile::STATUS_PENDING)->count(),
                'rejected' => DoctorProfile::where('status', DoctorProfile::STATUS_REJECTED)->count(),
            ],
            'posts' => Post::count(),
            'articles' => Article::count(),
            'audios' => Audio::count(),
            'calls' => [
                'upcoming' => Call::where('status', Call::STATUS_PENDING)->where('scheduled_at', '>=', now())
                    ->whereHas('payment', fn ($q) => $q->where('status', Payment::STATUS_PAID))->count(),
                'completed' => Call::where('status', Call::STATUS_COMPLETED)->count(),
                'missed' => Call::where('status', Call::STATUS_MISSED)->count(),
            ],
            'payments' => [
                'paid_total' => (float) Payment::where('status', Payment::STATUS_PAID)->sum('amount'),
                'refunded_total' => (float) Payment::where('status', Payment::STATUS_REFUNDED)->sum('amount'),
            ],
            'payouts' => [
                'held_total' => (float) DoctorPayout::where('status', DoctorPayout::STATUS_HELD)->sum('amount'),
                'released_total' => (float) DoctorPayout::where('status', DoctorPayout::STATUS_RELEASED)->sum('amount'),
            ],
        ]);
    }
}
