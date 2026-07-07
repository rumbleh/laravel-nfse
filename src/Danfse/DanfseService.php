<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Danfse;

use Rumbleh\Nfse\Exceptions\ApiException;
use Rumbleh\Nfse\Exceptions\NfseException;
use Rumbleh\Nfse\Http\AdnClient;
use Rumbleh\Nfse\Http\HttpClient;

/**
 * Obtenção do DANFSE (Documento Auxiliar da NFS-e) em PDF.
 *
 * Estratégia em camadas, na ordem:
 *  1. API do ADN (GET /danfse/{chave}) — oficialmente SUSPENSA em 01/07/2026
 *     pela NT 008, mas tentada primeiro caso volte/ainda responda;
 *  2. Fallback via Emissor Nacional web: login por certificado (mTLS) captura
 *     cookies de sessão e baixa /Notas/Download/DANFSe/{chave};
 *  3. Se ambos falharem, oriente a geração local a partir do XML da NFS-e
 *     conforme a NT 008 (ver docs/08-danfse.md — há bibliotecas prontas).
 */
class DanfseService
{
    public function __construct(
        private readonly AdnClient $adn,
        private readonly HttpClient $http,
        private readonly string $emissorNacionalBaseUrl,
    ) {
    }

    /** @return string Bytes do PDF */
    public function baixar(string $chaveAcesso): string
    {
        try {
            return $this->adn->baixarDanfse($chaveAcesso);
        } catch (ApiException $e) {
            $erroAdn = $e->getMessage();
        }

        try {
            return $this->baixarViaEmissorNacional($chaveAcesso);
        } catch (NfseException $e) {
            throw new NfseException(
                "Não foi possível obter o DANFSE de {$chaveAcesso} por nenhum canal. "
                . "ADN: {$erroAdn} | Emissor Nacional web: {$e->getMessage()} | "
                . 'Alternativa: gere o PDF localmente a partir do XML da NFS-e (NT 008) — veja docs/08-danfse.md.',
            );
        }
    }

    /**
     * Login por certificado no Emissor Nacional web e download do PDF.
     */
    private function baixarViaEmissorNacional(string $chaveAcesso): string
    {
        $base = rtrim($this->emissorNacionalBaseUrl, '/');

        // 1. Autentica por certificado; o 302 de sucesso carrega os cookies de sessão.
        $auth = $this->http->request('GET', $base . '/Certificado', headers: [
            'Accept' => 'text/html,application/xhtml+xml',
        ]);

        $cookies = [];
        foreach ($auth->getHeader('Set-Cookie') as $setCookie) {
            $par = explode(';', $setCookie, 2)[0];
            if (str_contains($par, '=')) {
                $cookies[] = trim($par);
            }
        }
        if ($cookies === []) {
            throw new NfseException(
                'Login por certificado no Emissor Nacional não retornou cookies de sessão '
                . '(HTTP ' . $auth->getStatusCode() . ').'
            );
        }

        // 2. Baixa o PDF autenticado.
        $chave = preg_replace('/\D/', '', $chaveAcesso);
        $pdf = $this->http->request('GET', $base . '/Notas/Download/DANFSe/' . $chave, headers: [
            'Cookie' => implode('; ', $cookies),
            'Accept' => 'application/pdf',
        ]);

        $body = (string) $pdf->getBody();
        if ($pdf->getStatusCode() !== 200 || !str_starts_with($body, '%PDF')) {
            throw new NfseException(
                'Download do DANFSE via Emissor Nacional falhou (HTTP ' . $pdf->getStatusCode() . '). '
                . 'A nota pertence ao certificado desta conexão?'
            );
        }

        return $body;
    }
}
