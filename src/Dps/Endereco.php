<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Dps;

use Rumbleh\Nfse\Exceptions\ValidationException;
use Rumbleh\Nfse\Support\Formato;

/**
 * Endereço nacional (grupo end/endNac do layout DPS v1.01).
 *
 * Obrigatório quando o tomador é identificado por CNPJ (regra E0235) ou
 * quando há retenção do ISSQN pelo tomador (E0237). O CEP deve pertencer
 * ao município informado (E0240).
 */
final class Endereco
{
    public function __construct(
        public readonly string $codigoMunicipio,
        public readonly string $cep,
        public readonly string $logradouro,
        public readonly string $numero,
        public readonly string $bairro,
        public readonly ?string $complemento = null,
    ) {
        if (strlen(Formato::somenteDigitos($this->codigoMunicipio)) !== 7) {
            throw new ValidationException("Código IBGE do município do endereço deve ter 7 dígitos, recebido: '{$this->codigoMunicipio}'.");
        }
        if (strlen(Formato::somenteDigitos($this->cep)) !== 8) {
            throw new ValidationException(
                "CEP deve ter 8 dígitos, recebido: '{$this->cep}' (atenção a zeros à esquerda perdidos em conversão para número)."
            );
        }
        if (trim($this->logradouro) === '' || trim($this->numero) === '' || trim($this->bairro) === '') {
            throw new ValidationException('Endereço nacional exige logradouro, número e bairro preenchidos.');
        }
    }

    /** @return array{cMun: string, CEP: string, xLgr: string, nro: string, xCpl: ?string, xBairro: string} */
    public function toArray(): array
    {
        return [
            'cMun' => Formato::somenteDigitos($this->codigoMunicipio),
            'CEP' => Formato::somenteDigitos($this->cep),
            'xLgr' => Formato::textoLatin1($this->logradouro, 255),
            'nro' => Formato::textoLatin1($this->numero, 60),
            'xCpl' => $this->complemento !== null ? Formato::textoLatin1($this->complemento, 156) : null,
            'xBairro' => Formato::textoLatin1($this->bairro, 60),
        ];
    }
}
