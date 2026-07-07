<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Dps;

use Rumbleh\Nfse\Exceptions\ValidationException;
use Rumbleh\Nfse\Support\Formato;

/**
 * Prestador do serviço / emitente da DPS (grupo prest + cLocEmi).
 *
 * O layout NÃO aceita razão social/endereço do prestador na emissão própria —
 * esses dados vêm dos cadastros CNPJ (RFB) e CNC. O município emissor
 * (codigoMunicipio → cLocEmi) deve ser o do estabelecimento no cadastro
 * CNPJ da RFB, ou possuir registro no CNC (regra E0084).
 *
 * inscricaoMunicipal: informe SOMENTE se o município mantém seu registro no
 * CNC (E0116); caso contrário, omita (E0120).
 */
final class Prestador
{
    public function __construct(
        public readonly ?string $cnpj,
        public readonly ?string $cpf,
        public readonly string $codigoMunicipio,
        public readonly int $opSimpNac = 1,
        public readonly int $regEspTrib = 0,
        public readonly ?int $regApTribSN = null,
        public readonly ?string $inscricaoMunicipal = null,
    ) {
        if (($this->cnpj === null) === ($this->cpf === null)) {
            throw new ValidationException('Prestador: informe CNPJ ou CPF (exatamente um).');
        }
        if ($this->cnpj !== null && strlen($this->cnpj) !== 14) {
            throw new ValidationException("CNPJ do prestador deve ter 14 dígitos: '{$this->cnpj}'.");
        }
        if ($this->cpf !== null && strlen($this->cpf) !== 11) {
            throw new ValidationException("CPF do prestador deve ter 11 dígitos: '{$this->cpf}'.");
        }
        if (strlen($this->codigoMunicipio) !== 7) {
            throw new ValidationException("Código IBGE do município do prestador deve ter 7 dígitos: '{$this->codigoMunicipio}'.");
        }
        if (!in_array($this->opSimpNac, [1, 2, 3], true)) {
            throw new ValidationException('opSimpNac inválido: 1 (não optante), 2 (MEI) ou 3 (ME/EPP optante).');
        }
        if (!in_array($this->regEspTrib, [0, 1, 2, 3, 4, 5, 6, 9], true)) {
            throw new ValidationException('regEspTrib inválido (0–6 ou 9).');
        }
        if ($this->opSimpNac === 3 && !in_array($this->regApTribSN, [1, 2, 3], true)) {
            throw new ValidationException('Optante ME/EPP (opSimpNac=3) exige regApTribSN: 1, 2 ou 3.');
        }
        if ($this->opSimpNac !== 3 && $this->regApTribSN !== null) {
            throw new ValidationException('regApTribSN só pode ser informado para optante ME/EPP (regra E0162).');
        }
    }

    /** @param array<string, mixed> $config Bloco 'prestador' do config/nfse.php */
    public static function fromConfig(array $config): self
    {
        $cnpj = isset($config['cnpj']) && $config['cnpj'] !== null && $config['cnpj'] !== ''
            ? Formato::somenteDigitos((string) $config['cnpj'])
            : null;
        $cpf = isset($config['cpf']) && $config['cpf'] !== null && $config['cpf'] !== ''
            ? Formato::somenteDigitos((string) $config['cpf'])
            : null;
        $im = isset($config['inscricao_municipal']) && $config['inscricao_municipal'] !== null && $config['inscricao_municipal'] !== ''
            ? (string) $config['inscricao_municipal']
            : null;

        return new self(
            cnpj: $cnpj,
            cpf: $cpf,
            codigoMunicipio: Formato::somenteDigitos((string) ($config['codigo_municipio'] ?? '')),
            opSimpNac: (int) ($config['op_simples_nacional'] ?? 1),
            regEspTrib: (int) ($config['regime_especial'] ?? 0),
            regApTribSN: isset($config['regime_apuracao_sn'])
                && $config['regime_apuracao_sn'] !== null
                && $config['regime_apuracao_sn'] !== ''
                ? (int) $config['regime_apuracao_sn']
                : null,
            inscricaoMunicipal: $im,
        );
    }

    /** Inscrição federal do emitente, como usada no Id da DPS. */
    public function inscricaoFederal(): string
    {
        return $this->cnpj ?? str_pad((string) $this->cpf, 14, '0', STR_PAD_LEFT);
    }

    /** Tipo de inscrição federal para o Id da DPS: 1 = CPF, 2 = CNPJ. */
    public function tipoInscricao(): int
    {
        return $this->cnpj !== null ? 2 : 1;
    }
}
