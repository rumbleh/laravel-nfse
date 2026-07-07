# 01 · Conceitos — o Sistema Nacional NFS-e

Antes do padrão nacional, cada município tinha seu próprio layout de nota de
serviço (ABRASF, GINFES, DSF...). O **Sistema Nacional NFS-e** (Convênio
NFS-e / gov.br) unifica: um único layout XML, um emissor público nacional e
um repositório nacional de documentos. Este pacote fala exclusivamente o
padrão nacional.

## Peças do sistema

```
                        ┌───────────────────────────────────────────┐
     DPS assinada       │  SEFIN NACIONAL (emissor público nacional)│
 você ───────────────▶  │  valida a DPS, gera e numera a NFS-e      │
     mTLS + JSON        │  sefin.nfse.gov.br/SefinNacional          │
                        └──────────────┬────────────────────────────┘
                                       │ compartilha
                                       ▼
                        ┌───────────────────────────────────────────┐
                        │  ADN (Ambiente de Dados Nacional)         │
 consultas de           │  repositório nacional de DPS/NFS-e/eventos│
 parâmetros, DF-e  ◀──▶ │  distribuição por NSU, parâmetros         │
 e DANFSE               │  municipais — adn.nfse.gov.br             │
                        └──────────────┬────────────────────────────┘
                                       │ sincroniza
                                       ▼
                        ┌───────────────────────────────────────────┐
                        │  MUNICÍPIOS (fiscos municipais)           │
                        │  convênio, parametrizações (alíquotas,    │
                        │  retenções, benefícios), CNC, PAM         │
                        └───────────────────────────────────────────┘
```

### SEFIN Nacional
O **emissor público nacional**. Expõe a API REST usada por este pacote para
emitir (recebe a DPS, valida contra ~440 regras de negócio do Anexo I, gera a
NFS-e com numeração própria e chave de acesso), consultar e registrar
eventos. Autenticação: **mTLS com certificado ICP-Brasil** — não existe
token/senha de API; a identidade é o certificado da conexão TLS.

### ADN — Ambiente de Dados Nacional
O repositório nacional de documentos fiscais de serviço. Todo documento
emitido (pelo emissor nacional OU por sistemas próprios de municípios
conveniados) é compartilhado com o ADN. Para o contribuinte, o ADN oferece:
- **Parâmetros Municipais** (`/parametrizacao/...`): convênio, alíquotas por
  serviço/competência, regimes especiais, retenções e benefícios de cada
  município — é aqui que você descobre a alíquota do seu frete;
- **Distribuição de DF-e** (`/contribuintes/DFe/{NSU}`): caixa de entrada de
  documentos em que você é ator (notas recebidas como tomador, eventos);
- **DANFSE** (`/danfse/{chave}`): geração do PDF (suspensa em 01/07/2026 —
  ver [08-danfse.md](08-danfse.md)).

### CNC — Cadastro Nacional de Contribuintes NFS-e
Cadastro **complementar** mantido pelos municípios no sistema nacional
(inscrição municipal, autorização para emitir, situação). Impacto prático:
- Se o seu município **registra você no CNC** → a `IM` é obrigatória na DPS
  (rejeição E0116 sem ela) e precisa estar ativa/autorizada (E0119/E0124);
- Se **não há registro no CNC** → NÃO informe `IM` (rejeição E0120) e o
  sistema usa seus dados do cadastro CNPJ da RFB (o convênio do município
  precisa habilitar essa modalidade — parâmetro
  `situacaoEmissaoPadraoContribuintesRFB`).

### Parâmetros Municipais
Cada município conveniado parametriza no PAM (Painel Administrativo
Municipal): quais códigos de serviço administra, alíquotas por
serviço/competência, regras de retenção, regimes especiais, benefícios,
prazos de cancelamento/substituição. As regras "Nível 3" do Anexo I só
executam contra municípios conveniados — por isso o mesmo XML pode ser aceito
para um município e rejeitado para outro.

### DANFSE
**D**ocumento **A**uxiliar da **NFS-e** — a representação impressa (PDF) da
NFS-e, com QR Code para `https://www.nfse.gov.br/ConsultaPublica/?tpc=1&chave={chave}`.
Especificação visual: NT 008 (05/05/2026, "DANFSe v2.0"). O documento fiscal
é o **XML**; o DANFSE é acessório.

## Documentos e identificadores

### DPS — Declaração de Prestação de Serviços
O XML que **você** monta, assina e envia. Campos-chave:

| Campo | Significado |
|---|---|
| `tpAmb` | 1=produção, 2=homologação — deve casar com o endpoint (E0006) |
| `serie` + `nDPS` | numeração SUA, sequencial por série (duplicado → E0014) |
| `dCompet` | data do fato gerador (início da prestação) |
| `cLocEmi` | município do SEU estabelecimento (cadastro RFB/CNC — E0084) |
| `prest` | você (CNPJ + regime tributário; sem razão social/endereço) |
| `toma` | tomador (opcional, salvo retenção/regras específicas) |
| `serv` | `cTribNac` (6 dígitos) + descrição + **local da prestação** |
| `valores` | valor do serviço + tributação ISSQN (+ retenções federais) |

**Id da DPS** (atributo `Id`, 45 posições — regra E0004):

```
DPS + cLocEmi(7) + tipoInscrição(1: 1=CPF, 2=CNPJ) + inscrição(14) + série(5) + número(15)
ex.: DPS 3550308 2 12345678000195 00001 000000000000015
```

Série e número SEM zeros à esquerda nos elementos `serie`/`nDPS`, mas COM
zeros à esquerda dentro do Id.

### NFS-e
Gerada pelo SEFIN a partir da sua DPS (que fica encapsulada, assinada, dentro
dela). A numeração (`nNFSe`) é do sistema nacional, não sua.

**Chave de acesso** (50 dígitos):

```
códMun(7) + ambGerador(1) + tipoInscrição(1) + inscrição(14) + nNFSe(13) + AAMM(4) + códNumérico(9) + DV(1)
```

### Eventos
Fatos posteriores vinculados à chave: **cancelamento** (e101101),
cancelamento por substituição (e105102, automático ao emitir DPS com grupo
`subst`), solicitação de análise fiscal (e101103), manifestações do
tomador/prestador, bloqueios por ofício. Ver
[07-cancelamento.md](07-cancelamento.md).

## Fluxo de emissão deste pacote

```
Nfse::dps()->...->build()      # monta a DPS (validações locais do Anexo I)
      │
      ▼  XMLDSig (rsa-sha1, C14N, enveloped) com seu e-CNPJ A1
assinatura do infDPS
      │
      ▼  validação local contra os XSDs oficiais v1.01
      │
      ▼  gzip + base64 → {"dpsXmlGZipB64": "..."}
POST {sefin}/nfse  (mTLS com o mesmo certificado)
      │
      ├─ 201 → NFS-e gerada: chave de acesso + XML (EmissaoResultado)
      └─ 400 → lista de rejeições [{Codigo: "E0617", ...}] (ApiException)
```

## Versão de layout

Layout vigente (produção desde 05/01/2026): **v1.01**, com grupos IBS/CBS da
Reforma Tributária **facultativos** (NT-004 suspendeu a obrigatoriedade; se
informados, o conteúdo é validado). Os XSDs oficiais estão em
`resources/xsd/1.01` e o pacote valida cada XML contra eles antes de enviar.
