# 05 · Frete — o guia específico

Este pacote foi montado com foco em prestadores de **serviço de frete**.
Antes de emitir, entenda o limite legal — ele define se você pode usar NFS-e.

## ISS × ICMS: qual documento fiscal para o seu frete?

| Trajeto do transporte | Imposto | Documento | Base legal |
|---|---|---|---|
| Inicia e termina **no mesmo município** | **ISS** (municipal) | **NFS-e** ← este pacote | LC 116/2003, item 16 |
| Cruza municípios (intermunicipal) | ICMS (estadual) | **CT-e modelo 57** | LC 87/1996, art. 2º, II |
| Cruza estados (interestadual) | ICMS | CT-e modelo 57 | idem |
| Carga própria (entrega de mercadoria sua) | — | não é prestação de serviço a terceiro | — |

> **Regra prática:** se o caminhão sai de um município e entrega em outro,
> NÃO é NFS-e — é ICMS com CT-e, emitido contra a SEFAZ estadual. Emitir
> NFS-e para frete intermunicipal é erro fiscal (bitributação/documento
> inidôneo), mesmo que o sistema aceite o XML.

## Código de serviço para frete municipal

Da lista de serviços nacional (ANEXO B v1.01, oficial):

| cTribNac | Descrição oficial | Quando usar |
|---|---|---|
| **160201** | *Outros serviços de transporte de natureza municipal* | **Frete/carga municipal — o seu caso** |
| 160101–160104 | Transporte coletivo municipal de passageiros (rodoviário/metrô/ferroviário/aquaviário) | passageiros, não carga |
| 110402 | Carga, descarga, arrumação de bens | movimentação sem transporte |
| 260101 / 260102 | Coleta, remessa ou entrega de correspondências/objetos; courier | entregas leves tipo motoboy/courier¹ |
| 100202 | Agenciamento/intermediação de contratos | agenciamento de frete (você não executa o transporte) |

¹ A distinção 16.02 × 26.01 tem consequência prática: **16.02 recolhe ISS no
município da prestação; 26.01 recolhe no município do SEU estabelecimento.**
Frete de carga contratado como transporte → 16.02. Em dúvida, consulte o
fisco municipal ou seu contador.

O pacote expõe esses códigos como constantes:
`Servico::FRETE_MUNICIPAL`, `Servico::CARGA_DESCARGA`, `Servico::COLETA_ENTREGA`.

### Código NBS (opcional)

O campo `cNBS` (NBS 2.0, 9 dígitos) é facultativo. Sugestões para transporte
rodoviário de cargas (posição 1.0501):

| cNBS | Serviço |
|---|---|
| `105011900` | transporte rodoviário de cargas não classificado (residual — bom default) |
| `105011210` | carga solta, não unitizada |
| `105011220` | carga unitizada (paletizada/contêiner) |
| `105011420` | mudanças (mobília doméstica) |

## Onde o ISS incide — e por que `localPrestacao` importa

Para o item 16, o ISS é devido ao município **onde o transporte é executado**
(LC 116, art. 3º, XIX). No sistema nacional isso é materializado pela regra
E1317: para 160201, o município de incidência = `cLocPrestacao` da DPS.

```php
// prestador estabelecido em São Paulo (config: NFSE_PRESTADOR_MUNICIPIO=3550308)

// caso comum: frete executado no próprio município
Nfse::dps()->servicoFreteMunicipal('Frete municipal...', '3550308')

// prestador de SP executando frete DENTRO de Guarulhos (municipal lá):
Nfse::dps()->servicoFreteMunicipal('Frete municipal em Guarulhos...', '3518800')
// → ISS devido a Guarulhos; cLocEmi continua 3550308 (seu estabelecimento)
```

No segundo caso, o município de execução precisa **administrar o código
160201** na competência (senão E0312) e a regra da alíquota passa a olhar o
convênio DELE (ver abaixo).

## Alíquota do ISS no frete

1. **Município de execução conveniado ao Sistema Nacional** (a maioria dos
   grandes): NÃO envie alíquota. O sistema aplica a parametrizada. Descubra-a
   para exibir/precificar:

   ```php
   $r = Nfse::parametros()->consultarAliquota('3550308', '160201');
   // → ['aliquotas' => ['16.02.01.001' => [['Aliq' => 5.0, 'DtIni' => ..., 'DtFim' => null]]]]
   ```

2. **Município não conveniado**: você é obrigado a informar (`->valor(350, aliquota: 3.0)`).
   Teto de 5% (E0595). O piso nacional de 2% tem exceção legal para
   transporte municipal (LC 116, art. 8º-A §1º inclui 16.01; municípios podem
   parametrizar reduções para 16.02 — respeite a alíquota parametrizada).

## Retenção do ISS no frete

Frete (item 16) **não** está na lista federal de retenção obrigatória
(LC 116, art. 6º §2º, II) — retenção só existe se **lei municipal** do
município de incidência a instituir. Regras do sistema:

- retenção pelo tomador exige tomador identificado (CNPJ/CPF — E0204) com
  endereço nacional (E0237);
- o sistema só aceita retenção se o tomador estiver estabelecido **no mesmo
  município da incidência** (E0031/E0672);
- prestador MEI nunca sofre retenção (E0583);
- tomador PF só retém se autorizado pelo município (E0667).

```php
Nfse::dps()
    ->tomador(Tomador::pessoaJuridica('...', 'Embarcador Ltda', $enderecoNoMunicipioDeIncidencia))
    ->servicoFreteMunicipal('Frete municipal contratado com retenção', '3550308')
    ->valor(1000.00)
    ->issRetidoPeloTomador()
```

Consulte as regras de retenção parametrizadas:
`Nfse::parametros()->consultarRetencoes('3550308')`.

## Tomador no frete: precisa?

Para 160201 **sem retenção**, o grupo tomador é opcional no layout. Ainda
assim, identifique o tomador sempre que possível:
- alguns municípios **bloqueiam substituição/cancelamento** de nota sem
  tomador (parametrização municipal — E0056/E0824);
- o embarcador PJ normalmente exige a nota nominal para crédito/despesa.

Lembrando: tomador PJ identificado → endereço completo obrigatório (E0235).

## Exemplo completo (frete municipal com tomador PJ)

```php
use Rumbleh\Nfse\Dps\{Endereco, Servico, Tomador, Valores};
use Rumbleh\Nfse\Facades\Nfse;

$resultado = Nfse::emitir(
    Nfse::dps()
        ->numero($seq->proximo())
        ->competencia(today())
        ->tomador(Tomador::pessoaJuridica(
            cnpj: '98.765.432/0001-10',
            razaoSocial: 'Indústria Embarcadora S/A',
            endereco: new Endereco('3550308', '03178-200', 'Rua do Gasômetro', '500', 'Brás'),
        ))
        ->servicoFreteMunicipal(
            descricao: 'Transporte municipal de carga paletizada — coleta no Brás, entrega na Lapa, '
                . 'CT interno OS-4581, veículo placa ABC1D23',
            municipioExecucao: '3550308',
            codigoNbs: '105011220',
        )
        ->valor(850.00)
);
```

A descrição (`xDescServ`, até 2000 caracteres) é seu espaço para detalhar
coleta/entrega, OS, placa, peso — capriche: é o que o fisco e o tomador leem.
