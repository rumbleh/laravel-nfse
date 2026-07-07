<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rumbleh\Nfse\Dps\DpsBuilder;
use Rumbleh\Nfse\Dps\Endereco;
use Rumbleh\Nfse\Dps\Prestador;
use Rumbleh\Nfse\Dps\Servico;
use Rumbleh\Nfse\Dps\Valores;
use Rumbleh\Nfse\Exceptions\NfseException;
use Rumbleh\Nfse\Exceptions\ValidationException;
use Rumbleh\Nfse\Support\Ambiente;
use Rumbleh\Nfse\Support\Formato;
use Rumbleh\Nfse\Support\GzipBase64;

/**
 * Cobre as correções aplicadas após a revisão adversarial multi-agente.
 */
final class CorrecoesRevisaoTest extends TestCase
{
    private function builder(): DpsBuilder
    {
        return new DpsBuilder(
            ambiente: Ambiente::Homologacao,
            prestador: new Prestador(cnpj: '12345678000195', cpf: null, codigoMunicipio: '3550308'),
            seriePadrao: '1',
            verAplic: 'TesteApp1.0',
        );
    }

    public function test_ibscbs_com_lista_gera_elementos_repetidos(): void
    {
        $chave1 = str_repeat('1', 50);
        $chave2 = str_repeat('2', 50);

        $xml = $this->builder()
            ->numero(1)
            ->servicoFreteMunicipal('Frete municipal com notas referenciadas', '3550308')
            ->valor(100.0)
            ->ibscbs([
                'finNFSe' => '0',
                'cIndOp' => '010101',
                'gRefNFSe' => ['refNFSe' => [$chave1, $chave2]],
                'indDest' => '0',
            ])
            ->build()
            ->toXml();

        $this->assertStringContainsString("<refNFSe>{$chave1}</refNFSe><refNFSe>{$chave2}</refNFSe>", $xml);
    }

    public function test_valores_negativos_sao_rejeitados(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('TSDec15V2');

        new Valores(valorServico: 100.0, descontoIncondicionado: -5.0);
    }

    public function test_cst_inteiro_e_normalizado_para_2_digitos(): void
    {
        $xml = $this->builder()
            ->numero(2)
            ->servicoFreteMunicipal('Frete com PIS/COFINS', '3550308')
            ->valores(new Valores(valorServico: 100.0, pisCofins: ['CST' => 1, 'tpRetPisCofins' => 2]))
            ->build()
            ->toXml();

        $this->assertStringContainsString('<CST>01</CST>', $xml);
    }

    public function test_gzip_corrompido_lanca_excecao(): void
    {
        $truncado = substr(gzencode('<xml>conteudo longo o suficiente para truncar</xml>', 9), 0, 20);

        $this->expectException(NfseException::class);
        $this->expectExceptionMessage('corrompido');

        GzipBase64::decode(base64_encode($truncado));
    }

    public function test_cep_com_menos_de_8_digitos_e_rejeitado(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('CEP');

        new Endereco('3550308', '1310100', 'Av. Paulista', '1000', 'Bela Vista');
    }

    public function test_ctribmun_invalido_e_rejeitado(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('cTribMun');

        new Servico(
            codigoTributacaoNacional: '160201',
            descricao: 'Frete',
            localPrestacao: '3550308',
            codigoTributacaoMunicipal: '1602',
        );
    }

    public function test_substituicao_normaliza_e_valida_motivo(): void
    {
        $builder = $this->builder()
            ->numero(3)
            ->substituirNfse(str_repeat('12345', 10), '1') // '1' → '01'
            ->servicoFreteMunicipal('Frete substituto', '3550308')
            ->valor(100.0);

        $this->assertStringContainsString('<cMotivo>01</cMotivo>', $builder->build()->toXml());

        $this->expectException(ValidationException::class);
        $this->builder()->numero(4)->substituirNfse(str_repeat('12345', 10), '07');
    }

    public function test_texto_latin1_translitera_pontuacao_tipografica(): void
    {
        $this->assertSame(
            'Frete - coleta "expressa" no Bras...',
            Formato::textoLatin1("Frete \u{2014} coleta \u{201C}expressa\u{201D} no Bras\u{2026}"),
        );
        // acentos Latin-1 são preservados
        $this->assertSame('Transporte de cargas São Paulo', Formato::textoLatin1('Transporte de cargas São Paulo'));
        // fora de Latin-1 é removido (emoji, CJK)
        $this->assertSame('Frete', Formato::textoLatin1("Frete \u{1F600}\u{4E2D}"));
    }

    public function test_ambiente_invalido_lanca_excecao_do_pacote(): void
    {
        $this->expectException(ValidationException::class);

        Ambiente::fromConfig('prd');
    }

    public function test_telefone_curto_do_tomador_e_rejeitado(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Telefone');

        \Rumbleh\Nfse\Dps\Tomador::pessoaFisica('12345678901', 'Fulano', telefone: '123');
    }
}
