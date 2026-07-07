<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Tests\Feature;

use Rumbleh\Nfse\Http\RespostaParser;
use Rumbleh\Nfse\NfseManager;
use Rumbleh\Nfse\Tests\TestCase;

/**
 * Testes de integração REAIS contra a Produção Restrita (homologação).
 *
 * Só rodam quando o certificado é fornecido via variáveis de ambiente:
 *
 *   NFSE_CERT_PATH=/caminho/cert.pfx \
 *   NFSE_CERT_PASSWORD=senha \
 *   NFSE_PRESTADOR_CNPJ=... \
 *   NFSE_PRESTADOR_MUNICIPIO=... \
 *   vendor/bin/phpunit --filter Homologacao
 *
 * ATENÇÃO: a emissão de verdade fica no exemplo examples/emitir_frete.php —
 * aqui apenas conectividade e consultas idempotentes, sem gerar documentos.
 */
final class HomologacaoIntegrationTest extends TestCase
{
    private NfseManager $nfse;

    protected function setUp(): void
    {
        parent::setUp();

        if (!getenv('NFSE_CERT_PATH') || !getenv('NFSE_CERT_PASSWORD')) {
            $this->markTestSkipped('Defina NFSE_CERT_PATH e NFSE_CERT_PASSWORD para rodar a integração com a Produção Restrita.');
        }

        config()->set('nfse.ambiente', 'homologacao');
        config()->set('nfse.certificado.caminho', getenv('NFSE_CERT_PATH'));
        config()->set('nfse.certificado.senha', getenv('NFSE_CERT_PASSWORD'));
        if (getenv('NFSE_PRESTADOR_CNPJ')) {
            config()->set('nfse.prestador.cnpj', getenv('NFSE_PRESTADOR_CNPJ'));
        }
        config()->set(
            'nfse.prestador.codigo_municipio',
            getenv('NFSE_PRESTADOR_MUNICIPIO') ?: '3550308',
        );

        $this->nfse = new NfseManager((array) config('nfse'));
    }

    public function test_certificado_abre_e_esta_valido(): void
    {
        $cert = $this->nfse->certificado();
        $cert->assertUsable();

        $this->assertNotNull($cert->cnpj() ?? $cert->cpf(), 'Certificado sem CNPJ/CPF no CN — é ICP-Brasil?');
    }

    public function test_mtls_aceito_na_consulta_de_convenio(): void
    {
        $municipio = (string) config('nfse.prestador.codigo_municipio');

        $convenio = $this->nfse->parametros()->consultarConvenio($municipio);

        // resposta estruturada (mesmo 404 volta JSON com "mensagem")
        $this->assertIsArray($convenio);
        $this->assertNotEmpty($convenio, 'Resposta vazia — mTLS pode ter sido recusado.');

        $parametros = RespostaParser::campo($convenio, 'parametrosConvenio');
        if (is_array($parametros)) {
            $this->addWarningSeNaoAderente($parametros, $municipio);
        }
    }

    public function test_head_dps_responde_para_numero_improvavel(): void
    {
        // HEAD /dps não exige sigilo e responde 200/404 para qualquer cert válido
        $this->assertIsBool($this->nfse->numeroJaEmitido(999999999999));
    }

    private function addWarningSeNaoAderente(array $parametros, string $municipio): void
    {
        $aderente = (int) (RespostaParser::campo($parametros, 'aderenteEmissorNacional') ?? 0);
        if ($aderente !== 1) {
            fwrite(STDERR, "\nAVISO: município {$municipio} não permite emissores públicos nacionais (E0039) — a emissão via API será rejeitada.\n");
        }
        $this->addToAssertionCount(1);
    }
}
