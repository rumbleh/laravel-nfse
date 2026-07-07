<?php

/**
 * PASSO 4 — Baixa o DANFSE (PDF) de uma NFS-e.
 *
 *   php danfse.php {chave} [arquivo.pdf]
 *
 * Tenta a API do ADN (suspensa em 01/07/2026 pela NT 008) e, em fallback,
 * o download autenticado por certificado no Emissor Nacional web.
 * Alternativa recomendada para volume: geração local (docs/08-danfse.md).
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Rumbleh\Nfse\Exceptions\NfseException;

$chave = $argv[1] ?? null;
if (!$chave) {
    falha('Uso: php danfse.php {chave} [saida.pdf]');
}
$arquivo = $argv[2] ?? __DIR__ . "/danfse-{$chave}.pdf";

try {
    titulo('Baixando DANFSE');
    $pdf = nfse()->danfse($chave);
} catch (NfseException $e) {
    falha($e->getMessage());
}

file_put_contents($arquivo, $pdf);
echo 'DANFSE salvo em ' . $arquivo . ' (' . number_format(strlen($pdf) / 1024, 1) . " KB)\n";
echo "Em homologação o PDF traz a tarja \"NFS-e SEM VALIDADE JURÍDICA\".\n";
