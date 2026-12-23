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

    'version' => '0.1.0',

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

];
