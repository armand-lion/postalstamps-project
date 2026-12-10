<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Laravel\Fortify\Features;
use RuntimeException;
use Tests\Support\TestApplicationGuard;
use Tests\Support\TestEnvironmentGuard;
use Tests\Support\TestRefreshDatabaseGuard;

abstract class TestCase extends BaseTestCase
{
    /**
     * Maak een beveiligde Laravel-testapplicatie aan.
     */
    public function createApplication(): Application
    {
        $projectPath = dirname(__DIR__);

        TestEnvironmentGuard::assertSafeBeforeBootstrap(
            $projectPath
        );

        $this->traitsUsedByTest = class_uses_recursive(
            static::class
        );

        if (isset($this->traitsUsedByTest[WithCachedConfig::class])) {
            throw new RuntimeException(
                'Testbeveiliging: WithCachedConfig '
                .'is niet toegestaan.'
            );
        }

        if (isset($this->traitsUsedByTest[WithCachedRoutes::class])) {
            throw new RuntimeException(
                'Testbeveiliging: WithCachedRoutes '
                .'is niet toegestaan.'
            );
        }

        $app = require $projectPath.'/bootstrap/app.php';

        if (! $app instanceof Application) {
            throw new RuntimeException(
                'Testbeveiliging: ongeldige Laravel-applicatie.'
            );
        }

        TestApplicationGuard::prepare($app);

        $app->make(Kernel::class)->bootstrap();

        TestApplicationGuard::assertSafeEffectiveConfiguration(
            $app
        );

        TestApplicationGuard::assertGuardedDatabaseServices(
            $app,
            true
        );

        return $app;
    }

    /**
     * Controleer de databasebeveiliging voordat Laravel
     * zijn testtraits initialiseert.
     *
     * @return array<class-string, class-string>
     */
    protected function setUpTraits()
    {
        if (! $this->app instanceof Application) {
            throw new RuntimeException(
                'Testbeveiliging: testapplicatie ontbreekt.'
            );
        }

        $traits = $this->traitsUsedByTest
            ?? class_uses_recursive(static::class);

        TestRefreshDatabaseGuard::assertSafeBeforeTraits(
            $this->app,
            $traits
        );

        if (
            TestRefreshDatabaseGuard::usesRefreshDatabase(
                $traits
            )
        ) {
            TestRefreshDatabaseGuard::assertSafeBeforeRefresh(
                $this->app,
                $this->connectionsToTransact()
            );
        }

        return parent::setUpTraits();
    }

    protected function skipUnlessFortifyHas(
        string $feature,
        ?string $message = null
    ): void {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped(
                $message ?? "Fortify feature [{$feature}] is not enabled."
            );
        }
    }
}
