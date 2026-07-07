<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rumbleh\Nfse\Dps\Dps;
use Rumbleh\Nfse\Dps\DpsBuilder;
use Rumbleh\Nfse\Dps\Endereco;
use Rumbleh\Nfse\Dps\Prestador;
use Rumbleh\Nfse\Dps\Servico;
use Rumbleh\Nfse\Dps\Tomador;
use Rumbleh\Nfse\Dps\Valores;
use Rumbleh\Nfse\Exceptions\ValidationException;
use Rumbleh\Nfse\Support\Ambiente;

final class DpsTest extends TestCase
{
    private function prestador(): Prestador
    {
        return new Prestador(
            cnpj: '12345678000195',
            cpf: null,
            codigoMunicipio: '3550308',
        );
    }

    private function builder(): DpsBuilder
    {
        return new DpsBuilder(
            ambiente: Ambiente::Homologacao,
            prestador: $this->prestador(),
            seriePadrao: '1',
            verAplic: 'TesteApp1.0',
        );
    }

    public function test_id_da_dps_tem_45_caracteres_no_formato_oficial(): void
    {
        $dps = $this->builder()
            ->numero(15)
            ->servicoFreteMunicipal('Frete municipal de teste', '3550308')
            ->valor(100.0)
            ->build();

        $id = $dps->id();

        // "DPS" + cLocEmi(7) + tipoInsc(1) + inscricao(14) + serie(5) + numero(15)
        $this->assertSame(45, strlen($id));
        $this->assertMatchesRegularExpression('/^DPS\d{42}$/', $id);
        $this->assertSame('DPS' . '3550308' . '2' . '12345678000195' . '00001' . '000000000000015', $id);
    }

    public function test_id_com_prestador_cpf_completa_com_zeros(): void
    {
        $prestador = new Prestador(cnpj: null, cpf: '12345678901', codigoMunicipio: '3550308');
        $dps = new Dps(
            ambiente: Ambiente::Homologacao,
            prestador: $prestador,
            servico: Servico::freteMunicipal('Frete teste', '3550308'),
            valores: Valores::simples(50.0),
            serie: '1',
            numero: '1',
            dataEmissao: new \DateTimeImmutable('2026-07-07 10:00:00'),
            competencia: new \DateTimeImmutable('2026-07-07'),
            verAplic: 'TesteApp1.0',
        );

        // tipo de inscrição 1 (CPF) e CPF com 000 à esquerda
        $this->assertSame('DPS' . '3550308' . '1' . '00012345678901' . '00001' . '000000000000001', $dps->id());
    }

    public function test_xml_minimo_na_ordem_do_xsd(): void
    {
        $dps = $this->builder()
            ->numero(15)
            ->emitidaEm(new \DateTimeImmutable('2026-07-07 10:00:00', new \DateTimeZone('America/Sao_Paulo')))
            ->competencia(new \DateTimeImmutable('2026-07-07'))
            ->servicoFreteMunicipal('Frete de carga dentro do município', '3550308')
            ->valor(350.5)
            ->build();

        $xml = $dps->toXml();

        $this->assertStringContainsString('<DPS xmlns="http://www.sped.fazenda.gov.br/nfse" versao="1.01">', $xml);
        $this->assertStringContainsString('<tpAmb>2</tpAmb>', $xml);
        $this->assertStringContainsString('<dhEmi>2026-07-07T10:00:00-03:00</dhEmi>', $xml);
        $this->assertStringContainsString('<serie>1</serie>', $xml);
        $this->assertStringContainsString('<nDPS>15</nDPS>', $xml);
        $this->assertStringContainsString('<dCompet>2026-07-07</dCompet>', $xml);
        $this->assertStringContainsString('<tpEmit>1</tpEmit>', $xml);
        $this->assertStringContainsString('<cLocEmi>3550308</cLocEmi>', $xml);
        $this->assertStringContainsString('<cTribNac>160201</cTribNac>', $xml);
        $this->assertStringContainsString('<cLocPrestacao>3550308</cLocPrestacao>', $xml);
        $this->assertStringContainsString('<vServ>350.50</vServ>', $xml);
        $this->assertStringContainsString('<tribISSQN>1</tribISSQN>', $xml);
        $this->assertStringContainsString('<tpRetISSQN>1</tpRetISSQN>', $xml);
        $this->assertStringContainsString('<indTotTrib>0</indTotTrib>', $xml);

        // ordem: serie ANTES de nDPS, prest antes de serv, valores por último
        $this->assertLessThan(strpos($xml, '<nDPS>'), strpos($xml, '<serie>'));
        $this->assertLessThan(strpos($xml, '<serv>'), strpos($xml, '<prest>'));
        $this->assertLessThan(strpos($xml, '<valores>'), strpos($xml, '<serv>'));

        // alíquota não informada por default (municípios conveniados rejeitam com E0617)
        $this->assertStringNotContainsString('<pAliq>', $xml);
    }

