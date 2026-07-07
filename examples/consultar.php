<?php

/**
 * PASSO 3 — Consulta uma NFS-e.
 *
 *   php consultar.php {chave-de-acesso-50-digitos}
 *   php consultar.php --numero=123               # pela SUA numeração de DPS
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Rumbleh\Nfse\Exceptions\NfseException;

$opcoes = getopt('', ['numero:', 'serie:']);
// argumento posicional só é chave se não for uma opção --*
$chave = (isset($argv[1]) && !str_starts_with($argv[1], '--')) ? $argv[1] : null;

$nfse = nfse();

try {
    if (!$chave && isset($opcoes['numero'])) {
        titulo('Recuperando chave pelo número da DPS');
        $chave = $nfse->consultarChavePorNumero($opcoes['numero'], $opcoes['serie'] ?? null);
        if ($chave === null) {
            falha('Nenhuma NFS-e emitida para essa DPS.');
        }
        echo "Chave: {$chave}\n";
    }

    if (!$chave) {
        falha("Uso: php consultar.php {chave} | php consultar.php --numero=N");
    }

    titulo('Consultando NFS-e');
    $xml = $nfse->consultarNfse($chave);
} catch (NfseException $e) {
    falha($e->getMessage());
}

$arquivo = __DIR__ . "/xml/consulta-{$chave}.xml";
@mkdir(dirname($arquivo), 0750, true);
file_put_contents($arquivo, $xml);

echo "XML salvo em {$arquivo}\n\n";

// resumo legível
$doc = new DOMDocument();
$doc->loadXML($xml);
foreach (['nNFSe', 'dhProc', 'cStat', 'xLocEmi', 'xTribNac', 'vLiq'] as $campo) {
    $nos = $doc->getElementsByTagName($campo);
    if ($nos->length > 0) {
        printf("%-12s %s\n", $campo . ':', trim($nos->item(0)->textContent));
    }
}

titulo('Eventos vinculados');
$eventos = $nfse->consultarEventos($chave);
echo json_encode($eventos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
