# Schemas XSD oficiais — Sistema Nacional NFS-e

Pasta `1.01/`: conteúdo de `Schemas/1.01` do pacote oficial
**NFSe-ESQUEMAS_XSD-v1.01-20260209.zip**, baixado de
<https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual/nfse-esquemas_xsd-v1-01-20260209.zip>
(MD5 do zip oficial: `850199c2490d0d724522755155ebcccc`).

## Alteração local (1 linha)

`tiposSimples_v1.01.xsd`, tipo `TSSerieDPS`:

```diff
- <xs:pattern value="^0{0,4}\d{1,5}$"/>
+ <xs:pattern value="0{0,4}\d{1,5}"/>
```

Motivo: na especificação W3C XML Schema, `^` e `$` dentro de `xs:pattern`
são **caracteres literais** (os patterns já são ancorados implicitamente).
Com o pattern original, NENHUM valor de `serie` passa na validação do
libxml2 (usado pelo PHP), pois exigiria um `^` literal no conteúdo.
O validador do SEFIN Nacional (stack .NET) trata `^`/`$` como âncoras
redundantes, por isso o defeito não aparece do lado do governo.

A alteração preserva exatamente a mesma semântica pretendida pelo autor do
schema e não afeta nenhum outro tipo (é o único pattern do pacote oficial
com `^`/`$`).
