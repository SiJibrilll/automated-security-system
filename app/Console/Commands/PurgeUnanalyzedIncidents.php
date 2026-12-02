<?php

namespace App\Console\Commands;

use App\Models\Incident;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('incidents:purge-unanalyzed {--force : Force the operation to run without confirmation} {--dry-run : Preview how many unanalyzed incidents would be deleted without deleting them}')]
#[Description('Purge all security incident records that do not have an AI analysis attached.')]
class PurgeUnanalyzedIncidents extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $count = Incident::unanalyzed()->count();

        if ($count === 0) {
            $this->info('No unanalyzed incidents found. Nothing to purge.');

            return Command::SUCCESS;
        }

        if ((bool) $this->option('dry-run')) {
            $this->info("Dry run: {$count} unanalyzed incident(s) would be purged.");

            return Command::SUCCESS;
        }

        if (! (bool) $this->option('force') && ! $this->confirm("Are you sure you want to permanently delete {$count} unanalyzed incident(s)?")) {
            $this->comment('Purge cancelled.');

            return Command::SUCCESS;
        }

        $deleted = Incident::unanalyzed()->delete();

        $this->info("Successfully purged {$deleted} unanalyzed incident(s).");

        return Command::SUCCESS;
    }
}
