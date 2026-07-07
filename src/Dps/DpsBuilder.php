<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Dps;

use Rumbleh\Nfse\Exceptions\ValidationException;
use Rumbleh\Nfse\Support\Ambiente;

/**
 * Builder fluente da DPS.
 *
 * ```php
 * $dps = Nfse::dps()
 *     ->numero(42)
 *     ->servicoFreteMunicipal('Frete de mudança dentro de São Paulo', '3550308')
 *     ->tomador(Tomador::pessoaFisica('12345678901', 'Fulano de Tal'))
 *     ->valor(350.00)
 *     ->build();
 * ```
 */
final class DpsBuilder
{
    private ?string $numero = null;

    private ?string $serie = null;

    private ?\DateTimeImmutable $dataEmissao = null;

    private ?\DateTimeImmutable $competencia = null;

    private ?Tomador $tomador = null;

    private ?Servico $servico = null;

    private ?Valores $valores = null;

    private ?float $valorSimples = null;

    private ?float $aliquotaSimples = null;

    private bool $issRetidoPeloTomador = false;

    private ?array $substituicao = null;

    private ?array $ibscbs = null;

    public function __construct(
        private readonly Ambiente $ambiente,
        private readonly Prestador $prestador,
        private readonly string $seriePadrao,
        private readonly string $verAplic,
    ) {
    }

    /** Número sequencial da DPS (único por série + município + inscrição). */
    public function numero(int|string $numero): self
    {
        $this->numero = (string) $numero;

        return $this;
    }

    /** Série da DPS (1–49999 para emissão via API). Default: config nfse.serie. */
    public function serie(int|string $serie): self
    {
        $this->serie = (string) $serie;

        return $this;
    }

    public function emitidaEm(\DateTimeInterface $dataEmissao): self
    {
        $this->dataEmissao = \DateTimeImmutable::createFromInterface($dataEmissao);

        return $this;
    }

    /** Data de competência = data do fato gerador (início da prestação). Default: data de emissão. */
    public function competencia(\DateTimeInterface $competencia): self
    {
        $this->competencia = \DateTimeImmutable::createFromInterface($competencia);

        return $this;
    }

    public function tomador(?Tomador $tomador): self
    {
        $this->tomador = $tomador;

        return $this;
    }

    public function servico(Servico $servico): self
    {
        $this->servico = $servico;

        return $this;
    }

    /**
     * Atalho para serviço de frete/transporte de carga MUNICIPAL (cTribNac 160201).
     *
     * O ISS incide no município onde o transporte é executado — informe-o em
     * $municipioExecucao (código IBGE, 7 dígitos). Frete que cruza município
     * é ICMS/CT-e e não pode ser emitido como NFS-e.
     */
    public function servicoFreteMunicipal(string $descricao, string $municipioExecucao, ?string $codigoNbs = null): self
    {
        $this->servico = Servico::freteMunicipal($descricao, $municipioExecucao, $codigoNbs);

        return $this;
    }

    /** Valores completos (controle total sobre tributação). */
    public function valores(Valores $valores): self
    {
        $this->valores = $valores;

        return $this;
    }

    /**
     * Atalho: serviço tributável com este valor.
     *
     * A alíquota só deve ser informada quando o município de incidência NÃO é
     * conveniado ao Sistema Nacional (senão o sistema aplica a parametrizada
     * e rejeita o envio com E0617). Consulte com Nfse::parametros().
     */
    public function valor(float $valorServico, ?float $aliquota = null): self
    {
        $this->valorSimples = $valorServico;
        $this->aliquotaSimples = $aliquota;

        return $this;
    }

    /** Marca o ISSQN como retido pelo tomador (exige tomador identificado com endereço). */
    public function issRetidoPeloTomador(bool $retido = true): self
    {
        $this->issRetidoPeloTomador = $retido;

        return $this;
    }

