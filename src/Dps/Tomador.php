<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Dps;

use Rumbleh\Nfse\Exceptions\ValidationException;
use Rumbleh\Nfse\Support\Formato;

/**
 * Tomador do serviço (grupo toma do layout DPS v1.01).
 *
 * O grupo é opcional na DPS, mas quando informado o nome é obrigatório.
 * Regras importantes do Anexo I:
 *  - Tomador identificado por CNPJ → endereço nacional obrigatório (E0235);
 *  - Retenção pelo tomador (tpRetISSQN=2) → CNPJ/CPF e endereço obrigatórios
 *    (E0204/E0237);
 *  - Tomador não pode ser igual ao prestador (E0202).
 */
final class Tomador
{
    private function __construct(
        public readonly ?string $cnpj,
        public readonly ?string $cpf,
        public readonly ?string $nif,
        public readonly string $nome,
        public readonly ?string $inscricaoMunicipal = null,
        public readonly ?Endereco $endereco = null,
        public readonly ?string $telefone = null,
        public readonly ?string $email = null,
    ) {
        if ($this->cnpj === null && $this->cpf === null && $this->nif === null) {
            throw new ValidationException('Tomador precisa de CNPJ, CPF ou NIF.');
        }
        if (trim($this->nome) === '') {
            throw new ValidationException('Nome do tomador é obrigatório (xNome).');
        }
        if ($this->cnpj !== null && $this->endereco === null) {
            throw new ValidationException(
                'Tomador pessoa jurídica (CNPJ) exige endereço nacional completo (regra E0235 do Anexo I).'
            );
        }
        if ($this->telefone !== null) {
            $digitos = strlen(Formato::somenteDigitos($this->telefone));
            if ($digitos < 6 || $digitos > 20) {
                throw new ValidationException(
                    "Telefone do tomador deve ter de 6 a 20 dígitos (pattern do layout), recebido: '{$this->telefone}'."
                );
            }
        }
    }

    public static function pessoaJuridica(
        string $cnpj,
        string $razaoSocial,
        ?Endereco $endereco,
        ?string $inscricaoMunicipal = null,
        ?string $telefone = null,
        ?string $email = null,
    ): self {
        $cnpj = Formato::somenteDigitos($cnpj);
        if (strlen($cnpj) !== 14) {
            throw new ValidationException("CNPJ do tomador deve ter 14 dígitos, recebido: '{$cnpj}'.");
        }

        return new self(
            cnpj: $cnpj,
            cpf: null,
            nif: null,
            nome: $razaoSocial,
            inscricaoMunicipal: $inscricaoMunicipal,
            endereco: $endereco,
            telefone: $telefone,
            email: $email,
        );
    }

    public static function pessoaFisica(
        string $cpf,
        string $nome,
        ?Endereco $endereco = null,
        ?string $telefone = null,
        ?string $email = null,
    ): self {
        $cpf = Formato::somenteDigitos($cpf);
        if (strlen($cpf) !== 11) {
            throw new ValidationException("CPF do tomador deve ter 11 dígitos, recebido: '{$cpf}'.");
        }

        return new self(
            cnpj: null,
            cpf: $cpf,
            nif: null,
            nome: $nome,
            endereco: $endereco,
            telefone: $telefone,
            email: $email,
        );
    }

    public static function estrangeiro(string $nif, string $nome): self
    {
        return new self(cnpj: null, cpf: null, nif: $nif, nome: $nome);
    }
}
