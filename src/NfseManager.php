<?php

declare(strict_types=1);

namespace Rumbleh\Nfse;

use Rumbleh\Nfse\Certificate\Certificate;
use Rumbleh\Nfse\Danfse\DanfseService;
use Rumbleh\Nfse\Dps\Dps;
use Rumbleh\Nfse\Dps\DpsBuilder;
use Rumbleh\Nfse\Dps\Prestador;
use Rumbleh\Nfse\Events\PedidoCancelamento;
use Rumbleh\Nfse\Exceptions\NfseException;
use Rumbleh\Nfse\Http\AdnClient;
use Rumbleh\Nfse\Http\HttpClient;
use Rumbleh\Nfse\Http\SefinClient;
use Rumbleh\Nfse\Resultados\EmissaoResultado;
use Rumbleh\Nfse\Resultados\EventoResultado;
use Rumbleh\Nfse\Support\Ambiente;
use Rumbleh\Nfse\Support\Formato;
use Rumbleh\Nfse\Xml\XmlSigner;
use Rumbleh\Nfse\Xml\XsdValidator;

/**
 * Ponto de entrada do pacote (exposto pela facade Nfse).
 *
 * Fluxo de emissão:
 *   Nfse::dps()->numero(1)->servicoFreteMunicipal(...)->valor(100)->build()
 *   → Nfse::emitir($dps) → assina (XMLDSig) → valida XSD → POST SEFIN → NFS-e.
 */
class NfseManager
{
    private ?Certificate $certificate = null;

    private ?HttpClient $http = null;

    /** Identidade do PFX carregado (caminho|mtime|size) para detectar renovação. */
    private ?string $certAssinatura = null;

    /** @param array<string, mixed> $config Conteúdo de config('nfse') */
    public function __construct(private readonly array $config)
    {
    }

    /**
     * Nova instância com overrides de configuração — para cenários
     * multi-empresa/multi-tenant (cada tenant com certificado e prestador
     * próprios) sem tocar na config global:
     *
     *   Nfse::comConfig(['prestador' => [...], 'certificado' => [...]])->emitir($dps);
     */
    public function comConfig(array $overrides): static
    {
        return new static(array_replace_recursive($this->config, $overrides));
    }

    /** Série padrão configurada (a mesma usada pelo builder). */
    public function serie(): string
    {
        return (string) ($this->config['serie'] ?? '1');
    }

    public function ambiente(): Ambiente
    {
        return Ambiente::fromConfig((string) ($this->config['ambiente'] ?? 'homologacao'));
    }

    public function prestador(): Prestador
    {
        return Prestador::fromConfig((array) ($this->config['prestador'] ?? []));
    }

    public function certificado(): Certificate
    {
        $caminho = $this->config['certificado']['caminho'] ?? null;
        $senha = $this->config['certificado']['senha'] ?? null;
        if (!$caminho) {
            throw new NfseException(
                'Certificado não configurado. Defina NFSE_CERT_PATH e NFSE_CERT_PASSWORD no .env '
                . '(arquivo .pfx/.p12 do e-CNPJ A1).'
            );
        }

        // Detecta renovação do A1 no disco (workers de fila/Octane vivem mais
        // que o certificado) e recarrega quando o arquivo mudar.
        clearstatcache(true, (string) $caminho);
        $assinatura = $caminho . '|' . (@filemtime((string) $caminho) ?: 0) . '|' . (@filesize((string) $caminho) ?: 0);

        if ($this->certificate === null || $assinatura !== $this->certAssinatura) {
            $this->certificate = Certificate::fromPfx((string) $caminho, (string) ($senha ?? ''));
            $this->certAssinatura = $assinatura;
            $this->http = null; // HttpClient embute o Certificate — recriar
        }

        return $this->certificate;
    }

