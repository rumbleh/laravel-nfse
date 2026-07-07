<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Http;

use Rumbleh\Nfse\Exceptions\ApiException;
use Rumbleh\Nfse\Exceptions\ValidationException;

/**
 * Cliente das APIs do ADN (Ambiente de Dados Nacional) acessíveis ao
 * contribuinte (base: adn.nfse.gov.br ou adn.producaorestrita.nfse.gov.br):
 *
 *   /parametrizacao/...      — Parâmetros Municipais (convênio, alíquotas,
 *                              regimes especiais, retenções, benefícios)
 *   /contribuintes/DFe/{NSU} — distribuição de DF-e (caixa de entrada)
 *   /contribuintes/NFSe/{chave}/Eventos — DF-e vinculados à chave
 *   /danfse/{chave}          — DANFSE em PDF (suspenso em 01/07/2026 pela
 *                              NT 008 — mantido aqui como tentativa)
 *
 * Todos exigem mTLS, inclusive as consultas.
 */
class AdnClient
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
    ) {
    }

    /**
     * Parâmetros do convênio do município.
     *
     * Campos úteis do retorno (parametrosConvenio):
     *  - aderenteAmbienteNacional: 1 = município usa o ADN
     *  - aderenteEmissorNacional: 1 = contribuintes podem emitir pelos
     *    emissores públicos nacionais (inclui esta API do SEFIN) — regra E0039
     *  - situacaoEmissaoPadraoContribuintesRFB: 1 = emite pelos dados da RFB
     *    sem precisar de registro no CNC
     *
     * @return array<string, mixed>
     */
    public function consultarConvenio(string $codigoMunicipio): array
    {
        return $this->getJson('/parametrizacao/' . $this->municipio($codigoMunicipio) . '/convenio', 'Consulta de convênio');
    }

    /**
     * Alíquota do ISSQN parametrizada pelo município para um serviço em uma
     * competência.
     *
     * @param string                  $codigoServico Código no formato NN.NN.NN.NNN
     *                                               (ex.: '16.02.01.001') ou 6 dígitos
     *                                               (ex.: '160201' → convertido para
     *                                               '16.02.01.001')
     * @param \DateTimeInterface|null $competencia   Default: hoje
     * @return array<string, mixed>
     */
    public function consultarAliquota(string $codigoMunicipio, string $codigoServico, ?\DateTimeInterface $competencia = null): array
    {
        $competencia ??= new \DateTimeImmutable();
        $codigo = $this->codigoServico($codigoServico, $assumiuDesdobro);

        $resultado = $this->consultarAliquotaExata($codigoMunicipio, $codigo, $competencia);

        // Código de 6 dígitos: o desdobro municipal foi assumido ('.000' =
        // sem desdobro). Municípios que parametrizam desdobros próprios usam
        // outros sufixos — tenta '.001' antes de devolver vazio.
        if ($assumiuDesdobro && RespostaParser::campo($resultado, 'aliquotas') === null) {
            $alternativo = substr($codigo, 0, -3) . '001';
            $tentativa = $this->consultarAliquotaExata($codigoMunicipio, $alternativo, $competencia);
            if (RespostaParser::campo($tentativa, 'aliquotas') !== null) {
                return $tentativa;
            }
            $resultado['aviso'] = "Sem resultado para '{$codigo}' nem '{$alternativo}' (desdobro municipal assumido a partir do código de 6 dígitos). "
                . 'Se o município parametrizou outro desdobro, informe o código completo NN.NN.NN.NNN '
                . '(consultarHistoricoAliquotas ajuda a diagnosticar); ou o município não administra este serviço (geraria E0312 na emissão).';
        }

        return $resultado;
    }

    /** @return array<string, mixed> */
    private function consultarAliquotaExata(string $codigoMunicipio, string $codigoCompleto, \DateTimeInterface $competencia): array
    {
        $path = sprintf(
            '/parametrizacao/%s/%s/%s/aliquota',
            $this->municipio($codigoMunicipio),
            rawurlencode($codigoCompleto),
            rawurlencode($competencia->format('Y-m-d\TH:i:s')),
        );

        $resultado = $this->getJson($path, 'Consulta de alíquota');
        $resultado['codigoServicoConsultado'] = $codigoCompleto;

        return $resultado;
    }

    /** @return array<string, mixed> */
    public function consultarHistoricoAliquotas(string $codigoMunicipio, string $codigoServico): array
    {
        $path = sprintf(
            '/parametrizacao/%s/%s/historicoaliquotas',
            $this->municipio($codigoMunicipio),
            rawurlencode($this->codigoServico($codigoServico)),
        );

        return $this->getJson($path, 'Consulta de histórico de alíquotas');
    }

    /** @return array<string, mixed> */
    public function consultarRegimesEspeciais(string $codigoMunicipio, string $codigoServico, ?\DateTimeInterface $competencia = null): array
    {
        $competencia ??= new \DateTimeImmutable();
        $path = sprintf(
            '/parametrizacao/%s/%s/%s/regimes_especiais',
            $this->municipio($codigoMunicipio),
            rawurlencode($this->codigoServico($codigoServico)),
            rawurlencode($competencia->format('Y-m-d\TH:i:s')),
        );

        return $this->getJson($path, 'Consulta de regimes especiais');
    }

    /** @return array<string, mixed> */
    public function consultarRetencoes(string $codigoMunicipio, ?\DateTimeInterface $competencia = null): array
    {
        $competencia ??= new \DateTimeImmutable();
        $path = sprintf(
            '/parametrizacao/%s/%s/retencoes',
            $this->municipio($codigoMunicipio),
            rawurlencode($competencia->format('Y-m-d\TH:i:s')),
        );

        return $this->getJson($path, 'Consulta de retenções');
    }

    /** @return array<string, mixed> */
    public function consultarBeneficio(string $codigoMunicipio, string $numeroBeneficio, ?\DateTimeInterface $competencia = null): array
    {
        $competencia ??= new \DateTimeImmutable();
        $path = sprintf(
            '/parametrizacao/%s/%s/%s/beneficio',
            $this->municipio($codigoMunicipio),
            rawurlencode($numeroBeneficio),
            rawurlencode($competencia->format('Y-m-d\TH:i:s')),
        );

        return $this->getJson($path, 'Consulta de benefício municipal');
    }

    /**
     * Distribuição de DF-e do contribuinte a partir de um NSU (caixa de
     * entrada de documentos: NFS-e recebidas, eventos etc.).
     *
     * @return array<string, mixed> LoteDistribuicaoNSUResponse (PascalCase)
     */
    public function distribuirDfe(int $nsu, bool $lote = true): array
    {
        $path = "/contribuintes/DFe/{$nsu}" . ($lote ? '' : '?lote=false');

        return $this->getJson($path, 'Distribuição de DF-e');
    }

    /** @return array<string, mixed> */
    public function eventosDaChave(string $chaveAcesso): array
    {
        $chave = preg_replace('/\D/', '', $chaveAcesso);
        if (strlen($chave) !== 50) {
            throw new ValidationException('Chave de acesso deve ter 50 dígitos.');
        }

        return $this->getJson("/contribuintes/NFSe/{$chave}/Eventos", 'Consulta de eventos no ADN');
    }

    /**
     * Baixa o DANFSE em PDF pelo endpoint do ADN.
     *
     * ATENÇÃO: a NT 008 (05/05/2026) suspendeu esta API em 01/07/2026 — a
     * partir dessa data a geração local a partir do XML é o caminho suportado.
     * O método é mantido como tentativa; use Nfse::danfse() que aplica o
     * fallback via Emissor Nacional web.
     *
     * @return string Bytes do PDF
     */
    public function baixarDanfse(string $chaveAcesso): string
    {
        $chave = preg_replace('/\D/', '', $chaveAcesso);
        if (strlen($chave) !== 50) {
            throw new ValidationException('Chave de acesso deve ter 50 dígitos.');
        }

        $response = $this->http->get($this->url("/danfse/{$chave}"), ['Accept' => 'application/pdf']);
        $body = (string) $response->getBody();

        if ($response->getStatusCode() !== 200 || !str_starts_with($body, '%PDF')) {
            throw new ApiException(
                "DANFSE indisponível no ADN para {$chave} (HTTP {$response->getStatusCode()}). "
                . 'A API foi suspensa em 01/07/2026 (NT 008); gere o PDF localmente a partir do XML ou use o fallback web.',
                httpStatus: $response->getStatusCode(),
                rawBody: substr($body, 0, 500),
            );
        }

        return $body;
    }

    /** @return array<string, mixed> */
    private function getJson(string $path, string $contexto): array
    {
        $response = $this->http->get($this->url($path));
        if (!in_array($response->getStatusCode(), [200, 404], true)) {
            RespostaParser::lancarErro($response, $contexto . ' falhou');
        }

        return RespostaParser::json($response);
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/') . $path;
    }

    private function municipio(string $codigoMunicipio): string
    {
        $codigo = preg_replace('/\D/', '', $codigoMunicipio);
        if (strlen($codigo) !== 7) {
            throw new ValidationException("Código IBGE do município deve ter 7 dígitos: '{$codigoMunicipio}'.");
        }

        return $codigo;
    }

    /**
     * Aceita '160201' (cTribNac de 6 dígitos) e converte para o formato da
     * API de parametrização 'NN.NN.NN.NNN' com desdobro municipal '000'
     * (= sem desdobro), ou aceita o código completo 'NN.NN.NN.NNN'.
     *
     * @param bool|null $assumiuDesdobro Saída: true quando o desdobro foi assumido
     */
    private function codigoServico(string $codigo, ?bool &$assumiuDesdobro = null): string
    {
        $assumiuDesdobro = false;
        $limpo = trim($codigo);
        if (preg_match('/^\d{2}\.\d{2}\.\d{2}\.\d{3}$/', $limpo)) {
            return $limpo;
        }

        $digitos = preg_replace('/\D/', '', $limpo);
        if (strlen($digitos) === 6) {
            $assumiuDesdobro = true;

            return sprintf('%s.%s.%s.000', substr($digitos, 0, 2), substr($digitos, 2, 2), substr($digitos, 4, 2));
        }
        if (strlen($digitos) === 9) {
            return sprintf(
                '%s.%s.%s.%s',
                substr($digitos, 0, 2),
                substr($digitos, 2, 2),
                substr($digitos, 4, 2),
                substr($digitos, 6, 3),
            );
        }

        throw new ValidationException(
            "Código de serviço inválido: '{$codigo}'. Use 6 dígitos (ex.: 160201) ou o formato NN.NN.NN.NNN."
        );
    }
}
