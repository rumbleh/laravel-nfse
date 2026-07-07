<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Rumbleh\Nfse\Exceptions\ApiException;
use Rumbleh\Nfse\Http\RespostaParser;
use Rumbleh\Nfse\Support\GzipBase64;

final class RespostaParserTest extends TestCase
{
    public function test_erros_pascal_case_do_post_real(): void
    {
        // amostra real do SEFIN (fev/2026): envelope minúsculo, itens PascalCase
        $data = json_decode(
            '{"tipoAmbiente":2,"versaoAplicativo":"SefinNacional_1.6.0","erros":[{"Codigo":"RNG6110","Descricao":"Falha Schema Xml","Complemento":"detalhe"}]}',
            true,
        );

        $erros = RespostaParser::erros($data);

        $this->assertCount(1, $erros);
        $this->assertSame('RNG6110', $erros[0]['codigo']);
        $this->assertSame('Falha Schema Xml', $erros[0]['descricao']);
        $this->assertSame('detalhe', $erros[0]['complemento']);
    }

    public function test_erro_singular_objeto_dos_gets(): void
    {
        // schema ResponseErro dos GETs: "erro" minúsculo, objeto único
        $data = json_decode(
            '{"tipoAmbiente":1,"erro":{"codigo":"E0004","descricao":"Identificador inválido","mensagem":"m"}}',
            true,
        );

        $erros = RespostaParser::erros($data);

        $this->assertCount(1, $erros);
        $this->assertSame('E0004', $erros[0]['codigo']);
    }

    public function test_erros_pascal_case_integral_do_adn(): void
    {
        $data = json_decode('{"Erros":[{"Codigo":"E1831","Descricao":"NFS-e inexistente"}]}', true);

        $erros = RespostaParser::erros($data);

        $this->assertSame('E1831', $erros[0]['codigo']);
    }

    public function test_campo_case_insensitive_iddps(): void
    {
        // sucesso usa "idDps"; erro usa "idDPS" — o parser aceita ambos
        $this->assertSame('x', RespostaParser::campo(['idDPS' => 'x'], 'idDps'));
        $this->assertSame('y', RespostaParser::campo(['idDps' => 'y'], 'idDPS'));
    }

    public function test_lancar_erro_monta_mensagem_com_codigos(): void
    {
        $response = new Response(400, [], '{"erros":[{"Codigo":"E0014","Descricao":"DPS duplicada"}]}');

        try {
            RespostaParser::lancarErro($response, 'Emissão rejeitada');
            $this->fail('Deveria lançar ApiException');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->httpStatus);
            $this->assertSame('E0014', $e->primeiroCodigo());
            $this->assertStringContainsString('E0014', $e->getMessage());
            $this->assertStringContainsString('DPS duplicada', $e->getMessage());
        }
    }

    public function test_normaliza_xml_iso_8859_1_para_utf8(): void
    {
        $xmlIso = mb_convert_encoding(
            '<?xml version="1.0" encoding="ISO-8859-1"?><nota><desc>Serviço de transação</desc></nota>',
            'ISO-8859-1',
            'UTF-8',
        );

        $normalizado = RespostaParser::normalizarXml($xmlIso);

        $this->assertStringContainsString('encoding="UTF-8"', $normalizado);
        $this->assertStringContainsString('Serviço de transação', $normalizado);
        $this->assertTrue(mb_check_encoding($normalizado, 'UTF-8'));
    }

    public function test_xml_utf8_passa_intacto(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><nota>çãé</nota>';

        $this->assertSame($xml, RespostaParser::normalizarXml($xml));
    }

    public function test_gzip_base64_roundtrip(): void
    {
        $xml = '<?xml version="1.0"?><DPS>conteúdo çõm acentos</DPS>';

        $this->assertSame($xml, GzipBase64::decode(GzipBase64::encode($xml)));
    }

    public function test_gzip_decode_aceita_payload_sem_compressao(): void
    {
        $this->assertSame('texto puro', GzipBase64::decode(base64_encode('texto puro')));
    }
}
