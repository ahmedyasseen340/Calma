<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Support\Availability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** "Appointments & Pricing" (doctor settings): the weekly hours and the two prices, edited together. */
class AvailabilityController extends Controller
{
    // GET /api/doctor/availability
    public function show(Request $request): JsonResponse
    {
        $doctor = $request->user()->doctorProfile;
        abort_unless($doctor, 403);

        return response()->json($this->present($doctor));
    }

    // PUT /api/doctor/availability   { availability: [...], call_price, chat_price }   ("Update")
    public function update(Request $request): JsonResponse
    {
        $doctor = $request->user()->doctorProfile;
        abort_unless($doctor, 403);

        $data = $request->validate(Availability::rules(required: false), Availability::messages());
        DB::transaction(fn () => Availability::save($doctor, $data));

        return response()->json(['message' => 'تم تحديث المواعيد والأسعار.', ...$this->present($doctor->fresh())]);
    }

    private function present($doctor): array
    {
        return [
            'availability' => Availability::present($doctor),
            'call_price' => $doctor->call_price,
            'chat_price' => $doctor->chat_price,
            'plans' => $doctor->plans(),
            'timezone' => config('calma.timezone'),
        ];
    }
}
