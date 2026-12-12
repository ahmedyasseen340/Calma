<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Services\SlotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The patient sees ACTIVE (approved) doctors only, with what is needed to contact and book them:
 * contact_links (phones, clinic URL), bio, call_price, chat_price, and the weekly schedule.
 * Date of birth, status and documents are never shown.
 */
class DoctorDirectoryController extends Controller
{
    // GET /api/doctors?specialization=psych&search=ahmed
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'specialization' => ['nullable', 'string', 'max:255'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $doctors = DoctorProfile::where('status', DoctorProfile::STATUS_ACTIVE)
            ->with('user:id,name')
            ->when($request->specialization, function ($q, $s) {
                $q->whereRaw('LOWER(specialization) LIKE ?', ['%'.mb_strtolower($s).'%']);
            })
            ->when($request->search, function ($q, $s) {
                $q->whereHas('user', fn ($u) => $u->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($s).'%']));
            })
            ->latest('id')
            ->paginate(15)
            ->through(fn (DoctorProfile $d) => self::present($d));

        return response()->json($doctors);
    }

    // GET /api/doctors/{doctor}
    public function show(DoctorProfile $doctor): JsonResponse
    {
        abort_unless($doctor->isActive(), 404);

        $doctor->load(['user:id,name', 'schedules' => fn ($q) => $q->where('is_active', true)->orderBy('id')]);

        return response()->json(['doctor' => [
            ...self::present($doctor),
            'schedules' => $doctor->schedules->map->only(['id', 'day_of_week', 'start_time', 'end_time', 'slot_minutes'])->values(),
        ]]);
    }

    // GET /api/doctors/{doctor}/slots?date=2026-12-20   (date in Egypt time; times returned in UTC)
    public function slots(Request $request, DoctorProfile $doctor, SlotService $slots): JsonResponse
    {
        abort_unless($doctor->isActive(), 404);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(config('calma.timezone'))->toDateString()],
        ]);

        $date = Carbon::parse($data['date'], config('calma.timezone'));

        return response()->json([
            'date' => $data['date'],
            'timezone' => config('calma.timezone'),
            'call_price' => $doctor->call_price,
            'slots' => $slots->slotsFor($doctor, $date),
        ]);
    }

    public static function present(DoctorProfile $d): array
    {
        return [
            'id' => $d->id,
            'name' => $d->user->name,
            'specialization' => $d->specialization,
            'bio' => $d->bio,
            'contact_links' => $d->contactLinks(),
            'call_price' => $d->call_price,
            'chat_price' => $d->chat_price,
            'photo_url' => $d->photo_url,
        ];
    }
}
