<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\DoctorSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The doctor's weekly working hours (doctor_schedules, ERD v4). Times are Egypt time, "HH:MM".
 * Each block is cut into calls of slot_minutes. Blocks on the same day must not overlap.
 */
class ScheduleController extends Controller
{
    // GET /api/doctor/schedules
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'schedules' => $this->profile($request)->schedules()->orderBy('id')->get(),
            'timezone' => config('calma.timezone'),
        ]);
    }

    // POST /api/doctor/schedules   { day_of_week, start_time, end_time, slot_minutes, is_active? }
    public function store(Request $request): JsonResponse
    {
        $profile = $this->profile($request);
        $data = $this->validated($request, $profile);

        $schedule = $profile->schedules()->create($data + ['is_active' => true]);

        return response()->json(['message' => 'تم إضافة المواعيد.', 'schedule' => $schedule->fresh()], 201);
    }

    // POST /api/doctor/schedules/{schedule}   (send only what changes)
    public function update(Request $request, DoctorSchedule $schedule): JsonResponse
    {
        $profile = $this->profile($request);
        abort_unless($schedule->doctor_id === $profile->id, 404);

        $data = $this->validated($request, $profile, $schedule);
        $schedule->update($data);

        return response()->json(['message' => 'تم تعديل المواعيد.', 'schedule' => $schedule->fresh()]);
    }

    // DELETE /api/doctor/schedules/{schedule}   (calls already booked stay booked)
    public function destroy(Request $request, DoctorSchedule $schedule): JsonResponse
    {
        abort_unless($schedule->doctor_id === $this->profile($request)->id, 404);
        $schedule->delete();

        return response()->json(['message' => 'تم مسح المواعيد.']);
    }

    private function profile(Request $request): DoctorProfile
    {
        $profile = $request->user()->doctorProfile;
        abort_unless($profile, 403);

        return $profile;
    }

    private function validated(Request $request, DoctorProfile $profile, ?DoctorSchedule $current = null): array
    {
        $s = $current ? 'sometimes' : 'required';

        $data = $request->validate([
            'day_of_week' => [$s, Rule::in(DoctorSchedule::DAYS)],
            'start_time' => [$s, 'date_format:H:i'],
            'end_time' => [$s, 'date_format:H:i'],
            'slot_minutes' => [$s, 'integer', 'min:'.DoctorSchedule::MIN_SLOT, 'max:'.DoctorSchedule::MAX_SLOT],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'day_of_week.in' => 'اليوم لازم يكون واحد من: '.implode(', ', DoctorSchedule::DAYS).'.',
            'slot_minutes.min' => 'مدة الجلسة أقل حاجة '.DoctorSchedule::MIN_SLOT.' دقيقة.',
            'slot_minutes.max' => 'مدة الجلسة أقصى حاجة '.DoctorSchedule::MAX_SLOT.' دقيقة.',
        ]);

        $day = $data['day_of_week'] ?? $current?->day_of_week;
        $start = $data['start_time'] ?? $current?->start_time;
        $end = $data['end_time'] ?? $current?->end_time;
        $slot = (int) ($data['slot_minutes'] ?? $current?->slot_minutes);

        $toMinutes = fn (string $t) => ((int) substr($t, 0, 2)) * 60 + (int) substr($t, 3, 2);

        if ($toMinutes($end) <= $toMinutes($start)) {
            throw ValidationException::withMessages(['end_time' => ['وقت النهاية لازم يكون بعد وقت البداية.']]);
        }
        if ($toMinutes($end) - $toMinutes($start) < $slot) {
            throw ValidationException::withMessages(['slot_minutes' => ['الفترة أقصر من مدة جلسة واحدة.']]);
        }

        $overlap = $profile->schedules()
            ->where('day_of_week', $day)
            ->when($current, fn ($q) => $q->whereKeyNot($current->id))
            ->get()
            ->contains(fn (DoctorSchedule $o) => $toMinutes($start) < $toMinutes($o->end_time) && $toMinutes($end) > $toMinutes($o->start_time));

        if ($overlap) {
            throw ValidationException::withMessages(['start_time' => ['المواعيد دي متداخلة مع مواعيد تانية في نفس اليوم.']]);
        }

        return $data;
    }
}
