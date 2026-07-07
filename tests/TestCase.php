<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Rumbleh\Nfse\NfseServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [NfseServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('nfse.ambiente', 'homologacao');
    }
}
