<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Resultados;

/**
 * Resultado da emissão de uma NFS-e (POST /nfse, HTTP 201).
 */
final class EmissaoResultado
{
    /** @param array<int, array<string, mixed>> $alertas */
    public function __construct(
        public readonly string $chaveAcesso,
        public readonly string $nfseXml,
        public readonly ?string $idDps,
        public readonly ?int $tipoAmbiente,
        public readonly ?string $versaoAplicativo,
        public readonly ?string $dataHoraProcessamento,
        public readonly array $alertas = [],
    ) {
    }

    /** URL de consulta pública da NFS-e (mesma do QR Code do DANFSE). */
    public function urlConsultaPublica(): string
    {
        return 'https://www.nfse.gov.br/ConsultaPublica/?tpc=1&chave=' . $this->chaveAcesso;
    }

    /** Número da NFS-e extraído do XML retornado (elemento nNFSe). */
    public function numeroNfse(): ?string
    {
        if (preg_match('/<nNFSe>(\d+)<\/nNFSe>/', $this->nfseXml, $m)) {
            return $m[1];
        }

        return null;
    }
}
