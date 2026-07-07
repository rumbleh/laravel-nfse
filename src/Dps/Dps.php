<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Dps;

use Rumbleh\Nfse\Exceptions\ValidationException;
use Rumbleh\Nfse\Support\Ambiente;
use Rumbleh\Nfse\Support\Formato;

/**
 * DPS — Declaração de Prestação de Serviços (layout nacional v1.01).
 *
 * Agregado imutável com todos os dados da declaração. A serialização XML
 * segue a ordem exata dos elementos do XSD oficial
 * (NFSe-ESQUEMAS_XSD-v1.01-20260209).
 */
final class Dps
{
    public const VERSAO_LAYOUT = '1.01';

    public const NAMESPACE = 'http://www.sped.fazenda.gov.br/nfse';

    public function __construct(
        public readonly Ambiente $ambiente,
        public readonly Prestador $prestador,
        public readonly Servico $servico,
        public readonly Valores $valores,
        public readonly string $serie,
        public readonly string $numero,
        public readonly \DateTimeImmutable $dataEmissao,
        public readonly \DateTimeImmutable $competencia,
        public readonly string $verAplic,
        public readonly ?Tomador $tomador = null,
        public readonly ?array $substituicao = null,
        public readonly ?array $ibscbs = null,
    ) {
        $serieDigitos = Formato::somenteDigitos($this->serie);
        if ($serieDigitos === '' || strlen($serieDigitos) > 5) {
            throw new ValidationException("Série da DPS deve ter de 1 a 5 dígitos: '{$this->serie}'.");
        }
        $serieNum = (int) $serieDigitos;
        if ($serieNum < 1 || $serieNum > 49999) {
            throw new ValidationException(
                'Série para emissão via API (aplicativo próprio) deve estar entre 1 e 49999 (regra E0010; faixas 50000+ são reservadas aos emissores nacionais Web/Móvel).'
            );
        }

        $numeroDigitos = Formato::somenteDigitos($this->numero);
        if ($numeroDigitos === '' || strlen($numeroDigitos) > 15 || (int) $numeroDigitos < 1) {
            throw new ValidationException("Número da DPS deve ser um inteiro de 1 a 15 dígitos: '{$this->numero}'.");
        }

        if ($this->verAplic === '' || strlen($this->verAplic) > 20) {
            throw new ValidationException('verAplic deve ter de 1 a 20 caracteres.');
        }

        if ($this->competencia->setTime(0, 0) > $this->dataEmissao->setTime(23, 59, 59)) {
            throw new ValidationException('Competência (dCompet) não pode ser posterior à data de emissão (regra E0015).');
        }
    }

    /** Série normalizada, sem zeros à esquerda (elemento serie, pattern ^0{0,4}\d{1,5}$). */
    public function serieNormalizada(): string
    {
        return (string) (int) Formato::somenteDigitos($this->serie);
    }

    /** Número normalizado, sem zeros à esquerda (elemento nDPS, pattern [1-9][0-9]{0,14}). */
    public function numeroNormalizado(): string
    {
        return (string) (int) Formato::somenteDigitos($this->numero);
    }

    /**
     * Identificador da DPS (atributo Id do infDPS) — 45 posições:
     * "DPS" + Cód.Mun (7) + Tipo Inscrição (1: 1=CPF, 2=CNPJ) +
     * Inscrição Federal (14, CPF completado com 000 à esquerda) +
     * Série (5, zeros à esquerda) + Número (15, zeros à esquerda).
     *
     * Regra E0004 do Anexo I; pattern XSD: DPS[0-9]{42}.
     */
    public function id(): string
    {
        return 'DPS'
            . $this->prestador->codigoMunicipio
            . $this->prestador->tipoInscricao()
            . $this->prestador->inscricaoFederal()
            . Formato::zeros($this->serieNormalizada(), 5)
            . Formato::zeros($this->numeroNormalizado(), 15);
    }

    /**
     * Gera o XML da DPS (sem assinatura), pronto para ser assinado.
     */
    public function toDomDocument(): \DOMDocument
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false;
        $doc->formatOutput = false;

        $dps = $doc->createElementNS(self::NAMESPACE, 'DPS');
        $dps->setAttribute('versao', self::VERSAO_LAYOUT);
        $doc->appendChild($dps);

        $inf = $this->el($doc, 'infDPS');
        $inf->setAttribute('Id', $this->id());
        $dps->appendChild($inf);