    /** Inicia a montagem de uma DPS com os dados do prestador do config. */
    public function dps(): DpsBuilder
    {
        return new DpsBuilder(
            ambiente: $this->ambiente(),
            prestador: $this->prestador(),
            seriePadrao: (string) ($this->config['serie'] ?? '1'),
            verAplic: (string) ($this->config['ver_aplic'] ?? 'RumblehNfse1.0'),
        );
    }

    /**
     * Assina e transmite a DPS, retornando a NFS-e gerada.
     */
    public function emitir(Dps|DpsBuilder $dps): EmissaoResultado
    {
        if ($dps instanceof DpsBuilder) {
            $dps = $dps->build();
        }

        $xmlAssinado = $this->assinarDps($dps);

        if ($this->deveValidarSchema()) {
            $this->validador()->validateDps($xmlAssinado);
        }

        $resultado = $this->sefin()->enviarDps($xmlAssinado);

        $this->salvarXml("dps-{$dps->id()}.xml", $xmlAssinado);
        $this->salvarXml("nfse-{$resultado->chaveAcesso}.xml", $resultado->nfseXml);

        return $resultado;
    }

    /** Gera e assina o XML da DPS sem transmitir (útil para inspeção/testes). */
    public function assinarDps(Dps $dps): string
    {
        return $this->signer()->sign($dps->toDomDocument(), 'infDPS');
    }

    /** Consulta o XML de uma NFS-e pela chave de acesso (50 dígitos). */
    public function consultarNfse(string $chaveAcesso): string
    {
        return $this->sefin()->consultarNfse($chaveAcesso);
    }

    /**
     * Chave de acesso da NFS-e gerada por uma DPS já emitida — a partir do
     * número/série, usando o prestador configurado. Retorna null se não há
     * NFS-e para essa DPS.
     */
    public function consultarChavePorNumero(int|string $numero, int|string|null $serie = null): ?string
    {
        return $this->sefin()->consultarChavePorDps($this->montarIdDps($numero, $serie));
    }

    /** Verifica se já existe NFS-e para o número/série (HEAD — barato e sem sigilo). */
    public function numeroJaEmitido(int|string $numero, int|string|null $serie = null): bool
    {
        return $this->sefin()->dpsJaEmitida($this->montarIdDps($numero, $serie));
    }

    /**
     * Cancela uma NFS-e (evento e101101).
     *
     * @param string $justificativa 15–255 caracteres
     * @param int    $codigoMotivo  1 = erro na emissão | 2 = serviço não prestado | 9 = outros
     */
    public function cancelar(string $chaveAcesso, string $justificativa, int $codigoMotivo = PedidoCancelamento::MOTIVO_ERRO_NA_EMISSAO): EventoResultado
    {
        $prestador = $this->prestador();

        $pedido = new PedidoCancelamento(
            ambiente: $this->ambiente(),
            chaveAcesso: Formato::somenteDigitos($chaveAcesso),
            justificativa: $justificativa,
            codigoMotivo: $codigoMotivo,
            verAplic: (string) ($this->config['ver_aplic'] ?? 'RumblehNfse1.0'),
            cnpjAutor: $prestador->cnpj,
            cpfAutor: $prestador->cpf,
        );

        $xmlAssinado = $this->signer()->sign($pedido->toDomDocument(), 'infPedReg');

        if ($this->deveValidarSchema()) {
            $this->validador()->validatePedRegEvento($xmlAssinado);
        }

        $resultado = $this->sefin()->enviarEvento($pedido->chaveAcesso, $xmlAssinado);
        $this->salvarXml("evento-cancelamento-{$pedido->chaveAcesso}.xml", $resultado->eventoXml);

        return $resultado;
    }

    /** @return array<string, mixed> */
    public function consultarEventos(string $chaveAcesso, ?string $tipoEvento = null, ?int $numSeqEvento = null): array
    {
        return $this->sefin()->consultarEventos($chaveAcesso, $tipoEvento, $numSeqEvento);
    }

