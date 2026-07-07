<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Resultados;

/**
 * Resultado do registro de um evento (POST /nfse/{chave}/eventos, HTTP 201).
 */
final class EventoResultado
{
    public function __construct(
        public readonly string $eventoXml,
        public readonly ?int $tipoAmbiente,
        public readonly ?string $versaoAplicativo,
        public readonly ?string $dataHoraProcessamento,
    ) {
    }
}
