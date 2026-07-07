<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Certificate;

use Rumbleh\Nfse\Exceptions\CertificateException;

/**
 * Certificado digital ICP-Brasil A1 carregado a partir de um arquivo PFX/P12.
 *
 * Mantém o par certificado/chave em memória (PEM) e materializa arquivos
 * temporários apenas quando exigido pelo transporte (mTLS via cURL).
 */
final class Certificate
{
    private ?string $tempCertPath = null;

    private ?string $tempKeyPath = null;

    /**
     * @param string $certPem      Certificado do titular em PEM
     * @param string $privateKeyPem Chave privada em PEM (sem senha)
     * @param string[] $chainPem   Cadeia de certificação (intermediários), em PEM
     */
    public function __construct(
        private readonly string $certPem,
        private readonly string $privateKeyPem,
        private readonly array $chainPem = [],
    ) {
    }

    public static function fromPfx(string $pfxPath, string $password): self
    {
        if (!is_file($pfxPath)) {
            throw new CertificateException("Arquivo de certificado não encontrado: {$pfxPath}");
        }

        $content = file_get_contents($pfxPath);
        if ($content === false) {
            throw new CertificateException("Não foi possível ler o certificado: {$pfxPath}");
        }

        return self::fromPfxContent($content, $password);
    }

    public static function fromPfxContent(string $pfxContent, string $password): self
    {
        $certs = [];
        if (!openssl_pkcs12_read($pfxContent, $certs, $password)) {
            // PHP 8 + OpenSSL 3: PFX antigos usam RC2/3DES ("legacy"); tenta converter.
            $legacy = self::tryLegacyPkcs12($pfxContent, $password);
            if ($legacy === null) {
                throw new CertificateException(
                    'Não foi possível abrir o PFX. Verifique a senha. '
                    . 'Se o certificado for antigo (algoritmo legacy RC2/3DES), instale o pacote openssl com suporte a legacy. '
                    . 'Detalhe OpenSSL: ' . (openssl_error_string() ?: 'sem detalhe')
                );
            }
            $certs = $legacy;
        }

        if (empty($certs['cert']) || empty($certs['pkey'])) {
            throw new CertificateException('PFX aberto, mas sem certificado/chave privada no conteúdo.');
        }

        return new self(
            certPem: $certs['cert'],
            privateKeyPem: $certs['pkey'],
            chainPem: array_values($certs['extracerts'] ?? []),
        );
    }

