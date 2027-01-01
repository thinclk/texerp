<?php

// Child process of PayrollConcurrencyTest: finalises one payroll run on its own database connection.
// php finalise_payroll.php <userId> <runId> <today>

use App\Models\User;
use App\Modules\Payroll\Actions\ChangePayrollRun;
use App\Modules\Payroll\Models\PayrollRun;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with((string) config('database.connections.'.config('database.default').'.database'), '_test')) {
    exit('refused: not a test database');
}
Carbon::setTestNow($argv[3]);
CarbonImmutable::setTestNow($argv[3]);

try {
    app(ChangePayrollRun::class)->finalise(User::query()->findOrFail($argv[1]), PayrollRun::query()->findOrFail($argv[2]));
    echo 'finalised';
} catch (Throwable $e) {
    echo 'refused: '.$e->getMessage();
}
