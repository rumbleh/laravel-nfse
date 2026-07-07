# 09 · Parâmetros Municipais

A API de Parâmetros Municipais (host **ADN**, prefixo `/parametrizacao`)
expõe o que cada município conveniado configurou no Sistema Nacional. Use-a
para decidir **antes de emitir**: posso emitir pela API? qual a alíquota?
devo enviar `pAliq`? há retenção?

Todas as consultas exigem mTLS (não é API pública) e aceitam o código de
serviço tanto como cTribNac de 6 dígitos quanto completo (`NN.NN.NN.NNN`,
sendo os 3 últimos dígitos o **desdobro municipal**). Com 6 dígitos, a
consulta de alíquota tenta `NN.NN.NN.000` (sem desdobro — ex.: Contagem/MG
parametriza `16.02.01.000`) e, se vazio, `NN.NN.NN.001` automaticamente;
verifique o campo `codigoServicoConsultado` no retorno.

## Convênio — o município permite emissão pela API?

```php
$r = Nfse::parametros()->consultarConvenio('3550308');
```

```php
[
  'mensagem' => '...',
  'parametrosConvenio' => [
    'aderenteAmbienteNacional' => 1,              // usa o ADN
    'aderenteEmissorNacional' => 1,               // ← precisa ser 1 p/ emitir via API (E0039)
    'situacaoEmissaoPadraoContribuintesRFB' => 1, // 1 = emite pelos dados da RFB (sem CNC)
    'aderenteMAN' => 0,
    'permiteAproveitametoDeCreditos' => false,    // (typo "Aproveitameto" é da API oficial)
  ],
]
```

Interpretação prática:

| Campo | = 1 significa |
|---|---|
| `aderenteEmissorNacional` | contribuintes do município podem emitir pelos emissores públicos nacionais, incluindo esta API — sem isso a DPS é rejeitada com E0039 (exceto MEI) |
| `situacaoEmissaoPadraoContribuintesRFB` | você emite com base no cadastro CNPJ da RFB, **sem** precisar de registro no CNC/IM |

## Alíquota por serviço e competência

```php
$r = Nfse::parametros()->consultarAliquota('3550308', '160201');            // hoje
$r = Nfse::parametros()->consultarAliquota('3550308', '160201', $data);     // competência específica
```

```php
[
  'mensagem' => null,
  'aliquotas' => [
    '16.02.01.001' => [
      ['Incidencia' => '...', 'Aliq' => 5.0, 'DtIni' => '2023-01-01T00:00:00', 'DtFim' => null],
    ],
  ],
]
```

`DtFim = null` → vigência aberta. Se o município é conveniado e a alíquota
está parametrizada, **não** envie `pAliq` na DPS — o sistema aplica esta.
Histórico completo: `consultarHistoricoAliquotas('3550308', '160201')`.

Se a consulta retornar vazio/404 para o código no município de incidência,
o município pode **não administrar** o 160201 — emissão seria rejeitada com
E0312; fale com a prefeitura.

## Retenções

```php
$r = Nfse::parametros()->consultarRetencoes('3550308');
```

Retorna a configuração de retenção do art. 6º da LC 116 (`artigoSexto.habilitado`
+ vigências) e retenções municipais específicas por serviço
(`retencoesMunicipais[].servicos[].codigoCompleto`). Para frete (item 16),
retenção só existe se aparecer aqui — não há retenção federal obrigatória.

## Regimes especiais e benefícios

```php
$r = Nfse::parametros()->consultarRegimesEspeciais('3550308', '160201');
$r = Nfse::parametros()->consultarBeneficio('3550308', $numeroBeneficio);
```

Regimes especiais dizem se o município reconhece `regEspTrib` (Sociedade de
Profissionais etc.) para o serviço. Benefícios municipais (`nBM` na DPS)
retornam tipo (isenção/redução de BC/alíquota diferenciada), percentuais e
contribuintes habilitados.

## Dica de fluxo para o frete

```php
$municipioExecucao = '3518800'; // onde o frete municipal será executado

$convenio = Nfse::parametros()->consultarConvenio($municipioExecucao);
$conveniado = (int) data_get($convenio, 'parametrosConvenio.aderenteAmbienteNacional') === 1;

if ($conveniado) {
    $aliq = Nfse::parametros()->consultarAliquota($municipioExecucao, '160201');
    // exibe/precifica com a alíquota parametrizada; NÃO envia pAliq na DPS
} else {
    // município fora do sistema: pAliq obrigatória na DPS (E0619)
    // obtenha a alíquota na legislação municipal (2%–5%)
}
```
