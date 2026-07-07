<?php

/**
 * PASSO 1 — Verifica certificado, configuração e convênio do município.
 *
 *   php verificar_ambiente.php
 *
 * Equivalente standalone do comando `php artisan nfse:status`.
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Rumbleh\Nfse\Exceptions\NfseException;
use Rumbleh\Nfse\Http\RespostaParser;

$nfse = nfse();

titulo('Ambiente');
echo 'Ambiente: ' . $nfse->ambiente()->label() . ' (tpAmb=' . $nfse->ambiente()->value . ")\n";

titulo('Certificado');
try {
    $cert = $nfse->certificado();
    echo 'Titular: ' . $cert->commonName() . "\n";
    echo 'Documento: ' . ($cert->cnpj() ?? $cert->cpf() ?? '?') . "\n";
    echo 'Validade: ' . $cert->validFrom()->format('d/m/Y') . ' — ' . $cert->validTo()->format('d/m/Y') . "\n";
    $cert->assertUsable();
    echo "Certificado OK.\n";
} catch (NfseException $e) {
    falha($e->getMessage());
}

titulo('Prestador');
try {
    $prestador = $nfse->prestador();
    echo 'Inscrição: ' . ($prestador->cnpj ?? $prestador->cpf) . "\n";
    echo 'Município (cLocEmi): ' . $prestador->codigoMunicipio . "\n";
} catch (NfseException $e) {
    falha('Configuração do prestador: ' . $e->getMessage());
}

titulo('Convênio do município (consulta real via mTLS)');
try {
    $convenio = $nfse->parametros()->consultarConvenio($prestador->codigoMunicipio);
    $parametros = RespostaParser::campo($convenio, 'parametrosConvenio');

    if (!is_array($parametros)) {
        echo "Sem parâmetros de convênio — o município está conveniado ao Sistema Nacional?\n";
        echo 'Resposta: ' . json_encode($convenio, JSON_UNESCAPED_UNICODE) . "\n";
        exit(1);
    }

    foreach (['aderenteAmbienteNacional', 'aderenteEmissorNacional', 'situacaoEmissaoPadraoContribuintesRFB'] as $campo) {
        echo $campo . ': ' . var_export(RespostaParser::campo($parametros, $campo), true) . "\n";
    }

    if ((int) RespostaParser::campo($parametros, 'aderenteEmissorNacional') === 1) {
        echo "\n✔ Município apto — contribuintes podem emitir pela API do SEFIN Nacional.\n";
        echo "Próximo passo: php emitir_frete.php\n";
    } else {
        echo "\n✘ O convênio NÃO permite emissores públicos nacionais (rejeição E0039). Contate a prefeitura.\n";
    }
} catch (NfseException $e) {
    falha($e->getMessage() . "\nSe o erro for 403/496, o mTLS recusou o certificado.");
}
