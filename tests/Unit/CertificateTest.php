<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rumbleh\Nfse\Certificate\Certificate;
use Rumbleh\Nfse\Exceptions\CertificateException;
use Rumbleh\Nfse\Tests\Fixtures\FakeCertificate;

final class CertificateTest extends TestCase
{
    public function test_carrega_pfx_e_extrai_dados(): void
    {
        $cert = FakeCertificate::certificate();

        $this->assertStringContainsString('BEGIN CERTIFICATE', $cert->certPem());
        $this->assertStringContainsString('PRIVATE KEY', $cert->privateKeyPem());
        $this->assertSame(FakeCertificate::CNPJ, $cert->cnpj());
        $this->assertNull($cert->cpf());
        $this->assertFalse($cert->isExpired());
        $cert->assertUsable();
    }

    public function test_cert_base64_sem_cabecalhos(): void
    {
        $cert = FakeCertificate::certificate();
        $b64 = $cert->certBase64();

        $this->assertStringNotContainsString('-----', $b64);
        $this->assertStringNotContainsString("\n", $b64);
        $this->assertNotFalse(base64_decode($b64, true));
    }

    public function test_senha_errada_lanca_excecao(): void
    {
        $this->expectException(CertificateException::class);

        Certificate::fromPfxContent(FakeCertificate::pfxContent(), 'senha-incorreta');
    }

    public function test_arquivo_inexistente_lanca_excecao(): void
    {
        $this->expectException(CertificateException::class);
        $this->expectExceptionMessage('não encontrado');

        Certificate::fromPfx('/caminho/que/nao/existe.pfx', 'x');
    }

    public function test_arquivos_temporarios_para_mtls(): void
    {
        $cert = FakeCertificate::certificate();

        $certFile = $cert->tempCertFile();
        $keyFile = $cert->tempKeyFile();

        $this->assertFileExists($certFile);
        $this->assertFileExists($keyFile);
        $this->assertStringContainsString('BEGIN CERTIFICATE', (string) file_get_contents($certFile));
        $this->assertStringContainsString('PRIVATE KEY', (string) file_get_contents($keyFile));

        // permissões restritas na chave
        $this->assertSame('0600', substr(sprintf('%o', fileperms($keyFile)), -4));
    }
}
