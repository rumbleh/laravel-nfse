<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rumbleh\Nfse\Dps\DpsBuilder;
use Rumbleh\Nfse\Dps\Endereco;
use Rumbleh\Nfse\Dps\Prestador;
use Rumbleh\Nfse\Dps\Tomador;
use Rumbleh\Nfse\Dps\Valores;
use Rumbleh\Nfse\Events\PedidoCancelamento;
use Rumbleh\Nfse\Exceptions\ValidationException;
use Rumbleh\Nfse\Support\Ambiente;
use Rumbleh\Nfse\Tests\Fixtures\FakeCertificate;
use Rumbleh\Nfse\Xml\XmlSigner;
use Rumbleh\Nfse\Xml\XsdValidator;

/**
 * Valida os XMLs gerados pelo pacote contra os XSDs OFICIAIS v1.01
 * (NFSe-ESQUEMAS_XSD-v1.01-20260209) distribuídos em resources/xsd.
 * É a maior garantia local de aderência ao layout nacional.
 */
final class XsdValidationTest extends TestCase
{
    private function builder(): DpsBuilder
    {
        return new DpsBuilder(
            ambiente: Ambiente::Homologacao,
            prestador: new Prestador(
                cnpj: FakeCertificate::CNPJ,
                cpf: null,
                codigoMunicipio: '3550308',
                inscricaoMunicipal: '12345678',
            ),
            seriePadrao: '5',
            verAplic: 'TesteApp1.0',
        );
    }

    public function test_dps_minima_assinada_valida_contra_xsd_oficial(): void
    {
        $dps = $this->builder()
            ->numero(15)
            ->servicoFreteMunicipal('Frete municipal de carga fracionada', '3550308')
            ->valor(350.00)
            ->build();

        $xml = (new XmlSigner(FakeCertificate::certificate()))->sign($dps->toDomDocument(), 'infDPS');

        (new XsdValidator())->validateDps($xml);
        $this->addToAssertionCount(1);
    }

    public function test_dps_completa_assinada_valida_contra_xsd_oficial(): void
    {
        $dps = $this->builder()
            ->numero(16)
            ->emitidaEm(new \DateTimeImmutable('2026-07-07 09:30:00', new \DateTimeZone('America/Sao_Paulo')))
            ->competencia(new \DateTimeImmutable('2026-07-05'))
            ->tomador(Tomador::pessoaJuridica(
                cnpj: '98765432000110',
                razaoSocial: 'Indústria Exemplo S/A',
                endereco: new Endereco('3550308', '01310100', 'Avenida Paulista', '1000', 'Bela Vista', 'Conj. 101'),
                telefone: '11 91234-5678',
                email: 'fiscal@exemplo.com.br',
            ))
            ->servicoFreteMunicipal(
                'Transporte municipal de carga paletizada, coleta na Rua A e entrega na Rua B, mesmo município',
                '3550308',
                codigoNbs: '105011900',
            )
            ->valores(new Valores(
                valorServico: 1234.56,
                tpRetISSQN: Valores::RETENCAO_PELO_TOMADOR,
                descontoIncondicionado: 34.56,
                retencaoIRRF: 18.52,
            ))
            ->build();

        $xml = (new XmlSigner(FakeCertificate::certificate()))->sign($dps->toDomDocument(), 'infDPS');

        (new XsdValidator())->validateDps($xml);
        $this->addToAssertionCount(1);
    }

    public function test_dps_sem_assinatura_tambem_valida(): void
    {
        // Signature é minOccurs=0 no XSD da DPS (obrigatória apenas na API).
        $dps = $this->builder()
            ->numero(17)
            ->servicoFreteMunicipal('Frete teste', '3550308')
            ->valor(10.00)
            ->build();

        (new XsdValidator())->validateDps($dps->toXml());
        $this->addToAssertionCount(1);
    }

    public function test_pedido_de_cancelamento_assinado_valida_contra_xsd_oficial(): void
    {
        $pedido = new PedidoCancelamento(
            ambiente: Ambiente::Homologacao,
            chaveAcesso: str_repeat('1234567890', 5),
            justificativa: 'Nota emitida com valor incorreto para teste',
            codigoMotivo: PedidoCancelamento::MOTIVO_ERRO_NA_EMISSAO,
            verAplic: 'TesteApp1.0',
            cnpjAutor: FakeCertificate::CNPJ,
            cpfAutor: null,
        );

        $this->assertSame(59, strlen($pedido->id()));
        $this->assertMatchesRegularExpression('/^PRE\d{56}$/', $pedido->id());

        $xml = (new XmlSigner(FakeCertificate::certificate()))->sign($pedido->toDomDocument(), 'infPedReg');

        (new XsdValidator())->validatePedRegEvento($xml);
        $this->addToAssertionCount(1);
    }

    public function test_xml_invalido_reporta_erros_do_schema(): void
    {
        $xmlSemValores = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<DPS xmlns="http://www.sped.fazenda.gov.br/nfse" versao="1.01">'
            . '<infDPS Id="DPS' . str_repeat('0', 42) . '"><tpAmb>2</tpAmb></infDPS></DPS>';

        try {
            (new XsdValidator())->validateDps($xmlSemValores);
            $this->fail('Deveria ter lançado ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('RNG6110', $e->getMessage());
            $this->assertNotEmpty($e->errors);
        }
    }
}
