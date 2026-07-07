<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Http;

use Rumbleh\Nfse\Exceptions\ApiException;
use Rumbleh\Nfse\Exceptions\ValidationException;
use Rumbleh\Nfse\Resultados\EmissaoResultado;
use Rumbleh\Nfse\Resultados\EventoResultado;
use Rumbleh\Nfse\Support\GzipBase64;

/**
 * Cliente da API do SEFIN Nacional (emissor público nacional) para
 * contribuintes do ISSQN.
 *
 * Endpoints (base: sefin.nfse.gov.br/SefinNacional ou
 * sefin.producaorestrita.nfse.gov.br/SefinNacional):
 *   POST /nfse                          — recepciona DPS e gera NFS-e (síncrono)
 *   GET  /nfse/{chaveAcesso}            — consulta NFS-e pela chave (50 dígitos)
 *   GET  /dps/{id}                      — chave de acesso a partir do Id da DPS
 *   HEAD /dps/{id}                      — verifica se a DPS gerou NFS-e
 *   POST /nfse/{chaveAcesso}/eventos    — registra evento (cancelamento etc.)
 *   GET  /nfse/{chaveAcesso}/eventos... — consulta eventos
 */
class SefinClient
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $baseUrl,
    ) {
    }

    /**
     * Envia a DPS assinada e retorna a NFS-e gerada.
     *
     * O POST /nfse não é idempotente, então NÃO há retry cego: se a conexão
     * cair/expirar ou o SEFIN responder 5xx depois de já ter processado a
     * emissão, o método tenta a recuperação segura — consulta a chave pelo
     * Id determinístico da DPS e, se a nota existir, retorna sucesso.
     *
     * @param string $dpsXmlAssinado XML da DPS já assinado (bytes exatos — não re-serializar)
     */
    public function enviarDps(string $dpsXmlAssinado): EmissaoResultado
    {
        $idDps = null;
        if (preg_match('/Id="(DPS\d{42})"/', $dpsXmlAssinado, $m)) {
            $idDps = $m[1];
        }

        try {
            $response = $this->http->postJson($this->url('/nfse'), [
                'dpsXmlGZipB64' => GzipBase64::encode($dpsXmlAssinado),
            ]);
        } catch (\Rumbleh\Nfse\Exceptions\NfseException $e) {
            $recuperada = $idDps !== null ? $this->recuperarEmissao($idDps) : null;
            if ($recuperada !== null) {
                return $recuperada;
            }
            throw $e;
        }

        if ($response->getStatusCode() >= 500 && $idDps !== null) {
            $recuperada = $this->recuperarEmissao($idDps);
            if ($recuperada !== null) {
                return $recuperada;
            }
        }

        if ($response->getStatusCode() !== 201) {
            RespostaParser::lancarErro($response, 'Emissão rejeitada pelo SEFIN Nacional');
        }

        $data = RespostaParser::json($response);
        $nfseGzip = RespostaParser::campo($data, 'nfseXmlGZipB64');
        $chave = RespostaParser::campo($data, 'chaveAcesso');

        if (!is_string($nfseGzip) || !is_string($chave)) {
            throw new ApiException(
                'Resposta 201 sem nfseXmlGZipB64/chaveAcesso — contrato inesperado da API.',
                httpStatus: 201,
                rawBody: (string) $response->getBody(),
            );
        }

        return new EmissaoResultado(
            chaveAcesso: $chave,
            nfseXml: RespostaParser::normalizarXml(GzipBase64::decode($nfseGzip)),
            idDps: self::stringOuNull(RespostaParser::campo($data, 'idDps')),
            tipoAmbiente: self::intOuNull(RespostaParser::campo($data, 'tipoAmbiente')),
            versaoAplicativo: self::stringOuNull(RespostaParser::campo($data, 'versaoAplicativo')),
            dataHoraProcessamento: self::stringOuNull(RespostaParser::campo($data, 'dataHoraProcessamento')),
            alertas: RespostaParser::alertas($data),
        );
    }

    /**
     * Recuperação pós-falha de POST /nfse: se a emissão chegou a ser
     * processada pelo SEFIN, o Id da DPS resolve para uma chave de acesso.
     */
    private function recuperarEmissao(string $idDps): ?EmissaoResultado
    {
        try {
            $chave = $this->consultarChavePorDps($idDps);
            if ($chave === null) {
                return null;
            }

            return new EmissaoResultado(
                chaveAcesso: $chave,
                nfseXml: $this->consultarNfse($chave),
                idDps: $idDps,
                tipoAmbiente: null,
                versaoAplicativo: null,
                dataHoraProcessamento: null,
                alertas: [['recuperada' => 'Emissão confirmada por consulta após falha de comunicação no envio.']],
            );
        } catch (\Rumbleh\Nfse\Exceptions\NfseException) {
            return null;
        }
    }

    /**
     * Consulta uma NFS-e pela chave de acesso (50 dígitos). Retorna o XML.
     */
    public function consultarNfse(string $chaveAcesso): string
    {
        $chaveAcesso = $this->validarChave($chaveAcesso);
        $response = $this->http->get($this->url("/nfse/{$chaveAcesso}"));

        if ($response->getStatusCode() !== 200) {
            RespostaParser::lancarErro($response, "Consulta da NFS-e {$chaveAcesso} falhou");
        }

        $data = RespostaParser::json($response);
        $xmlGzip = RespostaParser::campo($data, 'nfseXmlGZipB64');
        if (!is_string($xmlGzip)) {
            throw new ApiException('Resposta sem nfseXmlGZipB64.', httpStatus: 200, rawBody: (string) $response->getBody());
        }

        return RespostaParser::normalizarXml(GzipBase64::decode($xmlGzip));
    }

    /**
     * Consulta a chave de acesso da NFS-e gerada a partir do Id da DPS
     * (45 caracteres, com o literal "DPS"). Retorna null se não existir NFS-e.
     *
     * Por sigilo fiscal, só responde para certificado de um ator da nota.
     */
    public function consultarChavePorDps(string $idDps): ?string
    {
        $idDps = $this->validarIdDps($idDps);
        $response = $this->http->get($this->url("/dps/{$idDps}"));

        if ($response->getStatusCode() === 404) {
            return null;
        }
        if ($response->getStatusCode() !== 200) {
            RespostaParser::lancarErro($response, "Consulta da DPS {$idDps} falhou");
        }

        $data = RespostaParser::json($response);
        $chave = RespostaParser::campo($data, 'chaveAcesso');

        return is_string($chave) ? $chave : null;
    }

    /**
     * Verifica (HEAD) se uma NFS-e foi emitida para o Id de DPS — funciona
     * com qualquer certificado válido; útil para conferir duplicidade antes
     * de emitir.
     */
    public function dpsJaEmitida(string $idDps): bool
    {
        $idDps = $this->validarIdDps($idDps);
        $response = $this->http->head($this->url("/dps/{$idDps}"));

        return match ($response->getStatusCode()) {
            200 => true,
            404 => false,
            // 5xx persistente NÃO significa "não emitida" — falha explícita
            // para não enviesar decisões de numeração/reemissão.
            default => RespostaParser::lancarErro($response, "Verificação da DPS {$idDps} falhou"),
        };
    }

    /**
     * Registra um evento (pedRegEvento assinado) para a NFS-e.
     */
    public function enviarEvento(string $chaveAcesso, string $pedRegEventoXmlAssinado): EventoResultado
    {
        $chaveAcesso = $this->validarChave($chaveAcesso);
        $response = $this->http->postJson($this->url("/nfse/{$chaveAcesso}/eventos"), [
            'pedidoRegistroEventoXmlGZipB64' => GzipBase64::encode($pedRegEventoXmlAssinado),
        ]);

        if ($response->getStatusCode() !== 201) {
            RespostaParser::lancarErro($response, "Registro de evento para {$chaveAcesso} rejeitado");
        }

        $data = RespostaParser::json($response);
        $eventoGzip = RespostaParser::campo($data, 'eventoXmlGZipB64');
        if (!is_string($eventoGzip)) {
            throw new ApiException('Resposta 201 sem eventoXmlGZipB64.', httpStatus: 201, rawBody: (string) $response->getBody());
        }

        return new EventoResultado(
            eventoXml: RespostaParser::normalizarXml(GzipBase64::decode($eventoGzip)),
            tipoAmbiente: self::intOuNull(RespostaParser::campo($data, 'tipoAmbiente')),
            versaoAplicativo: self::stringOuNull(RespostaParser::campo($data, 'versaoAplicativo')),
            dataHoraProcessamento: self::stringOuNull(RespostaParser::campo($data, 'dataHoraProcessamento')),
        );
    }

    /**
     * Consulta os eventos vinculados a uma NFS-e.
     *
     * @param string|null $tipoEvento    Código do evento (6 dígitos, ex.: '101101')
     * @param int|null    $numSeqEvento  Sequencial (1 para eventos únicos)
     * @return array<string, mixed> Resposta decodificada (LoteDistribuicaoNSUResponse)
     */
    public function consultarEventos(string $chaveAcesso, ?string $tipoEvento = null, ?int $numSeqEvento = null): array
    {
        $chaveAcesso = $this->validarChave($chaveAcesso);
        $path = "/nfse/{$chaveAcesso}/eventos";
        if ($tipoEvento !== null) {
            $path .= "/{$tipoEvento}";
            if ($numSeqEvento !== null) {
                $path .= "/{$numSeqEvento}";
            }
        }

        $response = $this->http->get($this->url($path));
        if (!in_array($response->getStatusCode(), [200, 404], true)) {
            RespostaParser::lancarErro($response, "Consulta de eventos de {$chaveAcesso} falhou");
        }

        return RespostaParser::json($response);
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/') . $path;
    }

    private function validarChave(string $chaveAcesso): string
    {
        $chave = preg_replace('/\D/', '', $chaveAcesso);
        if (strlen($chave) !== 50) {
            throw new ValidationException("Chave de acesso da NFS-e deve ter 50 dígitos: '{$chaveAcesso}'.");
        }

        return $chave;
    }

    private function validarIdDps(string $idDps): string
    {
        if (!preg_match('/^DPS\d{42}$/', $idDps)) {
            throw new ValidationException(
                "Id da DPS deve ter 45 caracteres no formato DPS+42 dígitos: '{$idDps}'."
            );
        }

        return $idDps;
    }

    private static function stringOuNull(mixed $v): ?string
    {
        return is_scalar($v) ? (string) $v : null;
    }

    private static function intOuNull(mixed $v): ?int
    {
        return is_numeric($v) ? (int) $v : null;
    }
}
