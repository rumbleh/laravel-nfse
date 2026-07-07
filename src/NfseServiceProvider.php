<?php

declare(strict_types=1);

namespace Rumbleh\Nfse;

use Illuminate\Support\ServiceProvider;
use Rumbleh\Nfse\Console\CancelarCommand;
use Rumbleh\Nfse\Console\ConsultarCommand;
use Rumbleh\Nfse\Console\DanfseCommand;
use Rumbleh\Nfse\Console\EmitirTesteCommand;
use Rumbleh\Nfse\Console\StatusCommand;

class NfseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/nfse.php', 'nfse');

        // scoped (não singleton): re-resolve a config a cada request/job —
        // seguro para Octane e para apps multi-empresa que alteram
        // config('nfse.*') em runtime. Para tenancy explícita use
        // Nfse::comConfig([...]).
        $this->app->scoped(NfseManager::class, function ($app) {
            return new NfseManager((array) $app['config']->get('nfse', []));
        });

        $this->app->alias(NfseManager::class, 'nfse');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/nfse.php' => config_path('nfse.php'),
            ], 'nfse-config');

            $this->commands([
                StatusCommand::class,
                EmitirTesteCommand::class,
                ConsultarCommand::class,
                CancelarCommand::class,
                DanfseCommand::class,
            ]);
        }
    }
}
