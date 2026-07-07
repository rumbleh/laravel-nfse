<?php

/**
 * Consulta os Parâmetros Municipais no ADN: convênio, alíquota do frete
 * municipal (160201), retenções.
 *
 *   php parametros_municipais.php                 # município do prestador
 *   php parametros_municipais.php 3518800         # outro município (ex.: Guarulhos)
 *   php parametros_municipais.php 3550308 010701  # outro código de serviço
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Rumbleh\Nfse\Exceptions\NfseException;

$nfse = nfse();
$municipio = $argv[1] ?? $nfse->prestador()->codigoMunicipio;
$servico = $argv[2] ?? '160201'; // frete municipal

try {
    titulo("Convênio do município {$municipio}");
    echo json_encode($nfse->parametros()->consultarConvenio($municipio), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

    titulo("Alíquota do serviço {$servico} (competência: hoje)");
    echo json_encode($nfse->parametros()->consultarAliquota($municipio, $servico), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

    titulo('Histórico de alíquotas');
    echo json_encode($nfse->parametros()->consultarHistoricoAliquotas($municipio, $servico), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

    titulo('Retenções parametrizadas');
    echo json_encode($nfse->parametros()->consultarRetencoes($municipio), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
} catch (NfseException $e) {
    falha($e->getMessage());
}

echo "\nInterpretação: aderenteEmissorNacional=1 → pode emitir pela API;\n";
echo "alíquota parametrizada presente → NÃO envie pAliq na DPS (E0617).\n";