    /**
     * Emite esta DPS em SUBSTITUIÇÃO a uma NFS-e existente. A NFS-e anterior é
     * cancelada automaticamente pelo evento e105102 gerado pela SEFIN.
     *
     * @param string $chaveSubstituida Chave de acesso (50 dígitos) da NFS-e a substituir
     * @param string $codigoMotivo     01–05 ou 99 (ver Anexo II)
     */
    public function substituirNfse(string $chaveSubstituida, string $codigoMotivo = '99', ?string $motivo = null): self
    {
        if (!preg_match('/^\d{50}$/', $chaveSubstituida)) {
            throw new ValidationException('Chave da NFS-e substituída deve ter exatamente 50 dígitos.');
        }
        $codigoMotivo = str_pad($codigoMotivo, 2, '0', STR_PAD_LEFT);
        if (!in_array($codigoMotivo, ['01', '02', '03', '04', '05', '99'], true)) {
            throw new ValidationException('Código de motivo da substituição (cMotivo) deve ser 01, 02, 03, 04, 05 ou 99 (Anexo II do layout).');
        }
        if ($motivo !== null) {
            $len = mb_strlen($motivo);
            if ($len < 15 || $len > 255) {
                throw new ValidationException("Descrição do motivo da substituição (xMotivo) deve ter de 15 a 255 caracteres quando informada; recebida com {$len}.");
            }
        }
        $this->substituicao = [
            'chSubstda' => $chaveSubstituida,
            'cMotivo' => $codigoMotivo,
            'xMotivo' => $motivo,
        ];

        return $this;
    }

    /**
     * Grupo IBSCBS (Reforma Tributária) — facultativo no layout v1.01 em produção.
     * Passe a árvore de elementos na ordem do XSD, ex.:
     * ['finNFSe' => '0', 'cIndOp' => '...', 'indDest' => '0', 'valores' => ['trib' => ['gIBSCBS' => [...]]]]
     */
    public function ibscbs(array $grupo): self
    {
        $this->ibscbs = $grupo;

        return $this;
    }

    public function build(): Dps
    {
        if ($this->numero === null) {
            throw new ValidationException('Informe o número da DPS: ->numero(n). Ele deve ser sequencial e único por série (rejeição E0014 se repetido).');
        }
        if ($this->servico === null) {
            throw new ValidationException('Informe o serviço: ->servico(...) ou ->servicoFreteMunicipal(...).');
        }

        $valores = $this->valores;
        if ($valores === null) {
            if ($this->valorSimples === null) {
                throw new ValidationException('Informe os valores: ->valor(1000.00) ou ->valores(new Valores(...)).');
            }
            $valores = new Valores(
                valorServico: $this->valorSimples,
                tpRetISSQN: $this->issRetidoPeloTomador ? Valores::RETENCAO_PELO_TOMADOR : Valores::RETENCAO_NAO_RETIDO,
                aliquota: $this->aliquotaSimples,
            );
        }

        if ($valores->tpRetISSQN === Valores::RETENCAO_PELO_TOMADOR) {
            if ($this->tomador === null || ($this->tomador->cnpj === null && $this->tomador->cpf === null)) {
                throw new ValidationException('Retenção pelo tomador exige tomador identificado por CNPJ/CPF (regra E0204).');
            }
            if ($this->tomador->endereco === null) {
                throw new ValidationException('Retenção pelo tomador exige endereço nacional do tomador (regra E0237).');
            }
        }

        $dataEmissao = $this->dataEmissao ?? new \DateTimeImmutable();

        return new Dps(
            ambiente: $this->ambiente,
            prestador: $this->prestador,
            servico: $this->servico,
            valores: $valores,
            serie: $this->serie ?? $this->seriePadrao,
            numero: $this->numero,
            dataEmissao: $dataEmissao,
            competencia: $this->competencia ?? $dataEmissao,
            verAplic: $this->verAplic,
            tomador: $this->tomador,
            substituicao: $this->substituicao,
            ibscbs: $this->ibscbs,
        );
    }
}
