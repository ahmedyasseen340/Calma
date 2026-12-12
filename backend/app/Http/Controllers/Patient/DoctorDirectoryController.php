<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Services\SlotService;
use App\Support\Availability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * "Doctors" and "Doctor Profile": the patient sees ACTIVE (approved) doctors only, with what the screens
 * show: name, specialty, photo, About, clinic phone and website, the 2-day trial, the plans and the weekly hours.
 * Date of birth, status and documents are never shown.
 */
class DoctorDirectoryController extends Controller
{
    // GET /api/doctors?specialization=General Psychiatry&search=sarah   ("Search by name or specialty")
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'specialization' => ['nullable', 'string', 'max:255'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $doctors = DoctorProfile::where('status', DoctorProfile::STATUS_ACTIVE)
            ->with('user:id,first_name,last_name')
            ->when($request->specialization, fn ($q, $s) => $q->where('specialization', $s))
            ->when($request->search, function ($q, $s) {
                $like = '%'.mb_strtolower($s).'%';
                $q->where(fn ($q) => $q
                    ->whereRaw('LOWER(specialization) LIKE ?', [$like])
                    ->orWhereHas('user', fn ($u) => $u->whereRaw("LOWER(first_name || ' ' || last_name) LIKE ?", [$like])));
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

        $doctor->load('user:id,first_name,last_name');

        return response()->json(['doctor' => [
            ...self::present($doctor),
            'free_trial_days' => config('calma.chat_trial_days'),   // "2-day free chatting trial"
            'plans' => $doctor->plans(),                             // "Choose a Plan"
            'availability' => Availability::present($doctor),
        ]]);
    }

    // GET /api/doctors/{doctor}/slots?date=2026-12-20&duration=60   ("Book a Call": date in Egypt time, times in UTC)
    public function slots(Request $request, DoctorProfile $doctor, SlotService $slots): JsonResponse
    {
        abort_unless($doctor->isActive(), 404);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(config('calma.timezone'))->toDateString()],
            'duration' => ['nullable', 'integer', Rule::in(config('calma.call_durations'))],
        ]);

        $minutes = (int) ($data['duration'] ?? 60);
        $date = Carbon::parse($data['date'], config('calma.timezone'));

        return response()->json([
            'date' => $data['date'],
            'timezone' => config('calma.timezone'),
            'duration_minutes' => $minutes,
            'price' => $doctor->priceFor($minutes),
            'slots' => $slots->slotsFor($doctor, $date, $minutes),
        ]);
    }

    public static function present(DoctorProfile $d): array
    {
        return [
            'id' => $d->id,
            'name' => $d->user->name,
            'specialization' => $d->specialization,
            'bio' => $d->bio,
            'phone' => $d->phone,
            'clinic_url' => $d->clinic_url,
            'call_price' => $d->call_price,
            'chat_price' => $d->chat_price,
            'photo_url' => $d->photo_url,
        ];
    }
}
