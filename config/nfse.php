<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ambiente de emissão
    |--------------------------------------------------------------------------
    | 'homologacao' → Produção Restrita (tpAmb = 2)
    | 'producao'    → Produção (tpAmb = 1)
    |
    | O ambiente controla as URLs dos webservices E o campo tpAmb da DPS.
    | Enviar tpAmb divergente do endpoint gera a rejeição E0006.
    */
    'ambiente' => env('NFSE_AMBIENTE', 'homologacao'),

    /*
    |--------------------------------------------------------------------------
    | Certificado digital ICP-Brasil A1 (e-CNPJ ou e-CPF)
    |--------------------------------------------------------------------------
    | O certificado é usado duas vezes:
    |  1. mTLS — autenticação da conexão TLS com SEFIN Nacional e ADN;
    |  2. Assinatura XMLDSig da DPS e dos eventos.
    | Requisitos: tipo A1 (arquivo .pfx/.p12), com "Autenticação de Cliente",
    | "Assinatura Digital" e "Não Recusa" no KeyUsage (padrão dos e-CNPJ).
    */
    'certificado' => [
        'caminho' => env('NFSE_CERT_PATH'),
        'senha' => env('NFSE_CERT_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Dados do prestador (emitente da DPS)
    |--------------------------------------------------------------------------
    | cnpj/cpf: informe apenas um. inscricao_municipal: SOMENTE se o seu
    | município mantém seu cadastro no CNC (senão a DPS é rejeitada com E0120;
    | com CNC e sem IM, rejeitada com E0116 — consulte sua prefeitura).
    | codigo_municipio: código IBGE (7 dígitos) do município do SEU
    | estabelecimento conforme cadastro na RFB (cLocEmi — regra E0084).
    */
    'prestador' => [
        'cnpj' => env('NFSE_PRESTADOR_CNPJ'),
        'cpf' => env('NFSE_PRESTADOR_CPF'),
        'inscricao_municipal' => env('NFSE_PRESTADOR_IM'),
        'codigo_municipio' => env('NFSE_PRESTADOR_MUNICIPIO'),

        // Regime de tributação (grupo regTrib, obrigatório na DPS):
        // opSimpNac: 1 = Não optante do Simples | 2 = MEI | 3 = ME/EPP optante
        'op_simples_nacional' => (int) env('NFSE_OPSIMPNAC', 1),

        // regApTribSN (apenas quando opSimpNac = 3):
        // 1 = tributos federais e municipal apurados no SN
        // 2 = federais no SN, ISSQN fora do SN | 3 = federais e municipal fora do SN
        // (NFSE_REGAPTRIBSN= vazio no .env é tratado como não informado)
        'regime_apuracao_sn' => ($regApSn = env('NFSE_REGAPTRIBSN')) !== null && $regApSn !== ''
            ? (int) $regApSn
            : null,

        // regEspTrib: 0 = Nenhum | 1 = Ato Cooperado | 2 = Estimativa |
        // 3 = Microempresa Municipal | 4 = Notário/Registrador |
        // 5 = Profissional Autônomo | 6 = Sociedade de Profissionais | 9 = Outros
        'regime_especial' => (int) env('NFSE_REGESPTRIB', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | Série e identificação do aplicativo
    |--------------------------------------------------------------------------
    | Série para emissão via API (aplicativo próprio): faixa 00001–49999
    | (regra E0010; 50000+ são reservadas aos emissores Web/Móvel nacionais).
    | verAplic identifica seu sistema no XML (1–20 caracteres).
    */
    'serie' => env('NFSE_SERIE', '1'),
    'ver_aplic' => env('NFSE_VER_APLIC', 'RumblehNfse1.0'),

    /*
    |--------------------------------------------------------------------------
    | Assinatura XML
    |--------------------------------------------------------------------------
    | 'sha1'   → rsa-sha1 (default; único algoritmo documentado oficialmente
    |            no Manual de Integração e comprovado em produção)
    | 'sha256' → rsa-sha256 (passa no XSD v1.01; use se sua distro bloquear
    |            assinaturas SHA-1, ex. RHEL 9/Fedora — não documentado
    |            oficialmente pelo SEFIN)
    */
    'assinatura' => [
        'algoritmo' => env('NFSE_SIGN_ALGO', 'sha1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Validação local contra os XSDs oficiais (v1.01 de 09/02/2026)
    |--------------------------------------------------------------------------
    | Valida a DPS/pedRegEvento antes do envio — evita rejeições RNG6110/E1235
    | ("Falha Schema Xml") e parte dos E999.
    */
    'validar_schema' => (bool) env('NFSE_VALIDAR_SCHEMA', true),

    /*
    |--------------------------------------------------------------------------
    | URLs dos webservices
    |--------------------------------------------------------------------------
    | Defaults oficiais. Só altere se o gov.br mudar os endereços ou se o seu
    | município espelhar o ambiente nacional em URL própria.
    */
    'urls' => [
        'sefin' => [
            'producao' => env('NFSE_URL_SEFIN_PROD', 'https://sefin.nfse.gov.br/SefinNacional'),
            'homologacao' => env('NFSE_URL_SEFIN_HOM', 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional'),
        ],
        'adn' => [
            'producao' => env('NFSE_URL_ADN_PROD', 'https://adn.nfse.gov.br'),
            'homologacao' => env('NFSE_URL_ADN_HOM', 'https://adn.producaorestrita.nfse.gov.br'),
        ],
        'emissor_nacional' => [
            'producao' => env('NFSE_URL_EMISSOR_PROD', 'https://www.nfse.gov.br/EmissorNacional'),
            'homologacao' => env('NFSE_URL_EMISSOR_HOM', 'https://www.producaorestrita.nfse.gov.br/EmissorNacional'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP
    |--------------------------------------------------------------------------
    | Retries com backoff para instabilidades conhecidas dos ambientes
    | (500/502/503/504 transitórios, sobretudo na Produção Restrita).
    */
    'http' => [
        'timeout' => (int) env('NFSE_HTTP_TIMEOUT', 60),
        'connect_timeout' => (int) env('NFSE_HTTP_CONNECT_TIMEOUT', 15),
        'retries' => (int) env('NFSE_HTTP_RETRIES', 2),
        'retry_delay_ms' => (int) env('NFSE_HTTP_RETRY_DELAY', 1500),
    ],

    /*
    |--------------------------------------------------------------------------
    | Armazenamento de XMLs (opcional)
    |--------------------------------------------------------------------------
    | Diretório onde salvar cópias das DPS enviadas e NFS-e retornadas.
    | null = não salvar. Guarde os XMLs: são o documento fiscal.
    */
    'storage_path' => env('NFSE_STORAGE_PATH'),
];
