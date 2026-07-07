<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rumbleh\Nfse\Dps\DpsBuilder;
use Rumbleh\Nfse\Dps\Prestador;
use Rumbleh\Nfse\Support\Ambiente;
use Rumbleh\Nfse\Tests\Fixtures\FakeCertificate;
use Rumbleh\Nfse\Xml\XmlSigner;

final class XmlSignerTest extends TestCase
{
    private function dpsXmlDoc(): \DOMDocument
    {
        $builder = new DpsBuilder(
            ambiente: Ambiente::Homologacao,
            prestador: new Prestador(cnpj: FakeCertificate::CNPJ, cpf: null, codigoMunicipio: '3550308'),
            seriePadrao: '1',
            verAplic: 'TesteApp1.0',
        );

        return $builder
            ->numero(7)
            ->servicoFreteMunicipal('Frete municipal de teste para assinatura', '3550308')
            ->valor(123.45)
            ->build()
            ->toDomDocument();
    }

    public function test_assinatura_sha1_estrutura_do_manual(): void
    {
        $signer = new XmlSigner(FakeCertificate::certificate(), 'sha1');
        $xml = $signer->sign($this->dpsXmlDoc(), 'infDPS');

        $this->assertStringContainsString('<Signature xmlns="http://www.w3.org/2000/09/xmldsig#">', $xml);
        $this->assertStringContainsString('Algorithm="http://www.w3.org/TR/2001/REC-xml-c14n-20010315"', $xml);
        $this->assertStringContainsString('Algorithm="http://www.w3.org/2000/09/xmldsig#rsa-sha1"', $xml);
        $this->assertStringContainsString('Algorithm="http://www.w3.org/2000/09/xmldsig#enveloped-signature"', $xml);
        $this->assertStringContainsString('Algorithm="http://www.w3.org/2000/09/xmldsig#sha1"', $xml);
        $this->assertMatchesRegularExpression('/<Reference URI="#DPS\d{42}">/', $xml);
        $this->assertStringContainsString('<X509Certificate>', $xml);

        // proibidos pelo manual (seção 7.3.3)
        $this->assertStringNotContainsString('X509SubjectName', $xml);
        $this->assertStringNotContainsString('X509IssuerSerial', $xml);
        $this->assertStringNotContainsString('KeyValue', $xml);

        // exatamente 2 transforms
        $this->assertSame(2, substr_count($xml, '<Transform '));
    }

    public function test_assinatura_sha1_verifica_localmente(): void
    {
        $signer = new XmlSigner(FakeCertificate::certificate(), 'sha1');
        $xml = $signer->sign($this->dpsXmlDoc(), 'infDPS');

        $this->assertTrue($signer->verify($xml, 'infDPS'));
    }

    public function test_assinatura_sha256_verifica_localmente(): void
    {
        $signer = new XmlSigner(FakeCertificate::certificate(), 'sha256');
        $xml = $signer->sign($this->dpsXmlDoc(), 'infDPS');

        $this->assertStringContainsString('Algorithm="http://www.w3.org/2001/04/xmldsig-more#rsa-sha256"', $xml);
        $this->assertStringContainsString('Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"', $xml);
        $this->assertTrue($signer->verify($xml, 'infDPS'));
    }

    public function test_alterar_xml_apos_assinar_invalida(): void
    {
        $signer = new XmlSigner(FakeCertificate::certificate(), 'sha1');
        $xml = $signer->sign($this->dpsXmlDoc(), 'infDPS');

        $adulterado = str_replace('123.45', '999.99', $xml);

        $this->assertFalse($signer->verify($adulterado, 'infDPS'));
    }

    public function test_assinatura_e_irma_do_infdps_dentro_de_dps(): void
    {
        $signer = new XmlSigner(FakeCertificate::certificate(), 'sha1');
        $xml = $signer->sign($this->dpsXmlDoc(), 'infDPS');

        $doc = new \DOMDocument();
        $doc->loadXML($xml);

        $root = $doc->documentElement;
        $this->assertSame('DPS', $root->localName);

        $filhos = [];
        foreach ($root->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                $filhos[] = $node->localName;
            }
        }
        $this->assertSame(['infDPS', 'Signature'], $filhos);
    }
}
