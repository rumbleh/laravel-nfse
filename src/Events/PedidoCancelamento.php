<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Events;

use Rumbleh\Nfse\Exceptions\ValidationException;
use Rumbleh\Nfse\Support\Ambiente;
use Rumbleh\Nfse\Support\Formato;

/**
 * Pedido de registro do evento de Cancelamento de NFS-e (e101101).
 *
 * XML pedRegEvento (layout v1.01, Anexo II):
 *   infPedReg Id = "PRE" + chave de acesso (50) + código do evento (6) = 59 chars
 *   e101101: xDesc fixo "Cancelamento de NFS-e", cMotivo (1|2|9),
 *            xMotivo (15–255 caracteres).
 *
 * Regras: só o emitente cancela (assinatura do certificado do autor —
 * E0812/E1989); prazo e demais restrições são parametrizados por município
 * (E0822/E0823/E0824); NFS-e já cancelada não aceita novos eventos (E0840).
 */
final class PedidoCancelamento
{
    public const VERSAO_LAYOUT = '1.01';

    public const NAMESPACE = 'http://www.sped.fazenda.gov.br/nfse';

    public const CODIGO_EVENTO = '101101';

    public const MOTIVO_ERRO_NA_EMISSAO = 1;
    public const MOTIVO_SERVICO_NAO_PRESTADO = 2;
    public const MOTIVO_OUTROS = 9;

    public function __construct(
        public readonly Ambiente $ambiente,
        public readonly string $chaveAcesso,
        public readonly string $justificativa,
        public readonly int $codigoMotivo,
        public readonly string $verAplic,
        public readonly ?string $cnpjAutor,
        public readonly ?string $cpfAutor,
        public readonly ?\DateTimeImmutable $dataHoraEvento = null,
    ) {
        if (!preg_match('/^\d{50}$/', $this->chaveAcesso)) {
            throw new ValidationException('Chave de acesso da NFS-e deve ter 50 dígitos.');
        }
        if (!in_array($this->codigoMotivo, [1, 2, 9], true)) {
            throw new ValidationException('cMotivo do cancelamento: 1 (erro na emissão), 2 (serviço não prestado) ou 9 (outros).');
        }
        $len = mb_strlen(trim($this->justificativa));
        if ($len < 15 || $len > 255) {
            throw new ValidationException("Justificativa do cancelamento (xMotivo) deve ter de 15 a 255 caracteres; recebida com {$len}.");
        }
        if (($this->cnpjAutor === null) === ($this->cpfAutor === null)) {
            throw new ValidationException('Informe CNPJ ou CPF do autor do evento (exatamente um).');
        }
    }

    /** Id do infPedReg: "PRE" + chave (50) + código do evento (6). */
    public function id(): string
    {
        return 'PRE' . $this->chaveAcesso . self::CODIGO_EVENTO;
    }

    public function toDomDocument(): \DOMDocument
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false;
        $doc->formatOutput = false;

        $root = $doc->createElementNS(self::NAMESPACE, 'pedRegEvento');
        $root->setAttribute('versao', self::VERSAO_LAYOUT);
        $doc->appendChild($root);

        $inf = $doc->createElementNS(self::NAMESPACE, 'infPedReg');
        $inf->setAttribute('Id', $this->id());
        $root->appendChild($inf);

        $this->add($doc, $inf, 'tpAmb', (string) $this->ambiente->value);
        $this->add($doc, $inf, 'verAplic', Formato::textoLatin1($this->verAplic, 20));
        $this->add($doc, $inf, 'dhEvento', Formato::dataHora($this->dataHoraEvento ?? new \DateTimeImmutable()));

        if ($this->cnpjAutor !== null) {
            $this->add($doc, $inf, 'CNPJAutor', Formato::somenteDigitos($this->cnpjAutor));
        } else {
            $this->add($doc, $inf, 'CPFAutor', Formato::somenteDigitos((string) $this->cpfAutor));
        }

        $this->add($doc, $inf, 'chNFSe', $this->chaveAcesso);

        $evento = $doc->createElementNS(self::NAMESPACE, 'e101101');
        $inf->appendChild($evento);
        $this->add($doc, $evento, 'xDesc', 'Cancelamento de NFS-e');
        $this->add($doc, $evento, 'cMotivo', (string) $this->codigoMotivo);
        $this->add($doc, $evento, 'xMotivo', Formato::textoLatin1($this->justificativa, 255));

        return $doc;
    }

    private function add(\DOMDocument $doc, \DOMElement $pai, string $nome, string $valor): void
    {
        $el = $doc->createElementNS(self::NAMESPACE, $nome);
        $el->appendChild($doc->createTextNode($valor));
        $pai->appendChild($el);
    }
}
