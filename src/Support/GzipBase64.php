<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Support;

use Rumbleh\Nfse\Exceptions\NfseException;

/**
 * Codificação exigida pela API do Sistema Nacional NFS-e:
 * o XML trafega comprimido com GZip e codificado em Base64.
 */
final class GzipBase64
{
    public static function encode(string $xml): string
    {
        $gz = gzencode($xml, 9);
        if ($gz === false) {
            throw new NfseException('Falha ao comprimir XML com gzip.');
        }

        return base64_encode($gz);
    }

    public static function decode(string $payload): string
    {
        $bin = base64_decode($payload, true);
        if ($bin === false) {
            throw new NfseException('Payload não é Base64 válido.');
        }

        $xml = @gzdecode($bin);
        if ($xml === false) {
            if (str_starts_with($bin, "\x1f\x8b")) {
                throw new NfseException('Payload gzip corrompido ou truncado.');
            }

            // Alguns retornos podem vir sem compressão.
            return $bin;
        }

        return $xml;
    }
}
