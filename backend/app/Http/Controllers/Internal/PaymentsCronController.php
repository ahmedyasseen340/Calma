<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class PaymentsCronController extends Controller
{
    // POST /api/internal/payments/process   header: X-Cron-Token   (hourly, from GitHub Actions)
    public function __invoke(Request $request): JsonResponse
    {
        $token = config('calma.cron_token');
        abort_unless($token && hash_equals((string) $token, (string) $request->header('X-Cron-Token')), 404);

        Artisan::call('payments:process');

        return response()->json(['output' => trim(Artisan::output())]);
    }
}
