<?php

/**
 * Bootstrap dos exemplos — monta o NfseManager SEM Laravel.
 *
 * Configure copiando .env.exemplo para .env nesta pasta (ou exporte as
 * variáveis no shell) e rode qualquer exemplo:
 *
 *   cd examples && cp .env.exemplo .env  # edite com seus dados
 *   php verificar_ambiente.php
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

// Parser mínimo de .env (os exemplos não dependem de vlucas/phpdotenv)
$envFile = __DIR__ . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
        $linha = trim($linha);
        if ($linha === '' || str_starts_with($linha, '#') || !str_contains($linha, '=')) {
            continue;
        }
        [$chave, $valor] = explode('=', $linha, 2);
        $valor = trim($valor, " \t\"'");
        if (getenv(trim($chave)) === false) {
            putenv(trim($chave) . '=' . $valor);
        }
    }
}

function env_ou(string $chave, ?string $default = null): ?string
{
    $valor = getenv($chave);

    return ($valor === false || $valor === '') ? $default : $valor;
}

function config_nfse(): array
{
    // Fora do Laravel montamos o array de config na mão (mesma estrutura de config/nfse.php):
    return [
        'ambiente' => env_ou('NFSE_AMBIENTE', 'homologacao'),
        'certificado' => [
            'caminho' => env_ou('NFSE_CERT_PATH'),
            'senha' => env_ou('NFSE_CERT_PASSWORD'),
        ],
        'prestador' => [
            'cnpj' => env_ou('NFSE_PRESTADOR_CNPJ'),
            'cpf' => env_ou('NFSE_PRESTADOR_CPF'),
            'inscricao_municipal' => env_ou('NFSE_PRESTADOR_IM'),
            'codigo_municipio' => env_ou('NFSE_PRESTADOR_MUNICIPIO'),
            'op_simples_nacional' => (int) env_ou('NFSE_OPSIMPNAC', '1'),
            'regime_apuracao_sn' => env_ou('NFSE_REGAPTRIBSN') !== null ? (int) env_ou('NFSE_REGAPTRIBSN') : null,
            'regime_especial' => (int) env_ou('NFSE_REGESPTRIB', '0'),
        ],
        'serie' => env_ou('NFSE_SERIE', '1'),
        'ver_aplic' => env_ou('NFSE_VER_APLIC', 'RumblehNfse1.0'),
        'assinatura' => ['algoritmo' => env_ou('NFSE_SIGN_ALGO', 'sha1')],
        'validar_schema' => env_ou('NFSE_VALIDAR_SCHEMA', 'true') !== 'false',
        'urls' => [
            'sefin' => [
                'producao' => env_ou('NFSE_URL_SEFIN_PROD', 'https://sefin.nfse.gov.br/SefinNacional'),
                'homologacao' => env_ou('NFSE_URL_SEFIN_HOM', 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional'),
            ],
            'adn' => [
                'producao' => env_ou('NFSE_URL_ADN_PROD', 'https://adn.nfse.gov.br'),
                'homologacao' => env_ou('NFSE_URL_ADN_HOM', 'https://adn.producaorestrita.nfse.gov.br'),
            ],
            'emissor_nacional' => [
                'producao' => env_ou('NFSE_URL_EMISSOR_PROD', 'https://www.nfse.gov.br/EmissorNacional'),
                'homologacao' => env_ou('NFSE_URL_EMISSOR_HOM', 'https://www.producaorestrita.nfse.gov.br/EmissorNacional'),
            ],
        ],
        'http' => [
            'timeout' => 60,
            'connect_timeout' => 15,
            'retries' => 2,
            'retry_delay_ms' => 1500,
        ],
        'storage_path' => env_ou('NFSE_STORAGE_PATH', __DIR__ . '/xml'),
    ];
}

function nfse(): Rumbleh\Nfse\NfseManager
{
    return new Rumbleh\Nfse\NfseManager(config_nfse());
}

function falha(string $mensagem): never
{
    fwrite(STDERR, "ERRO: {$mensagem}\n");
    exit(1);
}

function titulo(string $texto): void
{
    echo "\n\033[1m== {$texto} ==\033[0m\n";
}
