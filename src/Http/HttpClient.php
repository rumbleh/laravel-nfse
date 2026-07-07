<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Http;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\ConnectException;
use Psr\Http\Message\ResponseInterface;
use Rumbleh\Nfse\Certificate\Certificate;
use Rumbleh\Nfse\Exceptions\ApiException;
use Rumbleh\Nfse\Exceptions\NfseException;

/**
 * Cliente HTTP com autenticação mútua TLS (mTLS) para os webservices do
 * Sistema Nacional NFS-e.
 *
 * A identidade do contribuinte é o próprio certificado da conexão — não há
 * token/API key. Sem certificado válido o SEFIN responde 403 (IIS) e o ADN
 * responde 496 (nginx "SSL Certificate Required").
 *
 * Retry automático com backoff APENAS para métodos idempotentes (GET/HEAD):
 * re-enviar um POST /nfse após timeout/500 poderia duplicar a emissão — a
 * recuperação segura de POST é feita em camada superior (SefinClient) via
 * consulta ao Id determinístico da DPS.
 */
class HttpClient
{
    private ?Client $client = null;

    public function __construct(
        private readonly Certificate $certificate,
        private readonly int $timeout = 60,
        private readonly int $connectTimeout = 15,
        private readonly int $retries = 2,
        private readonly int $retryDelayMs = 1500,
    ) {
    }

    public function get(string $url, array $headers = []): ResponseInterface
    {
        return $this->request('GET', $url, null, $headers);
    }

    public function head(string $url): ResponseInterface
    {
        return $this->request('HEAD', $url);
    }

    /** @param array<string, mixed> $json */
    public function postJson(string $url, array $json): ResponseInterface
    {
        return $this->request('POST', $url, $json);
    }

    public function request(string $method, string $url, ?array $json = null, array $headers = []): ResponseInterface
    {
        $this->certificate->assertUsable();

        $options = [
            'headers' => array_merge([
                'Accept' => 'application/json',
            ], $headers),
            'http_errors' => false,
            'timeout' => $this->timeout,
            'connect_timeout' => $this->connectTimeout,
            // TLS 1.2 com autenticação mútua (requisito do Sistema Nacional)
            'curl' => [
                CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
            ],
        ];

        // libcurl >= 7.71: certificado/chave direto da memória — a chave
        // privada não toca o disco. Fallback: arquivos temporários 0600.
        if (defined('CURLOPT_SSLCERT_BLOB')
            && version_compare(curl_version()['version'], '7.71.0', '>=')) {
            $options['curl'][CURLOPT_SSLCERT_BLOB] = $this->certificate->certPem() . "\n"
                . implode("\n", $this->certificate->chainPem());
            $options['curl'][CURLOPT_SSLKEY_BLOB] = $this->certificate->privateKeyPem();
        } else {
            $options['cert'] = $this->certificate->tempCertFile();
            $options['ssl_key'] = $this->certificate->tempKeyFile();
        }

        if ($json !== null) {
            $options['json'] = $json;
        }

        $idempotente = in_array(strtoupper($method), ['GET', 'HEAD'], true);

        $tentativa = 0;
        do {
            $tentativa++;
            try {
                $response = $this->client()->request($method, $url, $options);
            } catch (ConnectException $e) {
                if ($idempotente && $tentativa <= $this->retries) {
                    usleep($this->retryDelayMs * 1000 * $tentativa);
                    continue;
                }
                throw new NfseException(
                    "Falha de conexão com {$url}: {$e->getMessage()}",
                    previous: $e,
                );
            } catch (BadResponseException $e) {
                $response = $e->getResponse();
            }

            $status = $response->getStatusCode();

            // 500/502/503/504 transitórios são comuns (sobretudo em Produção Restrita).
            if ($idempotente && in_array($status, [500, 502, 503, 504], true) && $tentativa <= $this->retries) {
                usleep($this->retryDelayMs * 1000 * $tentativa);
                continue;
            }

            $this->assertCertificadoAceito($response, $url);

            return $response;
        } while (true);
    }

    private function assertCertificadoAceito(ResponseInterface $response, string $url): void
    {
        $status = $response->getStatusCode();
        if ($status !== 496 && $status !== 403) {
            return;
        }

        $body = (string) $response->getBody();

        // 403 com corpo JSON é erro de negócio da API (segue para o parser).
        // 496 (nginx/ADN) e 403 não-JSON (página HTML do IIS/SEFIN ou corpo
        // vazio) indicam recusa do certificado no mTLS.
        if ($status === 403 && trim($body) !== '' && json_decode($body) !== null) {
            return;
        }

        throw new ApiException(
            "O servidor recusou a conexão mTLS ({$status}) em {$url}. "
            . 'Verifique se o certificado é ICP-Brasil (A1), está dentro da validade e possui '
            . '"Autenticação de Cliente" no KeyUsage. Detalhe: '
            . substr(trim(strip_tags($body)), 0, 300),
            httpStatus: $status,
            rawBody: $body,
        );
    }

    private function client(): Client
    {
        return $this->client ??= new Client();
    }
}
