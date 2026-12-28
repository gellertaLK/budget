<?php

namespace App\Console\Commands;

use Database\Seeders\CategorySeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('budget:seed-categories')]
#[Description('Create the starting categories that are missing (idempotent, safe on every deploy)')]
class SeedCategoriesCommand extends Command
{
    public function handle(): int
    {
        $this->callSilent('db:seed', ['--class' => CategorySeeder::class, '--force' => true]);
        $this->info('Kategóriák rendben.');

        return self::SUCCESS;
    }
}
