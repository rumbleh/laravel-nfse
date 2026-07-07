# 10 · Erros comuns (códigos de rejeição)

O SEFIN valida a DPS contra ~440 regras de negócio (ANEXO I v1.01). As
rejeições chegam como `ApiException` com `$e->erros` =
`[['codigo' => 'E0617', 'descricao' => ..., 'complemento' => ...], ...]`.
Abaixo, os códigos que você realmente vai encontrar, com causa e correção.

## Identificação e numeração

| Código | Problema | Correção |
|---|---|---|
| **E0004** | Id do `infDPS` difere da concatenação dos campos | não monte o Id manualmente — o pacote gera; se sobrescreveu série/número após o build, reconstrua |
| **E0006** | `tpAmb` diverge do endpoint | não misture: o pacote define ambos pela config `ambiente`; confira se não há URL fixada em override |
| **E0010** | série fora da faixa do emissor | API = série 1–49999 (50000+ são dos emissores Web/Móvel nacionais) |
| **E0014** | série+número+município+CNPJ já usados | seu contador repetiu número — verifique com `Nfse::numeroJaEmitido()` e avance a sequência |
| **E0015** | competência posterior à emissão | `->competencia()` ≤ data de emissão |
| **E0016** | competência anterior à ativação do convênio do município emissor | use competência dentro da vigência do convênio |

## Prestador / cadastro

| Código | Problema | Correção |
|---|---|---|
| **E0082** | CNPJ do prestador não encontrado no cadastro da RFB na competência | CNPJ irregular/baixado — regularize na RFB |
| **E0084** | município emissor ≠ município do endereço no cadastro CNPJ (e sem registro no CNC) | `NFSE_PRESTADOR_MUNICIPIO` deve ser o do cartão CNPJ; ou peça inscrição no CNC à prefeitura |
| **E0116** | há registro no CNC e a IM não foi informada | configure `NFSE_PRESTADOR_IM` |
| **E0119** | IM não autorizada a emitir | peça liberação ao fisco municipal |
| **E0120** | NÃO há registro no CNC e a IM foi informada | remova `NFSE_PRESTADOR_IM` |
| **E0124** | IM inativa no CNC | regularize na prefeitura |
| **E0160** | `opSimpNac` diverge do cadastro do Simples Nacional | ajuste `NFSE_OPSIMPNAC` à sua situação real na competência |
| **E9996** | emissão por tomador/intermediário | apenas prestador emite na versão atual do sistema |

## Convênio do município

| Código | Problema | Correção |
|---|---|---|
| **E0037/E0038** | município emissor não conveniado / convênio inativo | o município precisa aderir ao Sistema Nacional (MEI é exceção) |
| **E0039** | convênio não permite emissores públicos nacionais | prefeitura precisa habilitar; confira `aderenteEmissorNacional` no convênio |

## Serviço e alíquota

