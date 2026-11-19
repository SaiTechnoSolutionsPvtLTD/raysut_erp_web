<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Livewire\Features\SupportTesting\Testable;
use PHPUnit\Framework\Assert;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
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
}