    /**
     * Fallback para PFX cifrados com algoritmos legacy (RC2/3DES) em OpenSSL 3.
     * Recodifica o PKCS12 usando o binário openssl com -legacy, se disponível.
     *
     * @return array{cert: string, pkey: string, extracerts?: array<int, string>}|null
     */
    private static function tryLegacyPkcs12(string $pfxContent, string $password): ?array
    {
        $openssl = trim((string) shell_exec('command -v openssl 2>/dev/null'));
        if ($openssl === '') {
            return null;
        }

        $tmpIn = tempnam(sys_get_temp_dir(), 'nfse_pfx_');
        $tmpOut = tempnam(sys_get_temp_dir(), 'nfse_pem_');
        if ($tmpIn === false || $tmpOut === false) {
            return null;
        }

        try {
            chmod($tmpIn, 0600);
            chmod($tmpOut, 0600);
            file_put_contents($tmpIn, $pfxContent);
            $cmd = sprintf(
                '%s pkcs12 -in %s -out %s -nodes -legacy -passin env:NFSE_PFX_PASS',
                escapeshellarg($openssl),
                escapeshellarg($tmpIn),
                escapeshellarg($tmpOut),
            );

            // A senha vai APENAS no ambiente do processo filho (não em argv,
            // não em putenv global do processo PHP).
            $proc = @proc_open(
                $cmd,
                [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
                $pipes,
                null,
                array_merge(getenv(), ['NFSE_PFX_PASS' => $password]),
            );
            if ($proc === false) {
                return null;
            }
            $exitCode = proc_close($proc);

            if ($exitCode !== 0) {
                return null;
            }

            $pem = (string) file_get_contents($tmpOut);
            $cert = null;
            $extras = [];
            if (preg_match_all('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pem, $m)) {
                $cert = $m[0][0] ?? null;
                $extras = array_slice($m[0], 1);
            }
            $pkey = null;
            if (preg_match('/-----BEGIN (?:ENCRYPTED |RSA |EC )?PRIVATE KEY-----.*?-----END (?:ENCRYPTED |RSA |EC )?PRIVATE KEY-----/s', $pem, $mk)) {
                $pkey = $mk[0];
            }

            if ($cert === null || $pkey === null) {
                return null;
            }

            return ['cert' => $cert, 'pkey' => $pkey, 'extracerts' => $extras];
        } finally {
            @unlink($tmpIn);
            @unlink($tmpOut);
        }
    }

    public function certPem(): string
    {
        return $this->certPem;
    }

    public function privateKeyPem(): string
    {
        return $this->privateKeyPem;
    }

    /** @return string[] */
    public function chainPem(): array
    {
        return $this->chainPem;
    }

    /**
     * Conteúdo do certificado em base64 puro (sem cabeçalhos PEM nem quebras),
     * como exigido no elemento X509Certificate da assinatura XML.
     */
    public function certBase64(): string
    {
        $clean = preg_replace('/-----.*?-----|\s/', '', $this->certPem);

        return (string) $clean;
    }

    /** @return array<string, mixed> */
    public function parsed(): array
    {
        $parsed = openssl_x509_parse($this->certPem);
        if ($parsed === false) {
            throw new CertificateException('Não foi possível interpretar o certificado X.509.');
        }

        return $parsed;
    }

    public function validFrom(): \DateTimeImmutable
    {
        return (new \DateTimeImmutable())->setTimestamp((int) $this->parsed()['validFrom_time_t']);
    }

    public function validTo(): \DateTimeImmutable
    {
        return (new \DateTimeImmutable())->setTimestamp((int) $this->parsed()['validTo_time_t']);
    }

    public function isExpired(): bool
    {
        return $this->validTo() < new \DateTimeImmutable();
    }

    public function commonName(): string
    {
        return (string) ($this->parsed()['subject']['CN'] ?? '');
    }

    /**
     * Extrai o CNPJ do certificado e-CNPJ (convenção ICP-Brasil: CN = "RAZAO SOCIAL:CNPJ").
     */
    public function cnpj(): ?string
    {
        $cn = $this->commonName();
        if (preg_match('/:(\d{14})$/', $cn, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Extrai o CPF quando for um e-CPF (CN = "NOME:CPF").
     */
    public function cpf(): ?string
    {
        $cn = $this->commonName();
        if (preg_match('/:(\d{11})$/', $cn, $m)) {
            return $m[1];
        }

        return null;
    }

    public function assertUsable(): void
    {
        if ($this->isExpired()) {
            throw new CertificateException(sprintf(
                'Certificado expirado em %s. Renove o certificado A1 antes de emitir.',
                $this->validTo()->format('d/m/Y H:i:s'),
            ));
        }

        $key = openssl_pkey_get_private($this->privateKeyPem);
        if ($key === false) {
            throw new CertificateException('Chave privada inválida ou ilegível.');
        }
    }

    /**
     * Caminho de um arquivo temporário contendo certificado + cadeia (PEM),
     * para uso como CURLOPT_SSLCERT (mTLS).
     */
    public function tempCertFile(): string
    {
        if ($this->tempCertPath === null || !is_file($this->tempCertPath)) {
            $pem = $this->certPem . "\n" . implode("\n", $this->chainPem);
            $this->tempCertPath = $this->writeTemp('nfse_cert_', $pem);
        }

        return $this->tempCertPath;
    }

    /**
     * Caminho de um arquivo temporário contendo a chave privada (PEM),
     * para uso como CURLOPT_SSLKEY (mTLS).
     */
    public function tempKeyFile(): string
    {
        if ($this->tempKeyPath === null || !is_file($this->tempKeyPath)) {
            $this->tempKeyPath = $this->writeTemp('nfse_key_', $this->privateKeyPem);
        }

        return $this->tempKeyPath;
    }

    private function writeTemp(string $prefix, string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);
        if ($path === false) {
            throw new CertificateException('Não foi possível criar arquivo temporário para o certificado.');
        }
        // restringe permissões ANTES de gravar o material sensível
        chmod($path, 0600);
        if (file_put_contents($path, $content) === false) {
            @unlink($path);
            throw new CertificateException('Não foi possível gravar arquivo temporário do certificado.');
        }

        return $path;
    }

    public function __destruct()
    {
        foreach ([$this->tempCertPath, $this->tempKeyPath] as $path) {
            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
        }
    }
}
