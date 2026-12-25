<?php

use App\Modules\Attendance\AttendanceServiceProvider;
use App\Modules\Core\CoreServiceProvider;
use App\Modules\HR\HRServiceProvider;
use App\Modules\Organisation\OrganisationServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    OrganisationServiceProvider::class,
    HRServiceProvider::class,
    AttendanceServiceProvider::class,
];
