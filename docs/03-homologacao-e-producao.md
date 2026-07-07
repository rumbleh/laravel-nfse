# 03 · Homologação (Produção Restrita) e Produção

## Os dois ambientes

| | Homologação | Produção |
|---|---|---|
| Nome oficial | **Produção Restrita** | Produção |
| `NFSE_AMBIENTE` | `homologacao` | `producao` |
| `tpAmb` na DPS | 2 | 1 |
| SEFIN | `sefin.producaorestrita.nfse.gov.br/SefinNacional` | `sefin.nfse.gov.br/SefinNacional` |
| ADN | `adn.producaorestrita.nfse.gov.br` | `adn.nfse.gov.br` |
| Emissor Web | `www.producaorestrita.nfse.gov.br/EmissorNacional` | `www.nfse.gov.br/EmissorNacional` |
| Valor jurídico | **NENHUM** (DANFSE sai com "NFS-e SEM VALIDADE JURÍDICA") | Documento fiscal real |

O pacote troca **URLs e `tpAmb` juntos** a partir de `NFSE_AMBIENTE` — enviar
`tpAmb=1` para o endpoint de homologação (ou vice-versa) é rejeitado com
**E0006**.

## O que você precisa para testar em homologação

1. **Certificado ICP-Brasil A1 real** (o seu e-CNPJ). Não existem
   certificados "de teste" públicos — a Produção Restrita autentica com
   certificados reais, como a produção.
2. **CNPJ regular na RFB**, com endereço cujo município seja o
   `NFSE_PRESTADOR_MUNICIPIO` (regra E0084) e situação no Simples Nacional
   coerente com `NFSE_OPSIMPNAC` (E0160).
3. **Município conveniado e aderente ao emissor nacional** também no ambiente
   de Produção Restrita (os convênios dos dois ambientes podem divergir —
   municípios aderem à PR separadamente). Confira com:
   ```bash
   NFSE_AMBIENTE=homologacao php artisan nfse:status
   ```
4. Alguns municípios exigem **habilitação prévia do contribuinte** (registro
   no CNC / "liberação do CNPJ") — se as emissões falharem com E0084, E0116,
   E0119 ou E999 persistente, contate o fisco municipal.

Não há credenciamento formal para usar a **API** da Produção Restrita: a
autenticação é apenas o mTLS. (O "primeiro acesso" com recibo de IRPF é
requisito do Emissor **Web** para criar senha, não da API — e na PR aceita
dados fictícios: recibo `99.99.99.99.99`, código `999999`.)

## Roteiro de homologação sugerido

```bash
# 1. conectividade + convênio
php artisan nfse:status

# 2. consulta a alíquota parametrizada para frete municipal no seu município
php artisan tinker
>>> Nfse::parametros()->consultarAliquota(config('nfse.prestador.codigo_municipio'), '160201')

# 3. emite nota de teste (equivale ao exemplo examples/emitir_frete.php)
php artisan nfse:emitir-teste --valor=100.00 --salvar-xml=storage/nfse-teste.xml

# 4. consulta a nota pela chave impressa no passo anterior
php artisan nfse:consultar {chave} --salvar-xml=storage/consulta.xml

# 5. baixa o DANFSE (deve exibir "NFS-e SEM VALIDADE JURÍDICA")
php artisan nfse:danfse {chave}

# 6. cancela a nota de teste
php artisan nfse:cancelar {chave} "Nota de teste emitida em homologacao"
```

Repita o ciclo cobrindo seus casos reais: com/sem tomador, tomador PJ com
endereço, retenção pelo tomador, substituição.

### Instabilidades conhecidas da Produção Restrita

A PR recebe novas validações **antes** da produção e passa por janelas de
instabilidade (histórico: E999 genéricos em jan/2026 que não ocorriam em
produção com o mesmo XML). O pacote já faz retry com backoff para
500/502/503/504. Se um **E999** persistir por dias com XML validado contra o
XSD:
- compare com uma emissão manual no Emissor Web da PR
  (`https://www.producaorestrita.nfse.gov.br/EmissorNacional`);
- suporte oficial: `atendimento.nfs-e@rfb.gov.br` / chat em `nfse.gov.br/suporte`.

## Checklist de virada para produção

- [ ] Ciclo completo homologado: emitir → consultar → DANFSE → cancelar
- [ ] Numeração da DPS: sequencial **persistido e transacionado** no seu
      banco (duplicidade → E0014; não reutilize números nem após rejeição de
      regra de negócio)
- [ ] Alíquota: confirmada via Parâmetros Municipais para os municípios em
      que você presta serviço (conveniado → NÃO enviar `pAliq`; não
      conveniado → enviar)
- [ ] XMLs sendo arquivados (`NFSE_STORAGE_PATH` ou persistência própria) —
      obrigação de guarda do documento fiscal
- [ ] Tratamento de `ApiException` com log dos códigos de rejeição
- [ ] Certificado com validade monitorada (`Nfse::certificado()->validTo()`)
- [ ] `.env` de produção: `NFSE_AMBIENTE=producao` — e nada mais muda

**Importante:** em produção a NFS-e emitida é documento fiscal real; erro se
corrige com **cancelamento** (prazo parametrizado pelo município — E0822) ou
**substituição**, nunca é possível "editar". A série da DPS pode ser a mesma
usada em homologação — os ambientes são bases separadas; por clareza, muitos
integradores usam séries distintas (ex.: 900 em testes, 1 em produção).
