<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Tests\Feature;

use Rumbleh\Nfse\Dps\DpsBuilder;
use Rumbleh\Nfse\Facades\Nfse;
use Rumbleh\Nfse\NfseManager;
use Rumbleh\Nfse\Support\Ambiente;
use Rumbleh\Nfse\Tests\TestCase;

final class ServiceProviderTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('nfse.ambiente', 'homologacao');
        $app['config']->set('nfse.prestador.cnpj', '12345678000195');
        $app['config']->set('nfse.prestador.codigo_municipio', '3550308');
        $app['config']->set('nfse.serie', '1');
    }

    public function test_container_resolve_o_manager_como_singleton(): void
    {
        $a = $this->app->make(NfseManager::class);
        $b = $this->app->make('nfse');

        $this->assertInstanceOf(NfseManager::class, $a);
        $this->assertSame($a, $b);
    }

    public function test_facade_expoe_builder_configurado(): void
    {
        $builder = Nfse::dps();

        $this->assertInstanceOf(DpsBuilder::class, $builder);

        $dps = $builder
            ->numero(99)
            ->servicoFreteMunicipal('Frete municipal via facade', '3550308')
            ->valor(150.0)
            ->build();

        $this->assertSame(Ambiente::Homologacao, $dps->ambiente);
        $this->assertStringContainsString('<tpAmb>2</tpAmb>', $dps->toXml());
        $this->assertSame('DPS' . '3550308' . '2' . '12345678000195' . '00001' . '000000000000099', $dps->id());
    }

    public function test_ambiente_producao_reflete_ao_re_resolver_do_container(): void
    {
        $antes = $this->app->make(NfseManager::class);
        $this->assertSame(Ambiente::Homologacao, $antes->ambiente());

        $this->app['config']->set('nfse.ambiente', 'producao');
        $this->app->forgetScopedInstances();

        $depois = $this->app->make(NfseManager::class);

        $this->assertSame(Ambiente::Producao, $depois->ambiente());
        $this->assertNotSame($antes, $depois);
    }

    public function test_com_config_cria_instancia_para_outro_tenant(): void
    {
        $managerA = $this->app->make(NfseManager::class);
        $managerB = $managerA->comConfig([
            'prestador' => ['cnpj' => '99888777000166', 'codigo_municipio' => '3304557'],
        ]);

        // o manager original permanece intacto; o derivado usa o tenant B
        $this->assertSame('12345678000195', $managerA->prestador()->cnpj);
        $this->assertSame('99888777000166', $managerB->prestador()->cnpj);
        $this->assertSame('3304557', $managerB->prestador()->codigoMunicipio);
        $this->assertStringContainsString('3304557', $managerB->montarIdDps(1));
    }

    public function test_montar_id_dps_pela_config(): void
    {
        $this->assertSame(
            'DPS' . '3550308' . '2' . '12345678000195' . '00001' . '000000000000042',
            Nfse::montarIdDps(42),
        );
    }

    public function test_comandos_artisan_registrados(): void
    {
        $comandos = array_keys(\Illuminate\Support\Facades\Artisan::all());

        foreach (['nfse:status', 'nfse:emitir-teste', 'nfse:consultar', 'nfse:cancelar', 'nfse:danfse'] as $cmd) {
            $this->assertContains($cmd, $comandos);
        }
    }
}
