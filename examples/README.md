# Exemplos executáveis

Roteiro completo de homologação usando apenas PHP + seu certificado A1 —
sem precisar de uma aplicação Laravel.

## Preparação

```bash
# na raiz do pacote:
composer install

cd examples
cp .env.exemplo .env
# edite o .env: caminho/senha do certificado, CNPJ e município do prestador
```

## Roteiro (na ordem)

| # | Comando | O que faz |
|---|---|---|
| 1 | `php verificar_ambiente.php` | valida certificado + consulta convênio do seu município (testa o mTLS) |
| 2 | `php parametros_municipais.php` | alíquota do frete (160201) e retenções parametrizadas no seu município |
| 3 | `php emitir_frete.php` | **emite uma NFS-e de frete municipal** em homologação |
| 4 | `php consultar.php {chave}` | consulta a nota emitida + eventos |
| 5 | `php danfse.php {chave}` | baixa o PDF (com tarja "SEM VALIDADE JURÍDICA") |
| 6 | `php cancelar.php {chave} "Nota de teste em homologacao"` | cancela a nota de teste |

Variações úteis:

```bash
php emitir_frete.php --com-tomador               # tomador PJ com endereço
php emitir_frete.php --valor=350.00 --numero=42  # controle manual
php emitir_frete.php --municipio-execucao=3518800  # frete executado em outro município
php consultar.php --numero=42                    # recupera chave pela SUA numeração
```

Os XMLs (DPS enviada, NFS-e retornada, eventos) ficam em `examples/xml/`.

## Depois de homologar

Troque `NFSE_AMBIENTE=homologacao` por `producao` no `.env` — URLs e `tpAmb`
mudam juntos. Checklist completo: [docs/03-homologacao-e-producao.md](../docs/03-homologacao-e-producao.md).

## Se algo falhar

- **403/496 logo de cara** → o mTLS recusou o certificado (validade? é A1
  ICP-Brasil? senha correta?);
- **Rejeição E****** → consulte [docs/10-erros-comuns.md](../docs/10-erros-comuns.md)
  (tabela código → causa → correção);
- **E999 em homologação** → a Produção Restrita tem instabilidades
  documentadas; retry mais tarde e veja docs/03.
