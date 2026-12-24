<?php

namespace App\Modules\HR\Console;

use App\Modules\HR\Actions\ApplyDueTransfers;
use Illuminate\Console\Command;

class ApplyTransfersCommand extends Command
{
    protected $signature = 'hr:apply-transfers';

    protected $description = 'Apply employee transfers whose effective date has arrived (safe to run repeatedly)';

    public function handle(ApplyDueTransfers $action): int
    {
        $this->info('Applied '.$action->execute().' transfer(s).');

        return self::SUCCESS;
    }
}
