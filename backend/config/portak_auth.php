<?php

/*
| Authentication settings (Phase 1, Step 02A). Values here are proposals, see docs/04 §2b.
| The OTP test settings (`otp.test_phones`, `otp.test_code`) are read ONLY by OtpCodeGenerator,
| which ignores them unless APP_ENV is local or testing.
*/
return [
    'audiences' => [
        'customer_app', 'driver_app', 'broker_app',
        'transport_portal', 'china_partner_portal', 'storage_partner_portal',
        'staff_dashboard',
    ],

    // TEMPORARY 02A limitation (not a business rule): other audiences return 403
    // audience_not_available_yet until roles, memberships and onboarding exist (02B and later).
    // Step 07 (D7-01): the organisation audiences whose modules now exist (transport portal, driver app, broker app) are
    // issuable; eligibility still needs an ACTIVE membership of a matching role. Step 09 (D9-02) opens china_partner_portal; Storage stays closed.
    'issuable_audiences' => ['customer_app', 'staff_dashboard', 'transport_portal', 'driver_app', 'broker_app', 'china_partner_portal'],

    'token' => [
        'ttl_minutes' => (int) env('PORTAK_TOKEN_TTL_MINUTES', 43200),
    ],

    'otp' => [
        'length' => 6,
        'ttl_seconds' => 300,
        'max_attempts' => 5,
        'resend_cooldown_seconds' => 60,
        // PROPOSAL (D10-02, O85): after this many WRONG codes for one identifier inside the window, no new code is sent and
        // verification is refused until the window passes. 0 disables. Without it, one fresh code per minute allows ~5 guesses/min forever.
        'lockout_failures' => (int) env('PORTAK_OTP_LOCKOUT_FAILURES', 15),
        'lockout_window_minutes' => (int) env('PORTAK_OTP_LOCKOUT_WINDOW_MINUTES', 60),
        'sender' => env('PORTAK_OTP_SENDER', 'null'),
        'test_phones' => env('PORTAK_OTP_TEST_PHONES', ''),
        'email_sender' => env('PORTAK_OTP_EMAIL_SENDER', 'null'),
        'test_emails' => env('PORTAK_OTP_TEST_EMAILS', ''),
        'test_code' => env('PORTAK_OTP_TEST_CODE', ''),
    ],

    // Requests per minute. Keys are hashed identifiers (never raw phone numbers).
    'throttle' => [
        'otp_request_ip' => 10,
        'otp_request_phone' => 3,
        'otp_verify_ip' => 30,
        'otp_verify_phone' => 10,
        'second_factor_ip' => 30,
        'second_factor_challenge' => 10,
    ],

    'second_factor' => [
        // "required" (default) or "disabled". "disabled" only has an effect in local/testing.
        'staff_mode' => env('PORTAK_STAFF_SECOND_FACTOR', 'required'),
        'challenge_ttl_seconds' => 300,
        'max_attempts' => 5,
        'max_resends' => 3,
        'resend_cooldown_seconds' => 30,
        'max_state_bytes' => 4096,
    ],
];