    /** DANFSE em PDF (ADN + fallback via Emissor Nacional web). */
    public function danfse(string $chaveAcesso): string
    {
        $danfse = new DanfseService(
            adn: $this->adn(),
            http: $this->httpClient(),
            emissorNacionalBaseUrl: $this->urlPorAmbiente('emissor_nacional'),
        );

        return $danfse->baixar($chaveAcesso);
    }

    /** Consultas de Parâmetros Municipais (convênio, alíquotas, retenções...). */
    public function parametros(): AdnClient
    {
        return $this->adn();
    }

    public function sefin(): SefinClient
    {
        return new SefinClient($this->httpClient(), $this->urlPorAmbiente('sefin'));
    }

    public function adn(): AdnClient
    {
        return new AdnClient($this->httpClient(), $this->urlPorAmbiente('adn'));
    }

    /** Id da DPS (45 chars) para o prestador configurado. */
    public function montarIdDps(int|string $numero, int|string|null $serie = null): string
    {
        $prestador = $this->prestador();
        $serie ??= (string) ($this->config['serie'] ?? '1');

        return 'DPS'
            . $prestador->codigoMunicipio
            . $prestador->tipoInscricao()
            . $prestador->inscricaoFederal()
            . Formato::zeros((string) $serie, 5)
            . Formato::zeros((string) $numero, 15);
    }

    private function signer(): XmlSigner
    {
        return new XmlSigner(
            certificate: $this->certificado(),
            algorithm: (string) ($this->config['assinatura']['algoritmo'] ?? 'sha1'),
        );
    }

    private function validador(): XsdValidator
    {
        return new XsdValidator();
    }

    private function deveValidarSchema(): bool
    {
        return (bool) ($this->config['validar_schema'] ?? true);
    }

    private function httpClient(): HttpClient
    {
        // certificado() primeiro: pode invalidar $this->http se o PFX mudou.
        $certificate = $this->certificado();

        if ($this->http === null) {
            $http = (array) ($this->config['http'] ?? []);
            $this->http = new HttpClient(
                certificate: $certificate,
                timeout: (int) ($http['timeout'] ?? 60),
                connectTimeout: (int) ($http['connect_timeout'] ?? 15),
                retries: (int) ($http['retries'] ?? 2),
                retryDelayMs: (int) ($http['retry_delay_ms'] ?? 1500),
            );
        }

        return $this->http;
    }

    private function urlPorAmbiente(string $servico): string
    {
        $chaveAmbiente = $this->ambiente() === Ambiente::Producao ? 'producao' : 'homologacao';
        $url = $this->config['urls'][$servico][$chaveAmbiente] ?? null;
        if (!is_string($url) || $url === '') {
            throw new NfseException("URL não configurada para '{$servico}' em '{$chaveAmbiente}' (config nfse.urls).");
        }

        return $url;
    }

    /**
     * Arquiva o XML fiscal. Falhas NÃO lançam exceção (a emissão já foi
     * aceita pelo SEFIN — perder o retorno induziria reemissão duplicada),
     * mas são registradas em log com destaque.
     */
    private function salvarXml(string $nomeArquivo, string $conteudo): void
    {
        $dir = $this->config['storage_path'] ?? null;
        if (!$dir) {
            return;
        }
        $dir = rtrim((string) $dir, '/');
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            $this->logErro("nfse: não foi possível criar o diretório '{$dir}' — o XML '{$nomeArquivo}' NÃO foi arquivado.");

            return;
        }

        $destino = $dir . '/' . $nomeArquivo;
        if (@file_put_contents($destino, $conteudo) === false) {
            $this->logErro("nfse: falha ao gravar '{$destino}' — documento fiscal NÃO arquivado: "
                . (error_get_last()['message'] ?? 'sem detalhe'));
        }
    }

    private function logErro(string $mensagem): void
    {
        if (class_exists(\Illuminate\Support\Facades\Log::class)
            && \Illuminate\Support\Facades\Log::getFacadeApplication() !== null) {
            \Illuminate\Support\Facades\Log::error($mensagem);
        } else {
            error_log($mensagem);
        }
    }
}
