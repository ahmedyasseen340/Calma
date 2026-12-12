<?php

namespace App\Services;

use App\Models\Call;
use App\Models\DoctorProfile;
use App\Models\DoctorSchedule;
use App\Models\Payment;
use Illuminate\Support\Carbon;

/**
 * Turns a doctor's weekly schedule (Egypt time) into bookable call slots, and checks a booking.
 * A slot is taken by a call that is ongoing, paid, or waiting for its payment (for a short time).
 */
class SlotService
{
    /**
     * @return array<int, array{starts_at: string, ends_at: string, local_time: string, slot_minutes: int, available: bool}>
     */
    public function slotsFor(DoctorProfile $doctor, Carbon $localDate): array
    {
        $tz = config('calma.timezone');
        $date = Carbon::parse($localDate->toDateString(), $tz)->startOfDay();
        $day = DoctorSchedule::DAY_INDEX[$date->dayOfWeek];

        $schedules = $doctor->schedules()->where('is_active', true)->where('day_of_week', $day)
            ->orderBy('start_time')->get();

        $busy = $this->busyTimes($doctor, $date->copy()->utc(), $date->copy()->endOfDay()->utc());
        $slots = [];

        foreach ($schedules as $s) {
            $cursor = $date->copy()->setTimeFromTimeString($s->start_time);
            $end = $date->copy()->setTimeFromTimeString($s->end_time);

            while ($cursor->copy()->addMinutes($s->slot_minutes)->lte($end)) {
                $startUtc = $cursor->copy()->utc();
                $slots[] = [
                    'starts_at' => $startUtc->toIso8601ZuluString(),
                    'ends_at' => $startUtc->copy()->addMinutes($s->slot_minutes)->toIso8601ZuluString(),
                    'local_time' => $cursor->format('H:i'),
                    'slot_minutes' => $s->slot_minutes,
                    'available' => $startUtc->isFuture() && ! $this->overlaps($busy, $startUtc, $s->slot_minutes),
                ];
                $cursor->addMinutes($s->slot_minutes);
            }
        }

        return $slots;
    }

    /** The schedule block that has a slot starting exactly at this time, or null. */
    public function scheduleFor(DoctorProfile $doctor, Carbon $startUtc): ?DoctorSchedule
    {
        $local = $startUtc->copy()->setTimezone(config('calma.timezone'));
        $day = DoctorSchedule::DAY_INDEX[$local->dayOfWeek];

        foreach ($doctor->schedules()->where('is_active', true)->where('day_of_week', $day)->get() as $s) {
            $start = $local->copy()->setTimeFromTimeString($s->start_time);
            $end = $local->copy()->setTimeFromTimeString($s->end_time);
            $offset = $start->diffInMinutes($local, false);

            if ($offset >= 0 && $offset % $s->slot_minutes === 0
                && $local->copy()->addMinutes($s->slot_minutes)->lte($end)) {
                return $s;
            }
        }

        return null;
    }

    public function isFree(DoctorProfile $doctor, Carbon $startUtc, int $minutes): bool
    {
        $busy = $this->busyTimes($doctor, $startUtc->copy()->subHours(4), $startUtc->copy()->addHours(4));

        return ! $this->overlaps($busy, $startUtc, $minutes);
    }

    /** @return array<int, array{0: Carbon, 1: Carbon}> busy [start, end) pairs, UTC */
    private function busyTimes(DoctorProfile $doctor, Carbon $from, Carbon $to): array
    {
        $holdSince = now()->subMinutes(config('calma.payment_expire_minutes'));

        $calls = Call::query()
            ->whereHas('chat', fn ($q) => $q->where('doctor_id', $doctor->id))
            ->whereBetween('scheduled_at', [$from->copy()->subHours(4), $to])
            ->where(function ($q) use ($holdSince) {
                $q->where('status', Call::STATUS_ONGOING)
                    ->orWhere(function ($q) use ($holdSince) {
                        $q->where('status', Call::STATUS_PENDING)->whereHas('payment', function ($p) use ($holdSince) {
                            $p->where('status', Payment::STATUS_PAID)
                                ->orWhere(fn ($p) => $p->where('status', Payment::STATUS_PENDING)->where('created_at', '>=', $holdSince));
                        });
                    });
            })
            ->get(['id', 'chat_id', 'scheduled_at']);

        $fallback = (int) ($doctor->schedules()->max('slot_minutes') ?: 60);

        return $calls->map(function (Call $c) use ($doctor, $fallback) {
            $minutes = $this->scheduleFor($doctor, $c->scheduled_at)?->slot_minutes ?? $fallback;

            return [$c->scheduled_at->copy(), $c->scheduled_at->copy()->addMinutes($minutes)];
        })->all();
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
