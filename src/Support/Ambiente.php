<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Support;

use Rumbleh\Nfse\Exceptions\ValidationException;

/**
 * Ambiente de emissão do Sistema Nacional NFS-e.
 *
 * O valor inteiro corresponde ao campo tpAmb da DPS:
 * 1 = Produção, 2 = Homologação (Produção Restrita).
 */
enum Ambiente: int
{
    case Producao = 1;
    case Homologacao = 2;

    public static function fromConfig(string $value): self
    {
        return match (strtolower(trim($value))) {
            'producao', 'produção', 'production', 'prod', '1' => self::Producao,
            'homologacao', 'homologação', 'homolog', 'testing', 'test', 'producao-restrita', '2' => self::Homologacao,
            default => throw new ValidationException(
                "Ambiente inválido: '{$value}'. Use 'homologacao' ou 'producao'."
            ),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Producao => 'Produção',
            self::Homologacao => 'Homologação (Produção Restrita)',
        };
    }
}
