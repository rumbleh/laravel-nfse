<?php

/**
 * PASSO 5 — Cancela uma NFS-e (evento e101101).
 *
 *   php cancelar.php {chave} "justificativa com pelo menos 15 caracteres" [--motivo=1]
 *
 * Motivos: 1 = erro na emissão | 2 = serviço não prestado | 9 = outros
 * ATENÇÃO: cancelamento não pode ser revertido (Res. CGNFS-E 3/2023, art. 7º).
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Rumbleh\Nfse\Exceptions\ApiException;
use Rumbleh\Nfse\Exceptions\NfseException;
use Rumbleh\Nfse\Support\Ambiente;

// getopt() do PHP para no primeiro argumento posicional — parsing manual
// para aceitar as opções após a chave/justificativa, como documentado.
$posicionais = [];
$opcoes = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--motivo=(\d+)$/', $arg, $m)) {
        $opcoes['motivo'] = $m[1];
    } elseif ($arg === '--sim') {
        $opcoes['sim'] = true;
    } elseif (str_starts_with($arg, '--')) {
        falha("Opção desconhecida: {$arg}");
    } else {
        $posicionais[] = $arg;
    }
}
$chave = $posicionais[0] ?? null;
$justificativa = $posicionais[1] ?? null;

if (!$chave || !$justificativa) {
    falha('Uso: php cancelar.php {chave} "justificativa (15-255 chars)" [--motivo=1] [--sim]');
}

$nfse = nfse();

if ($nfse->ambiente() === Ambiente::Producao && !isset($opcoes['sim'])) {
    echo "Ambiente de PRODUÇÃO — o cancelamento é DEFINITIVO.\n";
    echo "Confirma o cancelamento da NFS-e {$chave}? (digite 'sim'): ";
    if (trim((string) fgets(STDIN)) !== 'sim') {
        echo "Abortado.\n";
        exit(0);
    }
}

try {
    titulo('Cancelando');
    $resultado = $nfse->cancelar($chave, $justificativa, (int) ($opcoes['motivo'] ?? 1));
} catch (ApiException $e) {
    echo "Cancelamento REJEITADO (HTTP {$e->httpStatus}):\n";
    foreach ($e->erros as $erro) {
        printf("  [%s] %s %s\n", $erro['codigo'] ?? '?', $erro['descricao'] ?? $erro['mensagem'] ?? '', $erro['complemento'] ?? '');
    }
    exit(1);
} catch (NfseException $e) {
    falha($e->getMessage());
}

echo "NFS-e cancelada com sucesso.\n";
echo 'Processado em: ' . ($resultado->dataHoraProcessamento ?? '?') . "\n";

$arquivo = __DIR__ . "/xml/evento-cancelamento-{$chave}.xml";
@mkdir(dirname($arquivo), 0750, true);
file_put_contents($arquivo, $resultado->eventoXml);
echo "XML do evento salvo em {$arquivo}\n";
