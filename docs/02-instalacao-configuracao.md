# 02 · Instalação e configuração

## Instalação

```bash
composer require rumbleh/laravel-nfse
php artisan vendor:publish --tag=nfse-config   # publica config/nfse.php
```

O service provider e a facade `Nfse` são registrados automaticamente
(package discovery).

## Certificado digital

Você precisa de um certificado **ICP-Brasil tipo A1** (arquivo `.pfx` ou
`.p12` + senha) emitido para o CNPJ do prestador (e-CNPJ). Ele é usado para:

1. **mTLS** — o Sistema Nacional identifica o contribuinte pelo certificado
   da conexão TLS (não há usuário/senha de API);
2. **Assinatura XMLDSig** da DPS e dos eventos — deve ser o certificado do
   **emitente** da DPS (assinar com certificado de outro CNPJ gera E0718).

Requisitos técnicos validados pelo SEFIN (regras E1200/E0716): versão 3,
KeyUsage com *Autenticação de Cliente*, *Assinatura Digital* e *Não Recusa*,
extensão com CNPJ (OID 2.16.76.1.3.3) ou CPF (2.16.76.1.3.1), cadeia
ICP-Brasil. Os e-CNPJ A1 comerciais (Serasa, Certisign, Soluti...) atendem.

Guarde o `.pfx` fora do versionamento (ex.: `storage/` está no `.gitignore`)
e a senha apenas no `.env`.

### Problema comum: PFX "legacy" no OpenSSL 3

Se ao carregar o certificado aparecer
`error:0308010C:digital envelope routines::unsupported`, seu PFX foi
exportado com cifra antiga (RC2/3DES). O pacote tenta contornar
automaticamente via binário `openssl -legacy`; se não resolver, re-exporte o
PFX com cifras modernas:

```bash
openssl pkcs12 -legacy -in antigo.pfx -nodes -out tmp.pem
openssl pkcs12 -export -in tmp.pem -out novo.pfx     # AES-256 por padrão
rm tmp.pem
```

### Distros que bloqueiam assinatura SHA-1 (RHEL 9 / Fedora)

O manual oficial especifica assinatura **rsa-sha1**. Em RHEL 9/Fedora, a
crypto-policy da distro pode bloquear `openssl_sign` com SHA-1
(`error:03000098 ... invalid digest`). Soluções:

- `NFSE_SIGN_ALGO=sha256` (aceito pelo XSD v1.01; usado por outras
  integrações em produção, mas **não documentado oficialmente** pelo SEFIN); ou
- liberar SHA-1 na política: `update-crypto-policies --set DEFAULT:SHA1`.

Em Debian/Ubuntu/Alpine/macOS o SHA-1 funciona sem ajustes.

## Configuração (`config/nfse.php`)

| Chave | Env | Descrição |
|---|---|---|
| `ambiente` | `NFSE_AMBIENTE` | `homologacao` (Produção Restrita, tpAmb=2) ou `producao` (tpAmb=1) |
| `certificado.caminho` | `NFSE_CERT_PATH` | caminho do `.pfx`/`.p12` |
| `certificado.senha` | `NFSE_CERT_PASSWORD` | senha do PFX |
| `prestador.cnpj` | `NFSE_PRESTADOR_CNPJ` | CNPJ do emitente (14 dígitos; ou use `cpf`) |
| `prestador.cpf` | `NFSE_PRESTADOR_CPF` | CPF, para prestador pessoa física |
| `prestador.inscricao_municipal` | `NFSE_PRESTADOR_IM` | **somente** se o município mantém seu registro no CNC (E0116/E0120) |
| `prestador.codigo_municipio` | `NFSE_PRESTADOR_MUNICIPIO` | código IBGE (7 dígitos) do estabelecimento **conforme cadastro na RFB** (E0084) |
| `prestador.op_simples_nacional` | `NFSE_OPSIMPNAC` | 1=não optante, 2=MEI, 3=ME/EPP optante — precisa bater com o cadastro do Simples (E0160) |
| `prestador.regime_apuracao_sn` | `NFSE_REGAPTRIBSN` | 1/2/3, apenas quando opSimpNac=3 |
| `prestador.regime_especial` | `NFSE_REGESPTRIB` | 0=nenhum (default) ... 9=outros |
| `serie` | `NFSE_SERIE` | série da DPS — **1 a 49999** para emissão via API (E0010) |
| `ver_aplic` | `NFSE_VER_APLIC` | identificação do seu sistema no XML (1–20 chars) |
| `assinatura.algoritmo` | `NFSE_SIGN_ALGO` | `sha1` (default, oficial) ou `sha256` |
| `validar_schema` | `NFSE_VALIDAR_SCHEMA` | valida XML contra XSD oficial antes de enviar (default true) |
| `urls.*` | `NFSE_URL_*` | override das URLs dos webservices (raramente necessário) |
| `http.*` | `NFSE_HTTP_*` | timeout, retries e backoff |
| `storage_path` | `NFSE_STORAGE_PATH` | diretório para salvar os XMLs enviados/retornados |

### Onde encontro o código IBGE do município?

Tabela oficial do IBGE (7 dígitos), também distribuída como ANEXO A da
documentação técnica da NFS-e. Exemplos: São Paulo `3550308`,
Rio de Janeiro `3304557`, Belo Horizonte `3106200`.
O código informado deve ser o do município do **endereço do seu CNPJ na
Receita Federal** — divergência gera rejeição E0084.

## Verificação da configuração

```bash
php artisan nfse:status
```

O comando confere, nesta ordem: abertura do PFX e validade do certificado,
correspondência certificado × prestador, e o **convênio do seu município**
(consulta real ao ADN via mTLS — também serve como teste de conectividade).
Saída esperada para poder emitir:

```
aderenteEmissorNacional: 1
Município apto: contribuintes podem emitir pelos emissores públicos nacionais (API SEFIN).
```

Se `aderenteEmissorNacional` ≠ 1, o convênio do município não permite emissão
pela API nacional (rejeição E0039) — procure a prefeitura. MEI é exceção às
regras de convênio (E0037/E0038/E0039 não se aplicam).

## Uso sem Laravel (standalone)

O núcleo não depende do framework — apenas `illuminate/support` para a
integração. Veja `examples/bootstrap.php`: monta um `NfseManager` passando o
array de configuração diretamente.
