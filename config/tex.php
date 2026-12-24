<?php

/*
|--------------------------------------------------------------------------
| Tex ERP — application defaults
|--------------------------------------------------------------------------
|
| These are bootstrap DEFAULTS read from the environment. Company details,
| currency and financial year are intended to become database-backed,
| editable application settings (see docs/DECISIONS.md, D-007). Application
| code must read them through config('tex.*') (or the future settings
| service) and never hardcode the values.
|
*/

return [

    'version' => '0.4.0',

    'company' => [
        'name' => env('TEX_COMPANY_NAME', 'Bluetex Private Limited'),
        'abbreviation' => env('TEX_COMPANY_ABBR', 'BPL'),
    ],

    'currency' => [
        'code' => env('TEX_CURRENCY', 'LKR'),
    ],

    'financial_year' => [
        // The first day of the financial year (1 April => month 4, day 1).
        // The year ends on the day before the next start (31 March).
        'start_month' => (int) env('TEX_FY_START_MONTH', 4),
        'start_day' => (int) env('TEX_FY_START_DAY', 1),
    ],

    // Locales a user may choose as a preference. Only locales that have
    // translation files may be listed here; today the UI is English only.
    'locales' => [
        'en' => 'English',
    ],

    'auth' => [
        // Failed sign-in attempts allowed per identifier+IP before lockout.
        'max_login_attempts' => (int) env('TEX_LOGIN_MAX_ATTEMPTS', 5),
        'lockout_seconds' => (int) env('TEX_LOGIN_LOCKOUT_SECONDS', 60),

        // Additional independent throttles (failed attempts per lockout window): all attempts
        // against one identifier from anywhere, and all attempts from one IP address.
        'max_attempts_per_account' => (int) env('TEX_LOGIN_MAX_PER_ACCOUNT', 10),
        'max_attempts_per_ip' => (int) env('TEX_LOGIN_MAX_PER_IP', 30),

        // Self-service password reset by email. Keep false until outgoing
        // mail is configured AND verified; the UI then explains the
        // administrator-assisted reset instead of sending nothing silently.
        'email_recovery' => (bool) env('TEX_EMAIL_RECOVERY', false),
    ],

    // Built-in protected role. Its name is a stable system identifier.
    'super_admin_role' => 'Super Administrator',

    // First administrator, read ONLY by SuperAdminSeeder (never hardcode credentials).
    'admin' => [
        'name' => env('TEX_ADMIN_NAME', 'Tex Administrator'),
        'username' => env('TEX_ADMIN_USERNAME', 'admin'),
        'email' => env('TEX_ADMIN_EMAIL'),
        'password' => env('TEX_ADMIN_PASSWORD'),
        'must_change_password' => (bool) env('TEX_ADMIN_MUST_CHANGE_PASSWORD', true),
    ],

    // Optional password for DemoUserSeeder (random when empty).
    'demo_password' => env('TEX_DEMO_PASSWORD'),

    // Pick-list values for Organisation masters (data, not enums; extend freely).
    'org' => [
        'location_types' => ['factory' => 'Factory', 'branch' => 'Branch', 'warehouse' => 'Warehouse', 'office' => 'Office', 'other' => 'Other'],
        'division_classifications' => ['manufacturing' => 'Manufacturing', 'shared' => 'Shared costs and services'],
    ],

    // HR defaults, used until an administrator saves a value in HR Settings.
    'hr' => [
        'confirmation_period_months' => (int) env('TEX_HR_CONFIRMATION_MONTHS', 6),
        'confirmation_reminder_days' => (int) env('TEX_HR_CONFIRMATION_REMINDER_DAYS', 30),
        'document_max_kb' => 10240,
        'document_extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'],
    ],

    'audit' => [
        // Keys (matched case-insensitively, as substrings) that are never stored in audit values.
        'redact' => ['password', 'token', 'secret', 'remember', 'api_key', 'authorization', 'cookie', 'account_number', 'iban', 'etf_', 'tax_id', 'epf_number', 'membership', 'nic_', 'passport', 'base_rate', 'amount', 'salary', 'compensation'],
    ],

];
