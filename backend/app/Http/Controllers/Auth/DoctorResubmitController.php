<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\User;
use App\Support\Availability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A doctor whose registration was REJECTED by the admin can send all the data again.
 * Not logged in (a rejected doctor gets no token), so the doctor proves who they are with the
 * email and password they registered with. The profile goes back to `pending` for a new review.
 */
class DoctorResubmitController extends Controller
{
    // POST /api/auth/doctor/resubmit   (multipart/form-data)
    public function __invoke(Request $request): JsonResponse
    {
        // 1) who is this? (cheap check first, before looking at any file)
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['البريد الإلكتروني أو كلمة المرور غير صحيحة.'],
            ]);
        }

        $profile = $user->isDoctor() ? $user->doctorProfile : null;

        abort_unless(
            $profile && $profile->status === DoctorProfile::STATUS_REJECTED,
            403,
            'إعادة إرسال البيانات متاحة للدكتور اللي طلبه اتّرفض بس.'
        );

        // 2) the new data: same fields as the registration ("Resubmit Information")
        $oldestAllowedBirthDate = now()->subYears(User::MIN_AGE)->toDateString();

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date', 'after:1900-01-01', 'before:'.$oldestAllowedBirthDate],
            'specialization' => ['required', Rule::in(DoctorProfile::SPECIALIZATIONS)],
            'phone' => ['required', 'string', 'regex:'.DoctorProfile::PHONE_REGEX],
            'clinic_url' => ['nullable', 'url', 'max:255'],
            'bio' => ['nullable', 'string', 'max:'.DoctorProfile::BIO_MAX_LENGTH],
            'national_id_front' => ['required', 'image', 'max:4096'],
            'national_id_back' => ['required', 'image', 'max:4096'],
            'certificate_img' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'photo' => ['required', 'image', 'max:4096'],
            ...Availability::rules(required: false),
        ], [
            ...Availability::messages(),
            'phone.regex' => 'رقم التليفون لازم يكون أرقام بس (8 لـ 15 رقم)، ويقدر يبدأ بـ +.',
            'specialization.in' => 'اختار تخصص من القايمة.',
            'bio.max' => 'البايو لازم ميزيدش عن '.DoctorProfile::BIO_MAX_LENGTH.' حرف.',
            'birth_date.before' => 'لازم السن يكون أكبر من '.User::MIN_AGE.' سنة.',
        ]);

        $old = [
            'public' => $profile->photo,
            'local' => [$profile->national_id_front, $profile->national_id_back, $profile->certificate_img],
        ];

        DB::transaction(function () use ($request, $user, $profile, $data) {
            $user->update(Arr::only($data, ['first_name', 'last_name', 'birth_date']));

            $profile->update([
                'specialization' => $data['specialization'],
                'phone' => $data['phone'],
                'clinic_url' => $data['clinic_url'] ?? null,
                'bio' => $data['bio'] ?? null,
                'photo' => $request->file('photo')->store('doctors/photos', 'public'),
                'national_id_front' => $request->file('national_id_front')->store('doctors/national_ids'),
                'national_id_back' => $request->file('national_id_back')->store('doctors/national_ids'),
                'certificate_img' => $request->file('certificate_img')->store('doctors/certificates'),
                'status' => DoctorProfile::STATUS_PENDING,
                'submitted_at' => now(),
            ]);

            Availability::save($profile, $data);
        });

        // the rejected files are not needed any more
        if ($old['public']) {
            Storage::disk('public')->delete($old['public']);
        }
        Storage::delete(array_filter($old['local']));

        return response()->json([
            'message' => 'تم إرسال بياناتك من جديد، هتتراجع من الإدارة.',
            'status' => 'pending',
        ]);
    }
}
