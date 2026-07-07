# 06 · Consultas

Todas as consultas usam mTLS com seu certificado. Por sigilo fiscal, o SEFIN
só retorna dados de notas em que o certificado da conexão é um **ator**
(prestador, tomador ou intermediário) — exceto o `HEAD /dps`, que responde
para qualquer certificado válido.

## NFS-e pela chave de acesso

```php
$xml = Nfse::consultarNfse('33045572238744743000149000000000001026029316934590');
```

Retorna o XML completo (inclui a sua DPS assinada encapsulada). O pacote
normaliza o encoding para UTF-8 automaticamente (respostas antigas do SEFIN
vinham em ISO-8859-1; corrigido pelo governo em 13/03/2026).

CLI: `php artisan nfse:consultar {chave} --salvar-xml=nota.xml`

## Chave de acesso a partir da sua numeração

Perdeu a chave? Ela é recuperável a partir do número da DPS (o Id é
determinístico: prestador + série + número):

```php
$chave = Nfse::consultarChavePorNumero(42);            // série default da config
$chave = Nfse::consultarChavePorNumero(42, serie: 3);  // outra série
// → string da chave, ou null se essa DPS nunca gerou NFS-e
```

CLI: `php artisan nfse:consultar --numero=42`

## Verificar duplicidade antes de emitir

```php
if (Nfse::numeroJaEmitido($numero)) {
    // já existe NFS-e para essa DPS — não reenvie; recupere a chave
}
```

Usa `HEAD /dps/{id}` — barato, sem corpo, sem restrição de sigilo. Útil para
reconciliar após timeout do POST de emissão (o POST é síncrono, mas se a
conexão cair após o processamento, a nota pode ter sido gerada).

## Eventos de uma NFS-e

```php
$eventos = Nfse::consultarEventos($chave);                    // todos
$eventos = Nfse::consultarEventos($chave, '101101');          // só cancelamentos
$eventos = Nfse::consultarEventos($chave, '101101', 1);       // evento específico
```

Retorno bruto (`LoteDistribuicaoNSUResponse`, campos em PascalCase):

```php
[
  'StatusProcessamento' => 'DOCUMENTOS_LOCALIZADOS',
  'LoteDFe' => [
    ['NSU' => 123, 'ChaveAcesso' => '...', 'TipoDocumento' => 'EVENTO',
     'TipoEvento' => 'CANCELAMENTO', 'ArquivoXml' => '...'],
  ],
]
```

Use `Rumbleh\Nfse\Http\RespostaParser::campo($eventos, 'LoteDFe')` para
lookup tolerante a caixa e `GzipBase64::decode()` se o `ArquivoXml` vier
comprimido.

## Distribuição de DF-e (caixa de entrada no ADN)

Documentos em que você é ator — por exemplo, NFS-e recebidas como **tomador**
de fretes de terceiros — são distribuídos pelo ADN por NSU sequencial:

```php
$lote = Nfse::adn()->distribuirDfe(0);        // do NSU 0 em diante (lote)
$um   = Nfse::adn()->distribuirDfe(15, lote: false);
$evts = Nfse::adn()->eventosDaChave($chave);  // DF-e de uma chave específica
```

Guarde o maior NSU processado e consulte a partir dele periodicamente
(padrão idêntico ao DFe da NF-e).

## Consulta pública (sem certificado)

Qualquer pessoa com a chave pode conferir a nota no portal:

```
https://www.nfse.gov.br/ConsultaPublica/?tpc=1&chave={chave-50-dígitos}
```

É a URL do QR Code do DANFSE — disponível em
`$resultado->urlConsultaPublica()`.
