<?php

namespace App\Console\Commands;

use App\Categorization\Categorizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('budget:categorize')]
#[Description('Categorize the uncategorized and automatically categorized transactions by rules and learning')]
class CategorizeCommand extends Command
{
    public function handle(Categorizer $categorizer): int
    {
        $this->info("{$categorizer->run()} tétel besorolva");

        return self::SUCCESS;
    }
}
