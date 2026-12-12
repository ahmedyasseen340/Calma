<?php

namespace App\Services;

use App\Models\Call;
use App\Models\DoctorProfile;
use App\Models\DoctorSchedule;
use App\Models\Payment;
use Illuminate\Support\Carbon;

/**
 * "Book a Call": turns the doctor's hours for one day (Egypt time) into start times every
 * calma.slot_step_minutes (4:00 PM, 4:30 PM, ...). A time is available when a call of the chosen
 * length (30 or 60 minutes) fits before the end of the doctor's hours and does not overlap another call.
 * A call takes its time while it is upcoming, ongoing, or waiting for its payment (for a short time).
 */
class SlotService
{
    /**
     * @return array<int, array{starts_at: string, ends_at: string, local_time: string, duration_minutes: int, available: bool}>
     */
    public function slotsFor(DoctorProfile $doctor, Carbon $localDate, int $minutes): array
    {
        $tz = config('calma.timezone');
        $date = Carbon::parse($localDate->toDateString(), $tz)->startOfDay();
        $schedule = $doctor->schedules()->where('day_of_week', DoctorSchedule::DAY_INDEX[$date->dayOfWeek])->first();

        if (! $schedule) {
            return []; // "Unavailable"
        }

        $step = (int) config('calma.slot_step_minutes');
        $busy = $this->busyTimes($doctor, $date->copy()->utc(), $date->copy()->endOfDay()->utc());
        $cursor = $date->copy()->setTimeFromTimeString($schedule->start_time);
        $end = $date->copy()->setTimeFromTimeString($schedule->end_time);
        $slots = [];

        while ($cursor->copy()->addMinutes($minutes)->lte($end)) {
            $startUtc = $cursor->copy()->utc();
            $slots[] = [
                'starts_at' => $startUtc->toIso8601ZuluString(),
                'ends_at' => $startUtc->copy()->addMinutes($minutes)->toIso8601ZuluString(),
                'local_time' => $cursor->format('H:i'),
                'duration_minutes' => $minutes,
                'available' => $startUtc->isFuture() && ! $this->overlaps($busy, $startUtc, $minutes),
            ];
            $cursor->addMinutes($step);
        }

        return $slots;
    }

    /** True when a call of $minutes starting at $startUtc is one of the doctor's start times. */
    public function fitsSchedule(DoctorProfile $doctor, Carbon $startUtc, int $minutes): bool
    {
        $local = $startUtc->copy()->setTimezone(config('calma.timezone'));
        $schedule = $doctor->schedules()->where('day_of_week', DoctorSchedule::DAY_INDEX[$local->dayOfWeek])->first();

        if (! $schedule) {
            return false;
        }

        $start = $local->copy()->setTimeFromTimeString($schedule->start_time);
        $end = $local->copy()->setTimeFromTimeString($schedule->end_time);
        $offset = $start->diffInMinutes($local, false);

        return $offset >= 0 && $offset % (int) config('calma.slot_step_minutes') === 0
            && $local->copy()->addMinutes($minutes)->lte($end);
    }

    public function isFree(DoctorProfile $doctor, Carbon $startUtc, int $minutes): bool
    {
        $busy = $this->busyTimes($doctor, $startUtc->copy()->subHours(2), $startUtc->copy()->addHours(2));

        return ! $this->overlaps($busy, $startUtc, $minutes);
    }

    /** @return array<int, array{0: Carbon, 1: Carbon}> busy [start, end) pairs, UTC */
    private function busyTimes(DoctorProfile $doctor, Carbon $from, Carbon $to): array
    {
        return Call::query()
            ->whereHas('chat', fn ($q) => $q->where('doctor_id', $doctor->id))
            ->whereBetween('scheduled_at', [$from->copy()->subHours(2), $to])
            ->where(function ($q) {
                $q->whereIn('status', [Call::STATUS_UPCOMING, Call::STATUS_ONGOING])
                    ->orWhere(fn ($q) => $q->where('status', Call::STATUS_PENDING)
                        ->whereHas('payment', fn ($p) => $p->stillWaiting()));
            })
            ->get(['id', 'scheduled_at', 'duration_minutes'])
            ->map(fn (Call $c) => [$c->scheduled_at->copy(), $c->endsAt()])
            ->all();
    }

    private function overlaps(array $busy, Carbon $start, int $minutes): bool
    {
        $end = $start->copy()->addMinutes($minutes);

        foreach ($busy as [$b, $e]) {
            if ($start->lt($e) && $end->gt($b)) {
                return true;
            }
        }

        return false;
    }
}
