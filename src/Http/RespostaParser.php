<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Http;

use Psr\Http\Message\ResponseInterface;
use Rumbleh\Nfse\Exceptions\ApiException;

/**
 * Interpreta as respostas JSON do SEFIN Nacional/ADN de forma tolerante
 * a variações de caixa.
 *
 * A API mistura convenções na prática: envelope em camelCase minúsculo
 * ("tipoAmbiente", "erros"), itens de erro em PascalCase ("Codigo",
 * "Descricao"), respostas do ADN inteiramente em PascalCase, erro do POST
 * como array ("erros") e dos GETs como objeto ("erro"). O parser normaliza
 * tudo para lookup case-insensitive.
 */
final class RespostaParser
{
    /** @return array<string, mixed> */
    public static function json(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        if (trim($body) === '') {
            return [];
        }

        $data = json_decode($body, true);

        return is_array($data) ? $data : [];
    }

    /** Busca um campo por nome, ignorando caixa (idDps == idDPS == IdDps). */
    public static function campo(array $data, string $nome): mixed
    {
        foreach ($data as $chave => $valor) {
            if (strcasecmp((string) $chave, $nome) === 0) {
                return $valor;
            }
        }

        return null;
    }

    /**
     * Extrai a lista de erros de negócio de qualquer formato observado:
     * "erros" (array), "erro" (objeto OU array), "Erros" (PascalCase).
     *
     * @return array<int, array{codigo: ?string, descricao: ?string, complemento: ?string, mensagem: ?string}>
     */
    public static function erros(array $data): array
    {
        $brutos = self::campo($data, 'erros') ?? self::campo($data, 'erro') ?? [];
        if (!is_array($brutos)) {
            return [];
        }

        // "erro" pode vir como objeto único — normaliza para lista.
        if ($brutos !== [] && !array_is_list($brutos)) {
            $brutos = [$brutos];
        }

        $erros = [];
        foreach ($brutos as $item) {
            if (!is_array($item)) {
                continue;
            }
            $erros[] = [
                'codigo' => self::stringOuNull(self::campo($item, 'codigo')),
                'descricao' => self::stringOuNull(self::campo($item, 'descricao')),
                'complemento' => self::stringOuNull(self::campo($item, 'complemento')),
                'mensagem' => self::stringOuNull(self::campo($item, 'mensagem')),
            ];
        }

        return $erros;
    }

    /** @return array<int, array<string, mixed>> */
    public static function alertas(array $data): array
    {
        $alertas = self::campo($data, 'alertas') ?? [];

        return is_array($alertas) ? $alertas : [];
    }

    /**
     * Lança ApiException com os erros de negócio da resposta.
     */
    public static function lancarErro(ResponseInterface $response, string $contexto): never
    {
        $data = self::json($response);
        $erros = self::erros($data);

        $resumo = array_map(
            fn (array $e) => trim(sprintf(
                '%s %s %s',
                $e['codigo'] ?? '',
                $e['descricao'] ?? $e['mensagem'] ?? '',
                $e['complemento'] ?? '',
            )),
            $erros,
        );

        $mensagem = $resumo !== []
            ? implode(' | ', $resumo)
            : 'HTTP ' . $response->getStatusCode() . ' sem detalhe de erro no corpo.';

        throw new ApiException(
            "{$contexto}: {$mensagem}",
            httpStatus: $response->getStatusCode(),
            erros: $erros,
            rawBody: (string) $response->getBody(),
        );
    }

    /**
     * Normaliza o encoding do XML retornado para UTF-8.
     *
     * Histórico: até 13/03/2026 a consulta do SEFIN devolvia XML em
     * ISO-8859-1; depois passou a UTF-8. Detecta pela declaração XML.
     */
    public static function normalizarXml(string $xml): string
    {
        if (preg_match('/^<\?xml[^>]*encoding=["\']([^"\']+)["\']/i', $xml, $m)) {
            $encoding = strtoupper($m[1]);
            if ($encoding !== 'UTF-8') {
                $convertido = mb_convert_encoding($xml, 'UTF-8', $encoding);
                return preg_replace(
                    '/^(<\?xml[^>]*encoding=["\'])[^"\']+(["\'])/i',
                    '${1}UTF-8${2}',
                    $convertido,
                );
            }

            return $xml;
        }

        // Sem declaração: se não for UTF-8 válido, assume ISO-8859-1 (legado).
        if (!mb_check_encoding($xml, 'UTF-8')) {
            return mb_convert_encoding($xml, 'UTF-8', 'ISO-8859-1');
        }

        return $xml;
    }

    private static function stringOuNull(mixed $valor): ?string
    {
        return is_scalar($valor) ? (string) $valor : null;
    }
}
