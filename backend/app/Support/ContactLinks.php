<?php

namespace App\Support;

use App\Models\DoctorProfile;
use Illuminate\Http\Request;

/**
 * doctor_profiles.contact_links (ERD v4: "phones, clinic URL"), stored as
 *   {"phones": ["+201001234567"], "clinic_url": "https://..."}
 *
 * The client can send it in any of these ways (multipart or JSON):
 *   contact_links[phones][0]=+2010...  contact_links[clinic_url]=https://...
 *   contact_links = '{"phones":["+2010..."],"clinic_url":"https://..."}'   (a JSON string)
 *   phone=+2010...  clinic_url=https://...                                 (short form)
 */
class ContactLinks
{
    public const PHONE_REGEX = '/^\+?[0-9]{8,15}$/';

    /** Turns whatever the client sent into an array, or null when nothing was sent. */
    public static function fromRequest(Request $request): ?array
    {
        $links = $request->input('contact_links');

        if (is_string($links)) {
            $decoded = json_decode($links, true);
            $links = is_array($decoded) ? $decoded : ['phones' => [$links]];
        }

        if (! is_array($links)) {
            $links = null;
        }

        if ($request->filled('phone') || $request->has('clinic_url')) {
            $links ??= [];
            if ($request->filled('phone')) {
                $links['phones'] = [(string) $request->input('phone')];
            }
            if ($request->has('clinic_url')) {
                $links['clinic_url'] = $request->input('clinic_url');
            }
        }

        if (is_array($links) && isset($links['phones']) && ! is_array($links['phones'])) {
            $links['phones'] = [$links['phones']];
        }

        return $links;
    }

    public static function rules(bool $required, bool $sometimes = false): array
    {
        $base = $sometimes ? ['sometimes'] : [];

        return [
            'contact_links' => [...$base, $required ? 'required' : 'nullable', 'array:phones,clinic_url'],
            'contact_links.phones' => [...$base, $required ? 'required' : 'nullable', 'array', 'min:1', 'max:'.DoctorProfile::MAX_PHONES],
            'contact_links.phones.*' => ['required', 'string', 'regex:'.self::PHONE_REGEX],
            'contact_links.clinic_url' => ['nullable', 'url', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            'contact_links.required' => 'لازم تكتب رقم تليفون واحد على الأقل.',
            'contact_links.phones.required' => 'لازم تكتب رقم تليفون واحد على الأقل.',
            'contact_links.phones.min' => 'لازم تكتب رقم تليفون واحد على الأقل.',
            'contact_links.phones.max' => 'أقصى عدد أرقام تليفون '.DoctorProfile::MAX_PHONES.'.',
            'contact_links.phones.*.regex' => 'رقم التليفون لازم يكون أرقام بس (8 لـ 15 رقم)، ويقدر يبدأ بـ +.',
            'contact_links.clinic_url.url' => 'لينك العيادة لازم يكون رابط صحيح.',
        ];
    }

    public static function clean(?array $links): array
    {
        return [
            'phones' => array_values(array_filter((array) ($links['phones'] ?? []))),
            'clinic_url' => ($links['clinic_url'] ?? null) ?: null,
        ];
    }
}