| Código | Problema | Correção |
|---|---|---|
| **E0310** | `cTribNac` inexistente na lista nacional | use código do ANEXO B (frete municipal = 160201) |
| **E0312** | código não administrado pelo município de incidência na competência | o município (do `localPrestacao`!) não habilitou o 160201 — solicite parametrização |
| **E0314/E0315** | `cTribMun` inexistente / "000" | só informe `cTribMun` se o município exigir, com o código dele |
| **E0595** | alíquota > 5% | teto constitucional — reduza |
| **E0600** | MEI informou alíquota | MEI nunca envia `pAliq` |
| **E0602** | alíquota com imunidade/exportação/não incidência | remova `pAliq` quando `tribISSQN` ≠ 1 |
| **E0617** | alíquota informada com município de incidência **conveniado** | NÃO envie `pAliq` — o sistema aplica a parametrizada |
| **E0619** | alíquota ausente com município de incidência **não conveniado** | envie `pAliq` (`->valor($v, aliquota: $p)`) |
| **E0621/E0625/E0628/E0631/E0635/E0640** | matriz pAliq × Simples Nacional × convênio × retenção | ver tabela em [04-emissao.md](04-emissao.md#alíquota-paliq--a-regra-que-mais-derruba-emissões) |

## Tomador e retenção

| Código | Problema | Correção |
|---|---|---|
| **E0188/E0206** | DV do CNPJ/CPF do tomador inválido | confira o documento |
| **E0190/E0207** | CNPJ/CPF do tomador inexistente na RFB | confira o documento na competência |
| **E0202** | tomador = prestador | não é permitido |
| **E0204** | retenção pelo tomador sem tomador identificado | identifique com CNPJ/CPF |
| **E0235** | tomador PJ sem endereço nacional | obrigatório para tomador CNPJ (o pacote já valida localmente) |
| **E0237** | retenção sem endereço do tomador | idem |
| **E0240** | CEP não pertence ao município informado | confira CEP × `codigoMunicipio` do endereço |
| **E0031/E0672** | retenção com tomador de município ≠ incidência | retenção só é aceita com tomador no município de incidência |
| **E0580** | retenção em operação não tributável | `tpRetISSQN=1` quando `tribISSQN` ≠ 1 |
| **E0583** | retenção com prestador MEI | MEI não sofre retenção |

## Assinatura e certificado

| Código | Problema | Correção |
|---|---|---|
| **E0714** | "Arquivo enviado com erro na assinatura" | causa nº 1: XML alterado após assinar (re-serialização, copy/paste, mudança de encoding, sanitização tardia). O pacote envia os bytes exatos da assinatura — não intercepte/regrave o XML. Caracteres de controle na descrição também causam (o pacote sanitiza antes de assinar) |
| **E0715** | certificado da assinatura inválido (validade/cadeia/LCR) | renove/regularize o certificado |
| **E0716** | certificado fora do padrão (KeyUsage, OID de CNPJ/CPF, raiz não ICP-Brasil) | use e-CNPJ/e-CPF ICP-Brasil de AC comercial |
| **E0717** | DPS sem assinatura | não desative a assinatura (impossível pelo fluxo normal do pacote) |
| **E0718** | assinado com certificado de outro CNPJ | o certificado deve ser do emitente da DPS |
| **E1200/E1203/E1205-E1209** | certificado da **transmissão** (mTLS) inválido/expirado/revogado | mesmos requisitos acima, no certificado da conexão |

## Schema e ambiente

| Código | Problema | Correção |
|---|---|---|
| **RNG6110 / E1235** | "Falha Schema Xml" (+ detalhe no complemento) | o pacote valida localmente contra o mesmo XSD antes de enviar (`validar_schema`) — se apareceu, leia o complemento: geralmente elemento fora de ordem em grupo custom (ex.: `ibscbs`) |
| **E1229** | XML com encoding ≠ UTF-8 | o pacote sempre gera UTF-8; não converta o XML após assinar |
| **E999** | "Erro não catalogado" | genérico. Causas conhecidas: instabilidade da Produção Restrita (retry/aguarde), prestador não habilitado no município, caracteres especiais em campos texto, `fone`/`email` do tomador problemáticos (omita-os), `totTrib` zerado em homologação. Se persistir >48h com XSD ok: suporte `atendimento.nfs-e@rfb.gov.br` |

## Eventos (cancelamento)

| Código | Problema | Correção |
|---|---|---|
| **E0822** | prazo de cancelamento expirado (parametrização municipal) | análise fiscal (e101103) ou procedimento junto à prefeitura |
| **E0823** | valor acima do permitido para cancelamento | idem |
| **E0824** | nota sem tomador não pode ser cancelada (parametrização) | identifique tomadores nas próximas emissões |
| **E0840/E0845** | nota já cancelada/substituída | não há o que fazer — evento já existe |
| **E0812** | CNPJ do autor ≠ certificado | cancele com o certificado do emitente |
| **E1831** | NFS-e inexistente no ADN | confira a chave |

## HTTP (antes das regras de negócio)

| Status | Significado |
|---|---|
| **403** (SEFIN/IIS) sem corpo JSON | certificado de cliente ausente/recusado no mTLS |
| **496** (ADN/nginx) | "SSL Certificate Required" — idem |
| **401** | certificado aceito, mas sem permissão para o recurso (ex.: consulta de nota de terceiros) |
| **500/502/503/504** | instabilidade — o pacote faz retry com backoff automaticamente |

Referência completa: planilha `RN DPS_NFS-e` do
[ANEXO I v1.01](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual/anexo_i-sefin_adn-dps_nfse-snnfse-v1-01-20260209.xlsx)
(441 códigos).
