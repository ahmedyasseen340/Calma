<?php

namespace App\Support;

use App\Models\DoctorProfile;
use App\Models\DoctorSchedule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * "Set your availability" / "Appointments & Pricing": the whole week at once.
 *
 *   availability: [ {"day_of_week": "mon", "start_time": "16:00", "end_time": "21:00"}, ... ]
 *   (a day that is not sent is "Unavailable"; one time range per day; Egypt time)
 *   call_price: price of "Voice call · 1 hour" (the 30-minute call costs half)
 *   chat_price: price of the monthly "Chat" plan
 */
class Availability
{
    public static function rules(bool $required): array
    {
        $r = $required ? 'required' : 'sometimes';

        return [
            'availability' => [$r, 'array', 'max:7'],
            'availability.*.day_of_week' => ['required', 'distinct', Rule::in(DoctorSchedule::DAYS)],
            'availability.*.start_time' => ['required', 'date_format:H:i'],
            'availability.*.end_time' => ['required', 'date_format:H:i', 'after:availability.*.start_time'],
            'call_price' => [$r, 'numeric', 'min:1', 'max:100000'],
            'chat_price' => [$r, 'numeric', 'min:1', 'max:100000'],
        ];
    }

    public static function messages(): array
    {
        return [
            'availability.*.day_of_week.distinct' => 'كل يوم ليه فترة واحدة بس.',
            'availability.*.end_time.after' => 'ميعاد النهاية لازم يكون بعد ميعاد البداية.',
            'availability.*.start_time.date_format' => 'الوقت لازم يكون بالشكل HH:MM.',
            'availability.*.end_time.date_format' => 'الوقت لازم يكون بالشكل HH:MM.',
        ];
    }

    /** Replaces the doctor's week with what was sent (only the keys that were sent). */
    public static function save(DoctorProfile $doctor, array $data): void
    {
        if (array_key_exists('availability', $data)) {
            foreach ($data['availability'] as $i => $day) {
                if (self::minutes($day['end_time']) - self::minutes($day['start_time']) < min(config('calma.call_durations'))) {
                    throw ValidationException::withMessages(["availability.$i.end_time" => ['الفترة أقصر من أقصر مكالمة ('.min(config('calma.call_durations')).' دقيقة).']]);
                }
            }

            $doctor->schedules()->delete();
            foreach ($data['availability'] as $day) {
                $doctor->schedules()->create([
                    'day_of_week' => $day['day_of_week'],
                    'start_time' => $day['start_time'],
                    'end_time' => $day['end_time'],
                ]);
            }
        }

        $prices = array_intersect_key($data, array_flip(['call_price', 'chat_price']));
        if ($prices) {
            $doctor->update($prices);
        }
    }

    /** The week in the order of the screen (Monday first), with null for an unavailable day. */
    public static function present(DoctorProfile $doctor): array
    {
        $byDay = $doctor->schedules()->get()->keyBy('day_of_week');

        return collect(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'])->map(fn ($d) => [
            'day_of_week' => $d,
            'available' => isset($byDay[$d]),
            'start_time' => $byDay[$d]->start_time ?? null,
            'end_time' => $byDay[$d]->end_time ?? null,
        ])->all();
    }

    private static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }
}