        $this->add($doc, $inf, 'tpAmb', (string) $this->ambiente->value);
        $this->add($doc, $inf, 'dhEmi', Formato::dataHora($this->dataEmissao));
        $this->add($doc, $inf, 'verAplic', Formato::textoLatin1($this->verAplic, 20));
        $this->add($doc, $inf, 'serie', $this->serieNormalizada());
        $this->add($doc, $inf, 'nDPS', $this->numeroNormalizado());
        $this->add($doc, $inf, 'dCompet', Formato::data($this->competencia));
        $this->add($doc, $inf, 'tpEmit', '1'); // apenas prestador pode emitir (regra E9996)
        $this->add($doc, $inf, 'cLocEmi', $this->prestador->codigoMunicipio);

        if ($this->substituicao !== null) {
            $subst = $this->el($doc, 'subst');
            $inf->appendChild($subst);
            $this->add($doc, $subst, 'chSubstda', $this->substituicao['chSubstda']);
            $this->add($doc, $subst, 'cMotivo', $this->substituicao['cMotivo']);
            if (!empty($this->substituicao['xMotivo'])) {
                $this->add($doc, $subst, 'xMotivo', Formato::textoLatin1($this->substituicao['xMotivo'], 255));
            }
        }

        $this->appendPrestador($doc, $inf);

        if ($this->tomador !== null) {
            $this->appendTomador($doc, $inf, $this->tomador);
        }

        $this->appendServico($doc, $inf);
        $this->appendValores($doc, $inf);

        if ($this->ibscbs !== null) {
            $this->appendArvore($doc, $inf, 'IBSCBS', $this->ibscbs);
        }

