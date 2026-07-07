# 07 · Cancelamento e substituição

## Cancelamento direto (evento e101101)

```php
use Rumbleh\Nfse\Events\PedidoCancelamento;

$resultado = Nfse::cancelar(
    chaveAcesso: $chave,
    justificativa: 'Nota emitida com valor incorreto',   // 15 a 255 caracteres
    codigoMotivo: PedidoCancelamento::MOTIVO_ERRO_NA_EMISSAO,
);

$resultado->eventoXml;   // XML do evento registrado (guarde junto com a NFS-e)
```

CLI: `php artisan nfse:cancelar {chave} "justificativa com 15+ chars" --motivo=1`

Códigos de motivo:

| Código | Constante | Uso |
|---|---|---|
| 1 | `MOTIVO_ERRO_NA_EMISSAO` | dados errados na nota |
| 2 | `MOTIVO_SERVICO_NAO_PRESTADO` | o frete não aconteceu |
| 9 | `MOTIVO_OUTROS` | demais casos (detalhe na justificativa) |

O pacote monta o `pedRegEvento` (Id = `PRE` + chave + `101101`), assina o
`infPedReg` com seu certificado (deve ser o mesmo CNPJ emitente — E0812),
valida contra o XSD e envia para `POST /nfse/{chave}/eventos`.

## Regras que você vai encontrar

- **Irreversível**: "Não é permitido reverter a substituição ou o
  cancelamento de uma NFS-e após seu processamento" (Res. CGNFS-E 3/2023,
  art. 7º). O comando CLI pede confirmação em produção.
- **Prazo municipal** (E0822): não há prazo único nacional — cada município
  parametriza. Expirou? Reste a solicitação de análise fiscal (e101103, não
  automatizada por este pacote) ou procedimento administrativo municipal.
- **Valor máximo** (E0823) e **nota sem tomador** (E0824): também
  parametrizáveis pelo município.
- **Nota já cancelada** não aceita nenhum evento novo (E0840/E0845).
- Nota com **manifestação de confirmação** do tomador não pode ser cancelada
  diretamente (matriz de eventos) — use substituição ou análise fiscal.
- Cancelamento com **tributos já recolhidos** vinculados pode ser vedado
  (E0827).

## Substituição (correção sem "buraco" fiscal)

Errou valor/descrição/tomador? Em vez de cancelar e emitir outra, emita a
**substituta** referenciando a original — um único ato, com vínculo formal
entre as notas (a original é cancelada pelo evento e105102 gerado
automaticamente):

```php
$novaNota = Nfse::emitir(
    Nfse::dps()
        ->numero($novoNumero)                       // numeração NOVA
        ->substituirNfse($chaveOriginal, '99', 'Correção do valor do frete')
        ->servicoFreteMunicipal('Frete municipal...', '3550308')
        ->valor(420.00)                             // dados corrigidos
);
```

Restrições municipais valem aqui também (prazo de substituição, substituição
de nota sem tomador — E0056).

## Conferindo o resultado

```php
$eventos = Nfse::consultarEventos($chave, '101101');
// ou o espelho no ADN:
$eventos = Nfse::adn()->eventosDaChave($chave);
```

O DANFSE de nota cancelada sai com a marca d'água "CANCELADA"; o de
substituída, "SUBSTITUÍDA".
