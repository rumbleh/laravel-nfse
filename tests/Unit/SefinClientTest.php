<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Rumbleh\Nfse\Exceptions\ApiException;
use Rumbleh\Nfse\Http\HttpClient;
use Rumbleh\Nfse\Http\SefinClient;
use Rumbleh\Nfse\Support\GzipBase64;

final class SefinClientTest extends TestCase
{
    private const CHAVE = '33045572238744743000149000000000001026029316934590';

    private function clientComResposta(Response $response, ?string $urlEsperada = null, ?array &$payloadCapturado = null): SefinClient
    {
        $http = $this->createMock(HttpClient::class);
        $http->method('postJson')->willReturnCallback(
            function (string $url, array $json) use ($response, $urlEsperada, &$payloadCapturado) {
                if ($urlEsperada !== null) {
                    TestCase::assertSame($urlEsperada, $url);
                }
                $payloadCapturado = $json;

                return $response;
            }
        );
        $http->method('get')->willReturn($response);
        $http->method('head')->willReturn($response);

        return new SefinClient($http, 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional');
    }

    public function test_enviar_dps_comprime_e_decodifica_nfse(): void
    {
        $nfseXml = '<?xml version="1.0" encoding="UTF-8"?><NFSe><infNFSe Id="NFS123"><nNFSe>42</nNFSe></infNFSe></NFSe>';
        $resposta = new Response(201, [], json_encode([
            'tipoAmbiente' => 2,
            'versaoAplicativo' => 'SefinNacional_1.6.0',
            'dataHoraProcessamento' => '2026-07-07T12:00:00-03:00',
            'idDps' => 'DPS' . str_repeat('0', 42),
            'chaveAcesso' => self::CHAVE,
            'nfseXmlGZipB64' => GzipBase64::encode($nfseXml),
            'alertas' => [],
        ]));

        $payload = null;
        $client = $this->clientComResposta(
            $resposta,
            'https://sefin.producaorestrita.nfse.gov.br/SefinNacional/nfse',
            $payload,
        );

        $dpsXml = '<DPS>fake</DPS>';
        $resultado = $client->enviarDps($dpsXml);

        $this->assertSame(self::CHAVE, $resultado->chaveAcesso);
        $this->assertSame($nfseXml, $resultado->nfseXml);
        $this->assertSame('42', $resultado->numeroNfse());
        $this->assertSame(2, $resultado->tipoAmbiente);
        $this->assertStringContainsString(self::CHAVE, $resultado->urlConsultaPublica());

        // o payload enviado é {dpsXmlGZipB64: gzip+base64 dos bytes exatos}
        $this->assertArrayHasKey('dpsXmlGZipB64', $payload);
        $this->assertSame($dpsXml, GzipBase64::decode($payload['dpsXmlGZipB64']));
    }

    public function test_rejeicao_400_vira_api_exception_com_codigos(): void
    {
        $resposta = new Response(400, [], json_encode([
            'tipoAmbiente' => 2,
            'erros' => [
                ['Codigo' => 'E0014', 'Descricao' => 'DPS duplicada', 'Complemento' => 'já existe'],
                ['Codigo' => 'E0617', 'Descricao' => 'Alíquota não permitida'],
            ],
        ]));

        try {
            $this->clientComResposta($resposta)->enviarDps('<DPS/>');
            $this->fail('Deveria lançar ApiException');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->httpStatus);
            $this->assertCount(2, $e->erros);
            $this->assertSame('E0014', $e->primeiroCodigo());
            $this->assertStringContainsString('E0617', $e->getMessage());
        }
    }

    public function test_consultar_dps_404_retorna_null(): void
    {
        $client = $this->clientComResposta(new Response(404, [], '{"erro":{"codigo":"?"}}'));

        $this->assertNull($client->consultarChavePorDps('DPS' . str_repeat('0', 42)));
    }

    public function test_id_dps_invalido_e_rejeitado_antes_da_rede(): void
    {
        $client = $this->clientComResposta(new Response(200));

        $this->expectExceptionMessage('45 caracteres');
        $client->consultarChavePorDps('DPS123'); // curto demais
    }

    public function test_enviar_evento_retorna_evento_xml(): void
    {
        $eventoXml = '<evento versao="1.00"><infEvento Id="EVT1"/></evento>';
        $resposta = new Response(201, [], json_encode([
            'tipoAmbiente' => 2,
            'eventoXmlGZipB64' => GzipBase64::encode($eventoXml),
        ]));

        $resultado = $this->clientComResposta($resposta)->enviarEvento(self::CHAVE, '<pedRegEvento/>');

        $this->assertSame($eventoXml, $resultado->eventoXml);
    }

    public function test_chave_invalida_e_rejeitada_antes_da_rede(): void
    {
        $client = $this->clientComResposta(new Response(200));

        $this->expectExceptionMessage('50 dígitos');
        $client->consultarNfse('123');
    }
}
