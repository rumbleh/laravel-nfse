<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Tests\Fixtures;

use Rumbleh\Nfse\Certificate\Certificate;

/**
 * Gera em runtime um certificado autoassinado no padrão de nomes ICP-Brasil
 * (CN = "RAZAO SOCIAL:CNPJ") para testar assinatura e carga de PFX sem
 * depender de um certificado real.
 */
final class FakeCertificate
{
    public const PASSWORD = 'senha-teste';

    public const CNPJ = '99999999000191';

    public static function pfxContent(): string
    {
        // openssl.cnf mínimo próprio: openssl_pkey_new/csr_new falham em
        // ambientes sem config do sistema (Windows, containers enxutos).
        $cnf = sys_get_temp_dir() . '/nfse-test-openssl.cnf';
        if (!is_file($cnf)) {
            file_put_contents($cnf, "distinguished_name = req_dn\n[req_dn]\n");
        }

        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
            'config' => $cnf,
        ];

        $dn = [
            'countryName' => 'BR',
            'organizationName' => 'ICP-Brasil',
            'organizationalUnitName' => 'Teste',
            'commonName' => 'EMPRESA TESTE LTDA:' . self::CNPJ,
        ];

        $key = openssl_pkey_new($config);
        if ($key === false) {
            throw new \RuntimeException('Falha ao gerar chave de teste: ' . openssl_error_string());
        }

        $csr = openssl_csr_new($dn, $key, $config);
        $cert = openssl_csr_sign($csr, null, $key, 365, $config);
        if ($cert === false) {
            throw new \RuntimeException('Falha ao autoassinar certificado de teste.');
        }

        $pfx = '';
        if (!openssl_pkcs12_export($cert, $pfx, $key, self::PASSWORD)) {
            throw new \RuntimeException('Falha ao exportar PFX de teste.');
        }

        return $pfx;
    }

    public static function certificate(): Certificate
    {
        return Certificate::fromPfxContent(self::pfxContent(), self::PASSWORD);
    }
}
