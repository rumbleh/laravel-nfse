<?php

/**
 * PASSO 2 — Emite uma NFS-e de FRETE MUNICIPAL (cTribNac 160201).
 *
 *   php emitir_frete.php                          # nota simples, sem tomador
 *   php emitir_frete.php --com-tomador            # com tomador PJ + endereço
 *   php emitir_frete.php --numero=123 --valor=350.00
 *
 * Em homologação (NFSE_AMBIENTE=homologacao) a nota NÃO tem validade jurídica.
 * O XML da DPS e da NFS-e são salvos em examples/xml/.
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Rumbleh\Nfse\Dps\Endereco;
use Rumbleh\Nfse\Dps\Tomador;
use Rumbleh\Nfse\Exceptions\ApiException;
use Rumbleh\Nfse\Exceptions\NfseException;
use Rumbleh\Nfse\Support\Ambiente;

$opcoes = getopt('', ['numero:', 'valor:', 'municipio-execucao:', 'com-tomador', 'producao-confirmada']);

$nfse = nfse();

if ($nfse->ambiente() === Ambiente::Producao && !isset($opcoes['producao-confirmada'])) {
    falha(
        "NFSE_AMBIENTE=producao emitiria uma NOTA FISCAL REAL.\n"
        . 'Use NFSE_AMBIENTE=homologacao para testar, ou --producao-confirmada se for intencional.'
    );
}

$prestador = $nfse->prestador();

// Número da DPS: sequencial SEU. Para o exemplo, derivamos do relógio para
// não colidir entre execuções — em produção, persista um contador no banco!
$numero = $opcoes['numero'] ?? (string) (time() - mktime(0, 0, 0, 1, 1, 2026));
$valor = (float) ($opcoes['valor'] ?? 100.00);
$municipioExecucao = $opcoes['municipio-execucao'] ?? $prestador->codigoMunicipio;

titulo('Montando a DPS');
$builder = $nfse->dps()
    ->numero($numero)
    ->servicoFreteMunicipal(
        descricao: 'Transporte municipal de carga fracionada — frete de teste emitido pelo pacote '
            . 'rumbleh/laravel-nfse (coleta e entrega no mesmo município)',
        municipioExecucao: $municipioExecucao,
        codigoNbs: '105011900', // NBS: transporte rodoviário de cargas, residual
    )
    ->valor($valor);
// Alíquota: NÃO enviamos pAliq — município conveniado aplica a parametrizada
// (consulte com: php parametros_municipais.php). Se o município de execução
// NÃO for conveniado, troque a linha acima por ->valor($valor, aliquota: 3.0).

if (isset($opcoes['com-tomador'])) {
    $builder->tomador(Tomador::pessoaJuridica(
        cnpj: '00.000.000/0001-91',                  // troque por um CNPJ real do seu cliente
        razaoSocial: 'Cliente Exemplo Ltda',
        endereco: new Endereco(
            codigoMunicipio: $municipioExecucao,
            cep: '01310-100',                        // CEP deve pertencer ao município (E0240)
            logradouro: 'Avenida Paulista',
            numero: '1000',
            bairro: 'Bela Vista',
        ),
    ));
}

$dps = $builder->build();
echo 'Ambiente: ' . $nfse->ambiente()->label() . "\n";
echo "Serviço: frete municipal (160201) executado em {$municipioExecucao}\n";
echo "Série/número: {$dps->serieNormalizada()}/{$dps->numeroNormalizado()}\n";
echo "Id da DPS: {$dps->id()}\n";
echo "Valor: R$ " . number_format($valor, 2, ',', '.') . "\n";

titulo('Assinando, validando (XSD oficial) e transmitindo');
try {
    $resultado = $nfse->emitir($dps);
} catch (ApiException $e) {
    echo "REJEITADA pelo SEFIN Nacional (HTTP {$e->httpStatus}):\n";
    foreach ($e->erros as $erro) {
        printf("  [%s] %s %s\n", $erro['codigo'] ?? '?', $erro['descricao'] ?? $erro['mensagem'] ?? '', $erro['complemento'] ?? '');
    }
    echo "\nConsulte docs/10-erros-comuns.md para causa e correção.\n";
    exit(1);
} catch (NfseException $e) {
    falha($e->getMessage());
}

titulo('NFS-e GERADA COM SUCESSO');
echo 'Chave de acesso:  ' . $resultado->chaveAcesso . "\n";
echo 'Número da NFS-e:  ' . ($resultado->numeroNfse() ?? '?') . "\n";
echo 'Processada em:    ' . ($resultado->dataHoraProcessamento ?? '?') . "\n";
echo 'Consulta pública: ' . $resultado->urlConsultaPublica() . "\n";
foreach ($resultado->alertas as $alerta) {
    echo 'Alerta: ' . json_encode($alerta, JSON_UNESCAPED_UNICODE) . "\n";
}
echo "\nXMLs salvos em " . (config_nfse()['storage_path'] ?? './xml') . "\n";
echo "Próximos passos:\n";
echo "  php consultar.php {$resultado->chaveAcesso}\n";
echo "  php danfse.php {$resultado->chaveAcesso}\n";
echo "  php cancelar.php {$resultado->chaveAcesso} \"Nota de teste em homologacao\"\n";
