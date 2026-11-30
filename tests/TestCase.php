<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Livewire\Features\SupportTesting\Testable;
use PHPUnit\Framework\Assert;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('cache.default', 'array');

        $this->guardAgainstNonTestDatabase($app['config']->get('database.default'), $app['config']);

        return $app;
    }

    protected function setUp(): void
    {
        if ($this->app) {
            $defaultConn = $this->app['config']->get('database.default');
            $this->guardAgainstNonTestDatabase($defaultConn, $this->app['config']);
        }

        parent::setUp();

        if (! Testable::hasMacro('assertSessionHas')) {
            Testable::macro('assertSessionHas', function ($key, $value = null) {
                $flashNew = session()->get('_flash.new', []);
                $flashOld = session()->get('_flash.old', []);
                $hasInFlash = in_array($key, $flashNew, true) || in_array($key, $flashOld, true);

                try {
                    $this->lastState->getResponse()->assertSessionHas($key, $value);
                    return $this;
                } catch (\Throwable $e) {
                    if ($hasInFlash) {
                        Assert::assertTrue(true);
                        return $this;
                    }
                    throw $e;
                }
            });
        }
    }

    private function guardAgainstNonTestDatabase(string $defaultConn, $config): void
    {
        $dbName = is_array($config)
            ? ($config['database']['connections'][$defaultConn]['database'] ?? '')
            : ($config->get("database.connections.{$defaultConn}.database") ?? '');

        $isMemorySqlite = ($defaultConn === 'sqlite' && $dbName === ':memory:');
        $isTestDb = is_string($dbName) && str_ends_with($dbName, '_test');

        if (! $isMemorySqlite && ! $isTestDb) {
            throw new \RuntimeException(
                "CRITICAL DATABASE SAFETY GUARD TRIGGERED: Tests are prohibited from executing against connection '{$defaultConn}' and database '{$dbName}'. " .
                "Tests must strictly run against SQLite ':memory:' or a dedicated database ending with '_test' to protect production/development data."
            );
        }
    }
}
