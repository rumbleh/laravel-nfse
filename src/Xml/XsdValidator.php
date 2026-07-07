<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Xml;

use Rumbleh\Nfse\Exceptions\ValidationException;

/**
 * Validação local contra os XSDs oficiais v1.01 (NFSe-ESQUEMAS_XSD-v1.01-20260209),
 * distribuídos com o pacote em resources/xsd/1.01.
 *
 * Validar antes de enviar evita rejeições RNG6110/E1235 ("Falha Schema Xml")
 * e boa parte dos E999 genéricos.
 */
final class XsdValidator
{
    public function __construct(private readonly ?string $xsdPath = null)
    {
    }

    public function validateDps(string $xml): void
    {
        $this->validate($xml, 'DPS_v1.01.xsd');
    }

    public function validatePedRegEvento(string $xml): void
    {
        $this->validate($xml, 'pedRegEvento_v1.01.xsd');
    }

    public function validateNfse(string $xml): void
    {
        $this->validate($xml, 'NFSe_v1.01.xsd');
    }

    private function validate(string $xml, string $schemaFile): void
    {
        $schema = ($this->xsdPath ?? dirname(__DIR__, 2) . '/resources/xsd/1.01') . '/' . $schemaFile;
        if (!is_file($schema)) {
            throw new ValidationException("Schema XSD não encontrado: {$schema}");
        }

        $doc = new \DOMDocument();
        $doc->preserveWhiteSpace = true;

        libxml_use_internal_errors(true);
        libxml_clear_errors();

        if (!$doc->loadXML($xml)) {
            $erros = $this->coletarErros();
            throw new ValidationException('XML malformado: ' . implode('; ', $erros), $erros);
        }

        if (!$doc->schemaValidate($schema)) {
            $erros = $this->coletarErros();
            throw new ValidationException(
                "XML inválido contra o schema {$schemaFile} (equivale à rejeição RNG6110/E1235 do SEFIN): "
                . implode('; ', array_slice($erros, 0, 5)),
                $erros,
            );
        }

        libxml_use_internal_errors(false);
    }

    /** @return string[] */
    private function coletarErros(): array
    {
        $erros = [];
        foreach (libxml_get_errors() as $error) {
            $erros[] = sprintf('linha %d: %s', $error->line, trim($error->message));
        }
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        return $erros;
    }
}
