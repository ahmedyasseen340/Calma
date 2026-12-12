<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Services\AccountEraser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DoctorApprovalController extends Controller
{
    private const DOCUMENTS = [
        'national_id_front' => 'national_id_front',
        'national_id_back' => 'national_id_back',
        'certificate' => 'certificate_img',
    ];

    // GET /api/admin/doctors?status=pending   ("Doctor Registration Requests", with the three counters)
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'in:pending,active,rejected']]);

        $doctors = DoctorProfile::with('user:id,first_name,last_name,email,birth_date')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(15);

        return response()->json([
            ...$doctors->toArray(),
            'counts' => [
                'pending_requests' => DoctorProfile::where('status', DoctorProfile::STATUS_PENDING)->count(),   // "Total Pending Requests"
                'registered_doctors' => DoctorProfile::count(),                                                  // "Total Registered Doctors"
                'verified_profiles' => DoctorProfile::where('status', DoctorProfile::STATUS_ACTIVE)->count(),   // "Verified Profiles"
            ],
        ]);
    }

    // GET /api/admin/doctors/{doctor} : "Doctor Registration Details", with links to the private documents
    public function show(DoctorProfile $doctor): JsonResponse
    {
        $doctor->load('user:id,first_name,last_name,email,birth_date');

        return response()->json([
            'doctor' => $doctor,
            'documents' => collect(self::DOCUMENTS)
                ->map(fn ($column, $type) => $doctor->{$column} ? url("/api/admin/doctors/{$doctor->id}/documents/{$type}") : null)
                ->all(),
        ]);
    }

    // GET /api/admin/doctors/{doctor}/documents/{type}   (national_id_front | national_id_back | certificate) : admin only
    public function document(DoctorProfile $doctor, string $type): StreamedResponse
    {
        abort_unless(isset(self::DOCUMENTS[$type]), 404);

        $path = $doctor->{self::DOCUMENTS[$type]};
        abort_unless($path && Storage::exists($path), 404);

        return Storage::response($path);
    }

    // POST or PATCH /api/admin/doctors/{doctor}/approve
    public function approve(DoctorProfile $doctor): JsonResponse
    {
        $doctor->update(['status' => DoctorProfile::STATUS_ACTIVE]);

        return response()->json(['message' => 'تم تفعيل الدكتور.', 'doctor' => $doctor]);
    }

    // POST or PATCH /api/admin/doctors/{doctor}/reject
    public function reject(DoctorProfile $doctor): JsonResponse
    {
        $doctor->update(['status' => DoctorProfile::STATUS_REJECTED]);
        $doctor->user->tokens()->delete();   // a doctor who is logged in is logged out at once

        return response()->json(['message' => 'تم رفض الطلب.', 'doctor' => $doctor]);
    }

    // DELETE /api/admin/doctors/{doctor} : removes the doctor's account and all its data
    public function destroy(DoctorProfile $doctor, AccountEraser $eraser): JsonResponse
    {
        $eraser->erase($doctor->user);

        return response()->json(['message' => 'تم مسح الدكتور وكل بياناته.']);
    }
}
