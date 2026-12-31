<?php

namespace App\Console\Commands;

use App\Reports\ThresholdChecker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('budget:check-thresholds')]
#[Description('Send the warning and exceeded pushes of the spending thresholds')]
class CheckThresholdsCommand extends Command
{
    public function handle(ThresholdChecker $checker): int
    {
        $this->info($checker->run().' értesítés');

        return self::SUCCESS;
    }
}
