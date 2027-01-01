<?php

use App\Modules\Attendance\AttendanceServiceProvider;
use App\Modules\Core\CoreServiceProvider;
use App\Modules\HR\HRServiceProvider;
use App\Modules\Leave\LeaveServiceProvider;
use App\Modules\Organisation\OrganisationServiceProvider;
use App\Modules\Overtime\OvertimeServiceProvider;
use App\Modules\Payroll\PayrollServiceProvider;
use App\Modules\Reporting\ReportingServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    OrganisationServiceProvider::class,
    ReportingServiceProvider::class,
    HRServiceProvider::class,
    AttendanceServiceProvider::class,
    LeaveServiceProvider::class,
    OvertimeServiceProvider::class,
    PayrollServiceProvider::class,
];
