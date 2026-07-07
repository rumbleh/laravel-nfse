<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Support;

/**
 * Formatações e sanitizações usadas na montagem da DPS.
 */
final class Formato
{
    /** Remove tudo que não for dígito (CNPJ, CPF, CEP, telefone...). */
    public static function somenteDigitos(string $valor): string
    {
        return (string) preg_replace('/\D/', '', $valor);
    }

    /** Valor monetário/percentual no formato do layout: ponto decimal, 2 casas. */
    public static function decimal(float|int|string $valor, int $casas = 2): string
    {
        return number_format((float) $valor, $casas, '.', '');
    }

    /**
     * Data/hora no formato UTC exigido pelo layout (ex.: 2026-07-07T12:00:00Z)
     * ou com offset local (2026-07-07T09:00:00-03:00), conforme o campo.
     */
    public static function dataHora(\DateTimeInterface $dt): string
    {
        return $dt->format('Y-m-d\TH:i:sP');
    }

    /** Competência no formato AAAA-MM-DD. */
    public static function data(\DateTimeInterface $dt): string
    {
        return $dt->format('Y-m-d');
    }

    /** Normaliza texto: trim, colapsa espaços e remove caracteres de controle. */
    public static function texto(string $valor, int $max = 0): string
    {
        $limpo = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $valor));
        $limpo = (string) preg_replace('/\s+/u', ' ', $limpo);

        if ($max > 0 && mb_strlen($limpo) > $max) {
            $limpo = mb_substr($limpo, 0, $max);
        }

        return $limpo;
    }

    /**
     * Sanitiza texto para campos TSString do layout, cujo pattern só admite
     * U+0020–U+00FF: translitera pontuação tipográfica comum (travessões,
     * aspas curvas, reticências) e remove os demais caracteres fora de Latin-1.
     */
    public static function textoLatin1(string $valor, int $max = 0): string
    {
        $valor = strtr($valor, [
            "\u{2013}" => '-', "\u{2014}" => '-', "\u{2212}" => '-',
            "\u{2018}" => "'", "\u{2019}" => "'",
            "\u{201C}" => '"', "\u{201D}" => '"',
            "\u{2026}" => '...',
            "\u{00A0}" => ' ',
        ]);
        $valor = (string) preg_replace('/[^\x20-\x{00FF}]/u', '', $valor);

        return self::texto($valor, $max);
    }

    /** Preenche número à esquerda com zeros (série, número da DPS...). */
    public static function zeros(string|int $valor, int $tamanho): string
    {
        return str_pad(self::somenteDigitos((string) $valor), $tamanho, '0', STR_PAD_LEFT);
    }
}
