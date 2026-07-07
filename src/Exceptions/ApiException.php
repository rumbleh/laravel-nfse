<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Exceptions;

/**
 * Erro retornado pela API do Sistema Nacional NFS-e (SEFIN Nacional / ADN).
 */
class ApiException extends NfseException
{
    /**
     * @param array<int, array{codigo?: string, descricao?: string, complemento?: string}> $erros
     */
    public function __construct(
        string $message,
        public readonly int $httpStatus = 0,
        public readonly array $erros = [],
        public readonly ?string $rawBody = null,
    ) {
        parent::__construct($message);
    }

    /** Primeiro código de erro de negócio (ex.: "E0001"), se houver. */
    public function primeiroCodigo(): ?string
    {
        return $this->erros[0]['codigo'] ?? null;
    }
}