    public function test_tomador_pj_com_endereco_completo(): void
    {
        $dps = $this->builder()
            ->numero(1)
            ->servicoFreteMunicipal('Frete', '3550308')
            ->tomador(Tomador::pessoaJuridica(
                cnpj: '98.765.432/0001-10',
                razaoSocial: 'Cliente Exemplo Ltda',
                endereco: new Endereco(
                    codigoMunicipio: '3550308',
                    cep: '01310-100',
                    logradouro: 'Avenida Paulista',
                    numero: '1000',
                    bairro: 'Bela Vista',
                ),
            ))
            ->valor(100.0)
            ->build();

        $xml = $dps->toXml();

        $this->assertStringContainsString('<toma><CNPJ>98765432000110</CNPJ><xNome>Cliente Exemplo Ltda</xNome>', $xml);
        $this->assertStringContainsString('<endNac><cMun>3550308</cMun><CEP>01310100</CEP></endNac>', $xml);
        $this->assertStringContainsString('<xLgr>Avenida Paulista</xLgr><nro>1000</nro><xBairro>Bela Vista</xBairro>', $xml);
    }

    public function test_tomador_pj_sem_endereco_e_rejeitado(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('E0235');

        Tomador::pessoaJuridica('98765432000110', 'Cliente', endereco: null);
    }

    public function test_serie_fora_da_faixa_de_api_e_rejeitada(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('E0010');

        $this->builder()
            ->numero(1)
            ->serie(70001) // faixa do Emissor Web
            ->servicoFreteMunicipal('Frete', '3550308')
            ->valor(100.0)
            ->build();
    }

    public function test_retencao_pelo_tomador_exige_tomador_identificado(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('E0204');

        $this->builder()
            ->numero(1)
            ->servicoFreteMunicipal('Frete', '3550308')
            ->valor(100.0)
            ->issRetidoPeloTomador()
            ->build();
    }

    public function test_competencia_posterior_a_emissao_e_rejeitada(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('E0015');

        $this->builder()
            ->numero(1)
            ->emitidaEm(new \DateTimeImmutable('2026-07-07'))
            ->competencia(new \DateTimeImmutable('2026-07-08'))
            ->servicoFreteMunicipal('Frete', '3550308')
            ->valor(100.0)
            ->build();
    }

    public function test_substituicao_gera_grupo_subst(): void
    {
        $chave = str_repeat('12345', 10);
        $dps = $this->builder()
            ->numero(2)
            ->substituirNfse($chave, '99', 'Correção de valores da nota')
            ->servicoFreteMunicipal('Frete', '3550308')
            ->valor(100.0)
            ->build();

        $xml = $dps->toXml();
        $this->assertStringContainsString("<subst><chSubstda>{$chave}</chSubstda><cMotivo>99</cMotivo>", $xml);
        // subst deve vir ANTES de prest (ordem do XSD)
        $this->assertLessThan(strpos($xml, '<prest>'), strpos($xml, '<subst>'));
    }

    public function test_aliquota_maior_que_5_e_rejeitada(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('E0595');

        new Valores(valorServico: 100.0, aliquota: 5.5);
    }

    public function test_frete_intermunicipal_nao_tem_atalho(): void
    {
        // Documentação viva: o preset exige o município de execução —
        // transporte que cruza municípios é ICMS/CT-e, não NFS-e.
        $servico = Servico::freteMunicipal('Frete', '3550308');
        $this->assertSame('160201', $servico->codigoTributacaoNacional);
    }
}
