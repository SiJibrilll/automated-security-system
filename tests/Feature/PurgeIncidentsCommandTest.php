<?php

use App\Models\Incident;
use App\Models\IncidentAnalysis;
use App\Models\User;
use Database\Seeders\IncidentPocSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('purge unanalyzed command reports nothing to purge when none exist', function () {
    $incident = Incident::factory()->create();
    IncidentAnalysis::factory()->create(['incident_id' => $incident->id]);

    $this->artisan('incidents:purge-unanalyzed --force')
        ->expectsOutput('No unanalyzed incidents found. Nothing to purge.')
        ->assertSuccessful();

    expect(Incident::count())->toBe(1)
        ->and(IncidentAnalysis::count())->toBe(1);
});

test('purge unanalyzed command previews deletions in dry-run mode', function () {
    Incident::factory()->count(3)->create();

    $this->artisan('incidents:purge-unanalyzed --dry-run')
        ->expectsOutput('Dry run: 3 unanalyzed incident(s) would be purged.')
        ->assertSuccessful();

    expect(Incident::count())->toBe(3);
});

test('purge unanalyzed command cancels when user declines confirmation', function () {
    Incident::factory()->count(2)->create();

    $this->artisan('incidents:purge-unanalyzed')
        ->expectsConfirmation('Are you sure you want to permanently delete 2 unanalyzed incident(s)?', 'no')
        ->expectsOutput('Purge cancelled.')
        ->assertSuccessful();

    expect(Incident::count())->toBe(2);
});

test('purge unanalyzed command deletes only incidents without analyses and preserves everything else', function () {
    $user = User::factory()->create();
    $user->createToken('APIToken');

    $analyzedIncident = Incident::factory()->create(['incident_id' => 'INC-KEEP-001']);
    IncidentAnalysis::factory()->create(['incident_id' => $analyzedIncident->id]);

    Incident::factory()->count(3)->create();

    $this->artisan('incidents:purge-unanalyzed --force')
        ->expectsOutput('Successfully purged 3 unanalyzed incident(s).')
        ->assertSuccessful();

    expect(Incident::count())->toBe(1)
        ->and(Incident::first()?->incident_id)->toBe('INC-KEEP-001')
        ->and(IncidentAnalysis::count())->toBe(1)
        ->and(User::count())->toBe(1)
        ->and($user->tokens()->count())->toBe(1);
});

test('purge all incidents command reports nothing to purge when tables are empty', function () {
    $this->artisan('incidents:purge --force')
        ->expectsOutput('No incidents or analyses found. Nothing to purge.')
        ->assertSuccessful();
});

test('purge all incidents command previews deletions in dry-run mode', function () {
    $incident = Incident::factory()->create();
    IncidentAnalysis::factory()->create(['incident_id' => $incident->id]);
    Incident::factory()->create();

    $this->artisan('incidents:purge --dry-run')
        ->expectsOutput('Dry run: 2 incident(s) and 1 analysis record(s) would be purged.')
        ->assertSuccessful();

    expect(Incident::count())->toBe(2)
        ->and(IncidentAnalysis::count())->toBe(1);
});

test('purge all incidents command cancels when user declines confirmation', function () {
    $incident = Incident::factory()->create();
    IncidentAnalysis::factory()->create(['incident_id' => $incident->id]);

    $this->artisan('incidents:purge')
        ->expectsConfirmation(
            'Are you sure you want to permanently delete ALL 1 incident(s) and 1 analysis record(s)? Users, passkeys, and API tokens will not be touched.',
            'no'
        )
        ->expectsOutput('Purge cancelled.')
        ->assertSuccessful();

    expect(Incident::count())->toBe(1)
        ->and(IncidentAnalysis::count())->toBe(1);
});

test('purge all incidents command deletes all incidents and analyses while preserving users and api keys', function () {
    $user = User::factory()->create();
    $user->createToken('IngestToken');

    $analyzed = Incident::factory()->count(2)->create();
    foreach ($analyzed as $incident) {
        IncidentAnalysis::factory()->create(['incident_id' => $incident->id]);
    }
    Incident::factory()->count(2)->create();

    $this->artisan('incidents:purge --force')
        ->expectsOutput('Successfully purged 4 incident(s) and 2 analysis record(s). Users, credentials, and API keys were preserved.')
        ->assertSuccessful();

    expect(Incident::count())->toBe(0)
        ->and(IncidentAnalysis::count())->toBe(0)
        ->and(User::count())->toBe(1)
        ->and($user->tokens()->count())->toBe(1);
});

test('incident poc seeder creates realistic incidents and analyses idempotently', function () {
    $this->seed(IncidentPocSeeder::class);

    expect(Incident::count())->toBe(13)
        ->and(IncidentAnalysis::count())->toBe(11)
        ->and(Incident::unanalyzed()->count())->toBe(2)
        ->and(IncidentAnalysis::where('is_false_positive', true)->count())->toBe(2)
        ->and(IncidentAnalysis::where('threat_level', 'critical')->count())->toBe(2);

    // Running the seeder again should not duplicate PoC records
    $this->seed(IncidentPocSeeder::class);

    expect(Incident::count())->toBe(13)
        ->and(IncidentAnalysis::count())->toBe(11);
});
