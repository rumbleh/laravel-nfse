<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Dps;

use Rumbleh\Nfse\Exceptions\ValidationException;

/**
 * Valores e tributação (grupo valores da DPS v1.01).
 *
 * Sobre a alíquota (pAliq) — regras do Anexo I:
 *  - Município de incidência CONVENIADO ativo → NÃO informe pAliq: o sistema
 *    aplica a alíquota parametrizada pelo município (informar gera E0617/E0635);
 *  - Município de incidência NÃO conveniado → pAliq é OBRIGATÓRIA (E0619/E0640),
 *    limitada a 5% (E0595);
 *  - MEI nunca informa alíquota (E0600);
 *  - Optante SN com apuração no regime (regApTribSN=1) só informa pAliq quando
 *    houver retenção (E0621/E0625, mínimo 1,8%).
 * Consulte a alíquota parametrizada via Nfse::parametros()->consultarAliquota(...).
 */
final class Valores
{
    public const ISSQN_TRIBUTAVEL = 1;
    public const ISSQN_IMUNIDADE = 2;
    public const ISSQN_EXPORTACAO = 3;
    public const ISSQN_NAO_INCIDENCIA = 4;

    public const RETENCAO_NAO_RETIDO = 1;
    public const RETENCAO_PELO_TOMADOR = 2;
    public const RETENCAO_PELO_INTERMEDIARIO = 3;

    public function __construct(
        public readonly float $valorServico,
        public readonly int $tribISSQN = self::ISSQN_TRIBUTAVEL,
        public readonly int $tpRetISSQN = self::RETENCAO_NAO_RETIDO,
        public readonly ?float $aliquota = null,
        public readonly ?int $tipoImunidade = null,
        public readonly ?float $descontoIncondicionado = null,
        public readonly ?float $descontoCondicionado = null,
        public readonly ?float $valorRecebidoIntermediario = null,
        public readonly ?float $retencaoCP = null,
        public readonly ?float $retencaoIRRF = null,
        public readonly ?float $retencaoCSLL = null,
        public readonly ?array $pisCofins = null,
        public readonly ?array $totalTributos = null,
    ) {
        if ($this->valorServico <= 0) {
            throw new ValidationException('Valor do serviço (vServ) deve ser maior que zero.');
        }
        if ($this->valorServico >= 1e15) {
            throw new ValidationException('Valor do serviço (vServ) excede o limite de 15 dígitos inteiros (tipo TSDec15V2 do layout).');
        }
        foreach ([
            'vDescIncond (descontoIncondicionado)' => $this->descontoIncondicionado,
            'vDescCond (descontoCondicionado)' => $this->descontoCondicionado,
            'vReceb (valorRecebidoIntermediario)' => $this->valorRecebidoIntermediario,
            'vRetCP (retencaoCP)' => $this->retencaoCP,
            'vRetIRRF (retencaoIRRF)' => $this->retencaoIRRF,
            'vRetCSLL (retencaoCSLL)' => $this->retencaoCSLL,
        ] as $campo => $valor) {
            if ($valor !== null && ($valor < 0 || $valor >= 1e15)) {
                throw new ValidationException("{$campo} deve ser maior ou igual a zero e menor que 10^15 (tipo TSDec15V2 do layout).");
            }
        }
        if ($this->pisCofins !== null) {
            $cst = str_pad((string) ($this->pisCofins['CST'] ?? ''), 2, '0', STR_PAD_LEFT);
            if (!preg_match('/^\d{2}$/', $cst)) {
                throw new ValidationException(
                    "CST do PIS/COFINS inválido: '" . (string) ($this->pisCofins['CST'] ?? '(ausente)')
                    . "'. Use um código de 2 dígitos do layout (ex.: '00', '01', '08', '49', '99')."
                );
            }
            foreach (['vBCPisCofins', 'vPis', 'vCofins'] as $campo) {
                $valor = $this->pisCofins[$campo] ?? null;
                if ($valor !== null && ((float) $valor < 0 || (float) $valor >= 1e15)) {
                    throw new ValidationException("piscofins.{$campo} deve ser maior ou igual a zero e menor que 10^15 (TSDec15V2).");
                }
            }
        }
        if ($this->totalTributos !== null) {
            foreach (['vTotTribFed', 'vTotTribEst', 'vTotTribMun'] as $campo) {
                $valor = $this->totalTributos[$campo] ?? null;
                if ($valor !== null && ((float) $valor < 0 || (float) $valor >= 1e15)) {
                    throw new ValidationException("totalTributos.{$campo} deve ser maior ou igual a zero e menor que 10^15 (TSDec15V2).");
                }
            }
        }
        if (!in_array($this->tribISSQN, [1, 2, 3, 4], true)) {
            throw new ValidationException('tribISSQN inválido: use 1 (tributável), 2 (imunidade), 3 (exportação) ou 4 (não incidência).');
        }
        if (!in_array($this->tpRetISSQN, [1, 2, 3], true)) {
            throw new ValidationException('tpRetISSQN inválido: use 1 (não retido), 2 (retido pelo tomador) ou 3 (retido pelo intermediário).');
        }
        if ($this->aliquota !== null) {
            if ($this->aliquota < 0 || $this->aliquota > 5) {
                throw new ValidationException('Alíquota do ISSQN deve estar entre 0 e 5% (regra E0595).');
            }
            if ($this->tribISSQN !== self::ISSQN_TRIBUTAVEL) {
                throw new ValidationException('Alíquota não pode ser informada para imunidade/exportação/não incidência (regra E0602).');
            }
        }
        if ($this->tribISSQN === self::ISSQN_IMUNIDADE && $this->tipoImunidade === null) {
            throw new ValidationException('Informe o tipo de imunidade (tpImunidade 0–5) quando tribISSQN = 2.');
        }
        if ($this->tribISSQN !== self::ISSQN_TRIBUTAVEL && $this->tpRetISSQN !== self::RETENCAO_NAO_RETIDO) {
            throw new ValidationException('Retenção do ISSQN é proibida para operação não tributável (regra E0580).');
        }
    }

    /** Serviço tributável simples, sem retenções — o caso mais comum. */
    public static function simples(float $valorServico, ?float $aliquota = null): self
    {
        return new self(valorServico: $valorServico, aliquota: $aliquota);
    }

    /** ISS retido pelo tomador (exige tomador com CNPJ/CPF e endereço — E0204/E0237). */
    public static function comRetencaoPeloTomador(float $valorServico, ?float $aliquota = null): self
    {
        return new self(
            valorServico: $valorServico,
            tpRetISSQN: self::RETENCAO_PELO_TOMADOR,
            aliquota: $aliquota,
        );
    }
}
