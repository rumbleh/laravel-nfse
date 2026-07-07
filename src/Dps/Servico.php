<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Dps;

use Rumbleh\Nfse\Exceptions\ValidationException;
use Rumbleh\Nfse\Support\Formato;

/**
 * Serviço prestado (grupo serv do layout DPS v1.01).
 *
 * cTribNac: código de tributação nacional com 6 dígitos —
 * 2 do item + 2 do subitem (LC 116/2003) + 2 do desdobro nacional.
 * A lista oficial é o ANEXO B da documentação técnica (gov.br/nfse).
 *
 * localPrestacao: código IBGE (7 dígitos) do município onde o serviço foi
 * executado. Para serviços com incidência no local da prestação — caso do
 * frete municipal 160201 — este campo determina o município credor do ISSQN
 * (regra E1317).
 */
final class Servico
{
    /** Frete/transporte de carga municipal — LC 116 item 16.02. */
    public const FRETE_MUNICIPAL = '160201';

    /** Carga, descarga e arrumação de bens — LC 116 item 11.04. */
    public const CARGA_DESCARGA = '110402';

    /** Coleta/remessa/entrega de correspondências e objetos — LC 116 item 26.01. */
    public const COLETA_ENTREGA = '260101';

    public function __construct(
        public readonly string $codigoTributacaoNacional,
        public readonly string $descricao,
        public readonly ?string $localPrestacao = null,
        public readonly ?string $paisPrestacao = null,
        public readonly ?string $codigoTributacaoMunicipal = null,
        public readonly ?string $codigoNbs = null,
        public readonly ?string $codigoInternoContribuinte = null,
        public readonly ?string $informacoesComplementares = null,
    ) {
        $ctn = Formato::somenteDigitos($this->codigoTributacaoNacional);
        if (strlen($ctn) !== 6) {
            throw new ValidationException(
                "cTribNac deve ter 6 dígitos (item+subitem+desdobro, ex.: 160201), recebido: '{$this->codigoTributacaoNacional}'."
            );
        }
        if (trim($this->descricao) === '') {
            throw new ValidationException('Descrição do serviço (xDescServ) é obrigatória.');
        }
        if ($this->localPrestacao === null && $this->paisPrestacao === null) {
            throw new ValidationException(
                'Informe o local da prestação: código IBGE do município (localPrestacao) ou país (paisPrestacao).'
            );
        }
        if ($this->codigoNbs !== null && strlen(Formato::somenteDigitos($this->codigoNbs)) !== 9) {
            throw new ValidationException('cNBS deve ter 9 dígitos (NBS 2.0 sem pontuação).');
        }
        if ($this->codigoTributacaoMunicipal !== null
            && strlen(Formato::somenteDigitos($this->codigoTributacaoMunicipal)) !== 3) {
            throw new ValidationException(
                "cTribMun deve ter exatamente 3 dígitos (pattern do layout), recebido: '{$this->codigoTributacaoMunicipal}'. "
                . 'Só informe se o município de incidência exigir código próprio (regra E0314).'
            );
        }
        if ($this->codigoInternoContribuinte !== null
            && !preg_match('/^[a-zA-Z0-9]{1,20}$/', $this->codigoInternoContribuinte)) {
            throw new ValidationException(
                "cIntContrib deve conter apenas letras e números, de 1 a 20 caracteres, recebido: '{$this->codigoInternoContribuinte}'."
            );
        }
    }

    /**
     * Preset para frete/transporte de carga de natureza MUNICIPAL (cTribNac 160201).
     *
     * Atenção ao limite legal: apenas transporte iniciado e concluído dentro
     * do MESMO município é tributado por ISS e documentado por NFS-e.
     * Frete intermunicipal/interestadual é fato gerador de ICMS e exige
     * CT-e (modelo 57) — não use NFS-e nesse caso.
     *
     * @param string $municipioExecucao Código IBGE (7 dígitos) do município onde o transporte foi executado
     */
    public static function freteMunicipal(
        string $descricao,
        string $municipioExecucao,
        ?string $codigoNbs = null,
        ?string $codigoTributacaoMunicipal = null,
    ): self {
        return new self(
            codigoTributacaoNacional: self::FRETE_MUNICIPAL,
            descricao: $descricao,
            localPrestacao: $municipioExecucao,
            codigoTributacaoMunicipal: $codigoTributacaoMunicipal,
            codigoNbs: $codigoNbs,
        );
    }
}
