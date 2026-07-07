# 04 · Emissão de NFS-e

## Fluxo básico

```php
use Rumbleh\Nfse\Facades\Nfse;
use Rumbleh\Nfse\Exceptions\ApiException;

try {
    $resultado = Nfse::emitir(
        Nfse::dps()
            ->numero($proximoNumero)                     // SEU sequencial, único por série
            ->servicoFreteMunicipal('Frete municipal de carga', '3550308')
            ->valor(350.00)
    );
} catch (ApiException $e) {
    // rejeições de negócio do SEFIN (HTTP 400)
    foreach ($e->erros as $erro) {
        Log::warning("NFS-e rejeitada [{$erro['codigo']}] {$erro['descricao']} {$erro['complemento']}");
    }
    throw $e;
}

$resultado->chaveAcesso;           // "3550308 2 ... " (50 dígitos)
$resultado->nfseXml;               // XML completo da NFS-e (guarde!)
$resultado->numeroNfse();          // nNFSe atribuído pelo SEFIN
$resultado->urlConsultaPublica();  // link público (o mesmo do QR Code)
$resultado->alertas;               // avisos não-impeditivos
```

O `emitir()` executa: build → assinatura XMLDSig → validação XSD local →
`POST /nfse` → decodificação da NFS-e. Se `storage_path` estiver configurado,
salva `dps-{id}.xml` e `nfse-{chave}.xml` automaticamente.

## O builder campo a campo

```php
Nfse::dps()
    // identificação (obrigatório: numero; serie tem default da config)
    ->numero(42)                       // 1–15 dígitos, sequencial por série
    ->serie(1)                         // 1–49999 p/ API (E0010)
    ->emitidaEm(now())                 // default: agora
    ->competencia(now()->subDay())     // data do fato gerador; default: dhEmi (nunca posterior — E0015)

    // serviço — genérico...
    ->servico(new Servico(
        codigoTributacaoNacional: '160201',   // 6 dígitos: item+subitem+desdobro (ANEXO B)
        descricao: 'Frete municipal...',      // 1–2000 chars
        localPrestacao: '3550308',            // código IBGE onde o serviço foi executado
        codigoTributacaoMunicipal: null,      // só se o município exigir (E0314)
        codigoNbs: '105011900',               // NBS 2.0, 9 dígitos, opcional
        codigoInternoContribuinte: 'OS-123',  // seu identificador interno, opcional
        informacoesComplementares: '...',     // opcional (vira serv/infoCompl/xInfComp)
    ))
    // ...ou o preset de frete municipal:
    ->servicoFreteMunicipal('Frete municipal...', '3550308', codigoNbs: '105011900')

    // tomador (opcional — mas obrigatório com endereço se PJ ou se houver retenção)
    ->tomador(Tomador::pessoaJuridica(
        cnpj: '98.765.432/0001-10',
        razaoSocial: 'Cliente Ltda',
        endereco: new Endereco(
            codigoMunicipio: '3550308',
            cep: '01310-100',                 // deve pertencer ao município (E0240)
            logradouro: 'Av. Paulista',
            numero: '1000',
            bairro: 'Bela Vista',
            complemento: 'Conj. 101',         // opcional
        ),
        telefone: '11 91234-5678',            // opcional
        email: 'fiscal@cliente.com.br',       // opcional
    ))
    // ou Tomador::pessoaFisica('123.456.789-01', 'Fulano', endereco: null)
    // ou Tomador::estrangeiro('NIF123', 'Foreign Corp')

    // valores — atalho simples...
    ->valor(350.00)                    // tributável, sem retenção, sem alíquota
    ->valor(350.00, aliquota: 3.5)     // com alíquota (APENAS município não conveniado!)
    ->issRetidoPeloTomador()           // marca tpRetISSQN=2
    // ...ou controle completo:
    ->valores(new Valores(
        valorServico: 1234.56,
        tribISSQN: Valores::ISSQN_TRIBUTAVEL,       // 1 tributável | 2 imunidade | 3 exportação | 4 não incidência
        tpRetISSQN: Valores::RETENCAO_PELO_TOMADOR, // 1 | 2 | 3
        aliquota: null,                              // ver regra abaixo
        descontoIncondicionado: 34.56,
        retencaoIRRF: 18.52,                         // retenções federais opcionais
        retencaoCP: null, retencaoCSLL: null,
        pisCofins: ['CST' => '01', 'vBCPisCofins' => 1200.00, 'tpRetPisCofins' => 2],
        totalTributos: ['pTotTribFed' => 5.0, 'pTotTribMun' => 3.0], // Lei 12.741; default indTotTrib=0
    ))
    ->build();
```

