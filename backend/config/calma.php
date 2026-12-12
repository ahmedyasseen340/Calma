<?php

return [
    // Doctors enter their weekly hours in this time zone (Egypt). The API stores and returns UTC times.
    'timezone' => env('CALMA_TIMEZONE', 'Africa/Cairo'),

    // ---- doctor chats ----
    // "2-day free chatting trial": a new chat is free for this many days (trial_ends_at).
    'chat_trial_days' => (int) env('CALMA_CHAT_TRIAL_DAYS', 2),
    // One chat payment ("Chat with the doctor", monthly) keeps the chat open this many months (paid_until).
    'chat_plan_months' => 1,

    // ---- calls ----
    // "1h Voice Call" and "30mins Voice Call". Free times are shown every slot_step_minutes.
    'call_durations' => [30, 60],
    'slot_step_minutes' => 30,
    // The doctor can start a call this many minutes before its time.
    'call_start_early_minutes' => 10,
    // A call nobody started this many minutes after its time becomes "missed".
    'call_missed_after_minutes' => 30,
    // The patient can cancel a booked call (and get the money back) up to this many hours before it.
    'call_cancel_hours' => (int) env('CALMA_CALL_CANCEL_HOURS', 12),

    // ---- payments and payouts ----
    // fake: every payment is "paid" at once (demo, no money moves). paymob: real Paymob checkout.
    'payments_driver' => env('PAYMENTS_DRIVER', 'fake'),
    // An unpaid payment is given up (failed) after this many minutes, and its call slot is freed.
    'payment_expire_minutes' => 30,
    // "Pay at Fawry" is paid later at a kiosk with a reference code, so it waits longer. A call paid
    // with Fawry has to be booked at least this many hours ahead.
    'fawry_expire_hours' => (int) env('CALMA_FAWRY_EXPIRE_HOURS', 24),
    // The doctor is paid this many days after the session (supervisor's rule: 2 days).
    'payout_delay_days' => 2,
    // The doctor's share of what the patient pays, in percent (100 = the whole amount).
    'doctor_share_percent' => (float) env('DOCTOR_SHARE_PERCENT', 100),

    // Secret for the hourly maintenance call (expire unpaid payments, mark missed calls, release payouts).
    'cron_token' => env('PAYMENTS_CRON_TOKEN'),

    'paymob' => [
        'base_url' => env('PAYMOB_BASE_URL', 'https://accept.paymob.com'),
        'secret_key' => env('PAYMOB_SECRET_KEY'),
        'public_key' => env('PAYMOB_PUBLIC_KEY'),
        'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
        'currency' => 'EGP',
        // One Paymob "integration" per payment method. Leave a method empty to turn it off.
        'integrations' => [
            'card' => env('PAYMOB_INTEGRATION_CARD'),
            'wallet' => env('PAYMOB_INTEGRATION_WALLET'),   // "Mobile Wallet" (Vodafone Cash, Orange, Etisalat, ...)
            'fawry' => env('PAYMOB_INTEGRATION_FAWRY'),     // "Pay at Fawry" (the patient pays a reference code at a kiosk)
        ],
        // Where Paymob sends the browser back after paying (the app can watch for this address).
        'redirection_url' => env('PAYMOB_REDIRECT_URL'),
    ],
];
