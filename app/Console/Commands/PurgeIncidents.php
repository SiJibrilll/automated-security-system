<?php

namespace App\Console\Commands;

use App\Models\Incident;
use App\Models\IncidentAnalysis;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('incidents:purge {--force : Force the operation to run without confirmation} {--dry-run : Preview how many incidents and analyses would be deleted without deleting them}')]
#[Description('Purge all security incidents and AI analyses while preserving users, credentials, and API keys.')]
class PurgeIncidents extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $incidentCount = Incident::count();
        $analysisCount = IncidentAnalysis::count();

        if ($incidentCount === 0 && $analysisCount === 0) {
            $this->info('No incidents or analyses found. Nothing to purge.');

            return Command::SUCCESS;
        }

        if ((bool) $this->option('dry-run')) {
            $this->info("Dry run: {$incidentCount} incident(s) and {$analysisCount} analysis record(s) would be purged.");

            return Command::SUCCESS;
        }

        if (! (bool) $this->option('force') && ! $this->confirm(
            "Are you sure you want to permanently delete ALL {$incidentCount} incident(s) and {$analysisCount} analysis record(s)? Users, passkeys, and API tokens will not be touched."
        )) {
            $this->comment('Purge cancelled.');

            return Command::SUCCESS;
        }

        /** @var array{analyses: int, incidents: int} $deleted */
        $deleted = DB::transaction(function (): array {
            $deletedAnalyses = IncidentAnalysis::query()->delete();
            $deletedIncidents = Incident::query()->delete();

            return [
                'analyses' => $deletedAnalyses,
                'incidents' => $deletedIncidents,
            ];
        });

        $this->info("Successfully purged {$deleted['incidents']} incident(s) and {$deleted['analyses']} analysis record(s). Users, credentials, and API keys were preserved.");

        return Command::SUCCESS;
    }
}