### Timeout no envio? O pacote se recupera sozinho

`POST /nfse` é síncrono e **não idempotente** — por isso o pacote nunca faz
retry cego do envio. Se a conexão cair/expirar (ou o SEFIN responder 5xx)
depois de a emissão ter sido processada, `emitir()` consulta o Id
determinístico da DPS (`GET /dps/{id}`) e, se a NFS-e existir, retorna
sucesso normalmente (com um alerta `recuperada` no resultado) em vez de
propagar o erro. Consultas GET/HEAD continuam com retry automático.

### Multi-empresa (vários CNPJs/certificados)

```php
$notaTenantB = Nfse::comConfig([
    'certificado' => ['caminho' => $certB, 'senha' => $senhaB],
    'prestador' => ['cnpj' => $cnpjB, 'codigo_municipio' => $municipioB],
])->emitir($dps);
```

`comConfig()` devolve uma instância independente com os overrides aplicados —
a configuração global não é tocada.

### Numeração da DPS — responsabilidade sua

O par série+número identifica a DPS **para sempre** no seu CNPJ+município.
Recomendações:
- persista o contador em banco com lock/transação (`SELECT ... FOR UPDATE`);
- número já usado → rejeição **E0014**; antes de reaproveitar um número em
  dúvida, confira com `Nfse::numeroJaEmitido($n)` (HEAD, barato);
- rejeição de **regra de negócio** não "queima" o número — a DPS não foi
  registrada — mas trate a duplicidade como regra geral.

### Alíquota (`pAliq`) — a regra que mais derruba emissões

| Situação do município de **incidência** | pAliq |
|---|---|
| Conveniado ATIVO no Sistema Nacional | **NÃO envie** — o sistema aplica a alíquota parametrizada (enviar → E0617/E0635) |
| Não conveniado | **Envie** (obrigatório — E0619/E0640), máx. 5% (E0595) |
| Prestador MEI | Nunca envie (E0600) |
| Optante SN (regApTribSN=1) | Só com retenção (E0621, mín. 1,8%); sem retenção não envie (E0625) |

Descubra a situação e a alíquota via [Parâmetros Municipais](09-parametros-municipais.md).

## Substituição de NFS-e

Para corrigir uma nota: emita a substituta com referência à original — o
SEFIN cancela a anterior automaticamente (evento e105102):

```php
$resultado = Nfse::emitir(
    Nfse::dps()
        ->numero($novoNumero)
        ->substituirNfse($chaveOriginal, codigoMotivo: '99', motivo: 'Correção do valor do serviço')
        ->servicoFreteMunicipal('Frete municipal de carga', '3550308')
        ->valor(380.00)   // valores corrigidos
);
```

Códigos de motivo (Anexo II): `01` desenquadramento do Simples,
`02` enquadramento no Simples, `03`/`04` inclusão/exclusão retroativa de
imunidade/isenção, `05` rejeição pelo tomador, `99` outros.
Prazo e permissões de substituição são parametrizados pelo município.

## Grupo IBS/CBS (Reforma Tributária)

Facultativo no layout v1.01 em produção (NT-004 suspendeu a obrigatoriedade,
sem data anunciada para religar). Quando precisar preencher:

```php
->ibscbs([
    'finNFSe' => '0',              // 0 = NFS-e regular
    'cIndOp'  => '010101',         // tabela ANEXO C (indicador da operação)
    'indDest' => '0',              // destinatário = tomador
    'valores' => [
        'trib' => [
            'gIBSCBS' => [
                'CST' => '000',
                'cClassTrib' => '000001',
            ],
        ],
    ],
])
```

A árvore é serializada na ordem em que você a declarar — siga a ordem do XSD
(`TCRTCInfoIBSCBS`); a validação local contra o schema captura inversões.

## Emissão sem transmitir (inspeção)

```php
$dps = Nfse::dps()->numero(1)->servicoFreteMunicipal('Frete', '3550308')->valor(100)->build();

$dps->id();                    // DPS35503082...
$dps->toXml();                 // XML sem assinatura
Nfse::assinarDps($dps);        // XML assinado (bytes finais que seriam enviados)
```
