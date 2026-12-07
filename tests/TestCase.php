<?php

namespace Splicewire\Beam\Notifications\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;
use Rushing\PermissionCascade\PermissionCascadeServiceProvider;
use Rushing\Popcorn\Laravel\PopcornServiceProvider;
use Rushing\Versioning\VersioningServiceProvider;
use Schemastud\DataSchemas\LaravelDataSchemasServiceProvider;
use Spatie\Activitylog\ActivitylogServiceProvider;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;
use Splicewire\Beam\BeamServiceProvider;
use Splicewire\Beam\Events\BeamParticlePersisted;
use Splicewire\Beam\Notifications\BeamNotificationsServiceProvider;

abstract class TestCase extends Orchestra
{
    /**
     * beam-notifications boots on TOP of the beam substrate, listening on the generic
     * {@see BeamParticlePersisted} trigger (ticket 05). It does NOT load any
     * satellite/relay provider — that absence is the whole point of §3: a headless beam carries no
     * `central` channel. Tests that need the accounts resolver or the `central` channel register a stub
     * explicitly, so the headless default stays honest.
     *
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            // popcorn, FIRST — it binds the shared `RegistryIndex` singleton this package's provider
            // describes RecipientKindRegistry into (beam-facade 159). Testbench does not auto-discover,
            // and without it every `make(RegistryIndex::class)` builds a THROWAWAY, so the describe()
            // lands on an index nothing can see and the suite stays green over nothing. Flagged by
            // surgeon's provider-reachability audit the moment this package took the dependency.
            PopcornServiceProvider::class,
            BeamServiceProvider::class,
            MediaLibraryServiceProvider::class,
            ActivitylogServiceProvider::class,
            LaravelDataServiceProvider::class,
            VersioningServiceProvider::class,
            LaravelDataSchemasServiceProvider::class,
            PermissionCascadeServiceProvider::class,
            BeamNotificationsServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('mail.default', 'array');

        foreach ($this->bootConfig as $key => $value) {
            $app['config']->set($key, $value);
        }
    }

    /**
     * Config a test needs in place BEFORE the providers boot, for a switch the provider reads at boot (e.g.
     * `beam.notifications.listen`). Set it, then call `refreshApplication()`.
     *
     * @var array<string, mixed>
     */
    protected array $bootConfig = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateBeamTables();
    }

    /**
     * The beam substrate `schema_records` table as a publish-only stub — the test host owns a copy,
     * exactly as a single-tenant host would after vendor:publish. This package's own tests only ever
     * fire {@see BeamParticlePersisted} over generic {@see \Splicewire\Beam\Models\BeamParticle}
     * fixtures (see `fireRecordPersisted()` in Pest.php) — never a {@see \Splicewire\Beam\Models\BeamSubmission},
     * which is written by `Splicewire\Beam\Submissions\RecordsSubmissions` (homed in beam-core, not
     * here — see that package's own test suite for `beam_submissions` coverage).
     */
    protected function migrateBeamTables(): void
    {
        Schema::create('schema_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('schema_ref')->nullable();
            $table->json('payload')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }
}