        return $doc;
    }

    public function toXml(): string
    {
        return $this->toDomDocument()->saveXML();
    }

    private function appendPrestador(\DOMDocument $doc, \DOMElement $inf): void
    {
        $prest = $this->el($doc, 'prest');
        $inf->appendChild($prest);

        if ($this->prestador->cnpj !== null) {
            $this->add($doc, $prest, 'CNPJ', $this->prestador->cnpj);
        } else {
            $this->add($doc, $prest, 'CPF', (string) $this->prestador->cpf);
        }

        if ($this->prestador->inscricaoMunicipal !== null) {
            $this->add($doc, $prest, 'IM', $this->prestador->inscricaoMunicipal);
        }

        $regTrib = $this->el($doc, 'regTrib');
        $prest->appendChild($regTrib);
        $this->add($doc, $regTrib, 'opSimpNac', (string) $this->prestador->opSimpNac);
        if ($this->prestador->regApTribSN !== null) {
            $this->add($doc, $regTrib, 'regApTribSN', (string) $this->prestador->regApTribSN);
        }
        $this->add($doc, $regTrib, 'regEspTrib', (string) $this->prestador->regEspTrib);
    }

    private function appendTomador(\DOMDocument $doc, \DOMElement $inf, Tomador $tomador): void
    {
        $toma = $this->el($doc, 'toma');
        $inf->appendChild($toma);

        if ($tomador->cnpj !== null) {
            $this->add($doc, $toma, 'CNPJ', $tomador->cnpj);
        } elseif ($tomador->cpf !== null) {
            $this->add($doc, $toma, 'CPF', $tomador->cpf);
        } else {
            $this->add($doc, $toma, 'NIF', (string) $tomador->nif);
        }

        if ($tomador->inscricaoMunicipal !== null) {
            $this->add($doc, $toma, 'IM', $tomador->inscricaoMunicipal);
        }

        $this->add($doc, $toma, 'xNome', Formato::texto($tomador->nome, 300));

        if ($tomador->endereco !== null) {
            $e = $tomador->endereco->toArray();
            $end = $this->el($doc, 'end');
            $toma->appendChild($end);

            $endNac = $this->el($doc, 'endNac');
            $end->appendChild($endNac);
            $this->add($doc, $endNac, 'cMun', $e['cMun']);
            $this->add($doc, $endNac, 'CEP', $e['CEP']);

            $this->add($doc, $end, 'xLgr', $e['xLgr']);
            $this->add($doc, $end, 'nro', $e['nro']);
            if ($e['xCpl'] !== null) {
                $this->add($doc, $end, 'xCpl', $e['xCpl']);
            }
            $this->add($doc, $end, 'xBairro', $e['xBairro']);
        }

        if ($tomador->telefone !== null) {
            $this->add($doc, $toma, 'fone', Formato::somenteDigitos($tomador->telefone));
        }
        if ($tomador->email !== null) {
            $this->add($doc, $toma, 'email', Formato::textoLatin1($tomador->email, 80));
        }
    }

    private function appendServico(\DOMDocument $doc, \DOMElement $inf): void
    {
        $serv = $this->el($doc, 'serv');
        $inf->appendChild($serv);

        $locPrest = $this->el($doc, 'locPrest');
        $serv->appendChild($locPrest);
        if ($this->servico->localPrestacao !== null) {
            $this->add($doc, $locPrest, 'cLocPrestacao', Formato::somenteDigitos($this->servico->localPrestacao));
        } else {
            $this->add($doc, $locPrest, 'cPaisPrestacao', strtoupper((string) $this->servico->paisPrestacao));
        }

        $cServ = $this->el($doc, 'cServ');
        $serv->appendChild($cServ);
        $this->add($doc, $cServ, 'cTribNac', Formato::somenteDigitos($this->servico->codigoTributacaoNacional));
        if ($this->servico->codigoTributacaoMunicipal !== null) {
            $this->add($doc, $cServ, 'cTribMun', Formato::somenteDigitos($this->servico->codigoTributacaoMunicipal));
        }
        $this->add($doc, $cServ, 'xDescServ', Formato::texto($this->servico->descricao, 2000));
        if ($this->servico->codigoNbs !== null) {
            $this->add($doc, $cServ, 'cNBS', Formato::somenteDigitos($this->servico->codigoNbs));
        }
        if ($this->servico->codigoInternoContribuinte !== null) {
            $this->add($doc, $cServ, 'cIntContrib', Formato::texto($this->servico->codigoInternoContribuinte, 20));
        }

        if ($this->servico->informacoesComplementares !== null) {
            $infoCompl = $this->el($doc, 'infoCompl');
            $serv->appendChild($infoCompl);
            $this->add($doc, $infoCompl, 'xInfComp', Formato::textoLatin1($this->servico->informacoesComplementares, 2000));
        }
    }

    private function appendValores(\DOMDocument $doc, \DOMElement $inf): void
    {
        $v = $this->valores;
        $valores = $this->el($doc, 'valores');
        $inf->appendChild($valores);

        $vServPrest = $this->el($doc, 'vServPrest');
        $valores->appendChild($vServPrest);
        if ($v->valorRecebidoIntermediario !== null) {
            $this->add($doc, $vServPrest, 'vReceb', Formato::decimal($v->valorRecebidoIntermediario));
        }
        $this->add($doc, $vServPrest, 'vServ', Formato::decimal($v->valorServico));

        if ($v->descontoIncondicionado !== null || $v->descontoCondicionado !== null) {
            $desc = $this->el($doc, 'vDescCondIncond');
            $valores->appendChild($desc);
            if ($v->descontoIncondicionado !== null) {
                $this->add($doc, $desc, 'vDescIncond', Formato::decimal($v->descontoIncondicionado));
            }
            if ($v->descontoCondicionado !== null) {
                $this->add($doc, $desc, 'vDescCond', Formato::decimal($v->descontoCondicionado));
            }
        }

        $trib = $this->el($doc, 'trib');
        $valores->appendChild($trib);

        $tribMun = $this->el($doc, 'tribMun');
        $trib->appendChild($tribMun);
        $this->add($doc, $tribMun, 'tribISSQN', (string) $v->tribISSQN);
        if ($v->tipoImunidade !== null) {
            $this->add($doc, $tribMun, 'tpImunidade', (string) $v->tipoImunidade);
        }
        $this->add($doc, $tribMun, 'tpRetISSQN', (string) $v->tpRetISSQN);
        if ($v->aliquota !== null) {
            $this->add($doc, $tribMun, 'pAliq', Formato::decimal($v->aliquota));
        }

        $temTribFed = $v->pisCofins !== null || $v->retencaoCP !== null
            || $v->retencaoIRRF !== null || $v->retencaoCSLL !== null;
        if ($temTribFed) {
            $tribFed = $this->el($doc, 'tribFed');
            $trib->appendChild($tribFed);
            if ($v->pisCofins !== null) {
                $pc = $this->el($doc, 'piscofins');
                $tribFed->appendChild($pc);
                $this->add($doc, $pc, 'CST', str_pad((string) $v->pisCofins['CST'], 2, '0', STR_PAD_LEFT));
                foreach (['vBCPisCofins', 'pAliqPis', 'pAliqCofins', 'vPis', 'vCofins'] as $campo) {
                    if (isset($v->pisCofins[$campo])) {
                        $this->add($doc, $pc, $campo, Formato::decimal($v->pisCofins[$campo]));
                    }
                }
                $this->add($doc, $pc, 'tpRetPisCofins', (string) ($v->pisCofins['tpRetPisCofins'] ?? 2));
            }
            if ($v->retencaoCP !== null) {
                $this->add($doc, $tribFed, 'vRetCP', Formato::decimal($v->retencaoCP));
            }
            if ($v->retencaoIRRF !== null) {
                $this->add($doc, $tribFed, 'vRetIRRF', Formato::decimal($v->retencaoIRRF));
            }
            if ($v->retencaoCSLL !== null) {
                $this->add($doc, $tribFed, 'vRetCSLL', Formato::decimal($v->retencaoCSLL));
            }
        }

        $totTrib = $this->el($doc, 'totTrib');
        $trib->appendChild($totTrib);
        $tot = $v->totalTributos;
        if ($tot === null) {
            // 0 = valor total aproximado dos tributos não informado
            $this->add($doc, $totTrib, 'indTotTrib', '0');
        } elseif (isset($tot['vTotTribFed'])) {
            $vTotTrib = $this->el($doc, 'vTotTrib');
            $totTrib->appendChild($vTotTrib);
            $this->add($doc, $vTotTrib, 'vTotTribFed', Formato::decimal($tot['vTotTribFed']));
            $this->add($doc, $vTotTrib, 'vTotTribEst', Formato::decimal($tot['vTotTribEst'] ?? 0));
            $this->add($doc, $vTotTrib, 'vTotTribMun', Formato::decimal($tot['vTotTribMun'] ?? 0));
        } elseif (isset($tot['pTotTribFed'])) {
            $pTotTrib = $this->el($doc, 'pTotTrib');
            $totTrib->appendChild($pTotTrib);
            $this->add($doc, $pTotTrib, 'pTotTribFed', Formato::decimal($tot['pTotTribFed']));
            $this->add($doc, $pTotTrib, 'pTotTribEst', Formato::decimal($tot['pTotTribEst'] ?? 0));
            $this->add($doc, $pTotTrib, 'pTotTribMun', Formato::decimal($tot['pTotTribMun'] ?? 0));
        } elseif (isset($tot['pTotTribSN'])) {
            $this->add($doc, $totTrib, 'pTotTribSN', Formato::decimal($tot['pTotTribSN']));
        } else {
            $this->add($doc, $totTrib, 'indTotTrib', '0');
        }
    }

    /**
     * Monta subárvore genérica a partir de array aninhado (usado no grupo IBSCBS).
     *
     * Listas (arrays sequenciais) representam elementos repetidos com o nome
     * da chave pai — ex.: ['gRefNFSe' => ['refNFSe' => [$chave1, $chave2]]]
     * gera <gRefNFSe><refNFSe>...</refNFSe><refNFSe>...</refNFSe></gRefNFSe>.
     */
    private function appendArvore(\DOMDocument $doc, \DOMElement $pai, string $nome, array $dados): void
    {
        $el = $this->el($doc, $nome);
        $pai->appendChild($el);
        foreach ($dados as $chave => $valor) {
            if (is_array($valor) && array_is_list($valor)) {
                foreach ($valor as $item) {
                    if (is_array($item)) {
                        $this->appendArvore($doc, $el, (string) $chave, $item);
                    } else {
                        $this->add($doc, $el, (string) $chave, (string) $item);
                    }
                }
            } elseif (is_array($valor)) {
                $this->appendArvore($doc, $el, (string) $chave, $valor);
            } else {
                $this->add($doc, $el, (string) $chave, (string) $valor);
            }
        }
    }

    private function el(\DOMDocument $doc, string $nome): \DOMElement
    {
        return $doc->createElementNS(self::NAMESPACE, $nome);
    }

    private function add(\DOMDocument $doc, \DOMElement $pai, string $nome, string $valor): \DOMElement
    {
        $el = $this->el($doc, $nome);
        $el->appendChild($doc->createTextNode($valor));
        $pai->appendChild($el);

        return $el;
    }
}
