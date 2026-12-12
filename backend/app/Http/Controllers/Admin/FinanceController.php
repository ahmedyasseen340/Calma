<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\DoctorPayout;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The admin follows payments and payouts, and can refund a payment (for example after a missed call). */
class FinanceController extends Controller
{
    // GET /api/admin/payments?status=paid&type=call
    public function payments(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', 'in:pending,paid,failed,refunded'],
            'type' => ['nullable', 'in:call,chat'],
        ]);

        return response()->json(
            Payment::with(['call:id,chat_id,type,status,scheduled_at', 'payout'])
                ->when($request->status, fn ($q, $s) => $q->where('status', $s))
                ->when($request->type, fn ($q, $t) => $q->where('type', $t))
                ->latest('id')
                ->paginate(20)
        );
    }

    // GET /api/admin/payouts?status=held
    public function payouts(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'in:held,released,cancelled']]);

        return response()->json(
            DoctorPayout::with('payment:id,type,amount,call_id,chat_id')
                ->when($request->status, fn ($q, $s) => $q->where('status', $s))
                ->latest('id')
                ->paginate(20)
        );
    }

    // POST /api/admin/payments/{payment}/refund
    public function refund(Payment $payment, PaymentService $payments): JsonResponse
    {
        abort_unless($payment->status === Payment::STATUS_PAID, 409, 'الدفعة دي مش مدفوعة.');
        abort_unless($payments->refund($payment), 502, 'مقدرناش نرجّع الفلوس (يمكن مستحقات الدكتور اتصرفت خلاص).');

        if ($payment->call && in_array($payment->call->status, [Call::STATUS_PENDING, Call::STATUS_UPCOMING], true)) {
            $payment->call->update(['status' => Call::STATUS_CANCELLED]);
        }

        return response()->json(['message' => 'تم رجوع الفلوس.', 'payment' => $payment->fresh()]);
    }
}
