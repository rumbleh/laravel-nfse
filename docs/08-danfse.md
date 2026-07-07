# 08 · DANFSE (o PDF da NFS-e)

O DANFSE é a representação impressa da NFS-e — o documento fiscal é o XML.
Especificação visual vigente: **NT 008 v1.0 (05/05/2026), "DANFSe v2.0"**.

## Situação atual da obtenção do PDF (importante)

A NT 008 **suspendeu a API oficial de geração do DANFSE do ADN em
01/07/2026** — a orientação do governo é que emissores/ERPs gerem o PDF
localmente a partir do XML, conforme a especificação da NT.

O `Nfse::danfse($chave)` deste pacote aplica a estratégia em camadas:

1. **Tenta a API do ADN** (`GET {adn}/danfse/{chave}`) — caso volte a operar
   ou ainda responda para notas antigas;
2. **Fallback via Emissor Nacional web**: autentica por certificado
   (`GET {emissor}/Certificado` captura os cookies de sessão) e baixa
   `GET {emissor}/Notas/Download/DANFSe/{chave}` — funciona para notas do seu
   próprio certificado;
3. Se ambos falharem, lança exceção com orientação de **geração local**.

```php
$pdf = Nfse::danfse($chave);
file_put_contents("danfse-{$chave}.pdf", $pdf);
```

CLI: `php artisan nfse:danfse {chave} danfse.pdf`

## Geração local a partir do XML (NT 008)

Para volume/controle total (e independência dos servidores do governo), gere
o PDF você mesmo a partir do XML retornado na emissão. Bibliotecas PHP que
implementam a NT 008:

| Pacote | Observações |
|---|---|
| `nfephp-org/sped-da` (`NFePHP\DA\NFSe\Danfse`) | renderer v2 da NT 008 no branch master (sem release taggeada até jul/2026 — use `dev-master`) |
| `andrevabo/danfse-nacional` | dedicado, PHP 8.1+, customização de logo/município |

Exemplo com `andrevabo/danfse-nacional`:

```php
// composer require andrevabo/danfse-nacional
use DanfseNacional\DanfseGenerator;

$xml = Nfse::consultarNfse($chave);            // ou o nfseXml guardado da emissão
$pdf = (new DanfseGenerator())->generateFromXml($xml);
```

Requisitos da NT 008 que o renderer deve cumprir (confira o resultado):
página única A4 retrato; chave de acesso com 50 dígitos; QR Code apontando
para `https://www.nfse.gov.br/ConsultaPublica/?tpc=1&chave={chave}`;
tarja vermelha **"NFS-e SEM VALIDADE JURÍDICA"** quando `tpAmb=2`
(homologação); marca d'água "CANCELADA"/"SUBSTITUÍDA" quando aplicável.

## Consulta pública

Quem recebe o DANFSE confere a autenticidade lendo o QR Code ou digitando a
chave em `https://www.nfse.gov.br/ConsultaPublica`.
