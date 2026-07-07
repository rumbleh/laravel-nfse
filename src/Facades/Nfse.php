<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Facades;

use Illuminate\Support\Facades\Facade;
use Rumbleh\Nfse\NfseManager;

/**
 * @method static \Rumbleh\Nfse\Dps\DpsBuilder dps()
 * @method static \Rumbleh\Nfse\Resultados\EmissaoResultado emitir(\Rumbleh\Nfse\Dps\Dps|\Rumbleh\Nfse\Dps\DpsBuilder $dps)
 * @method static string assinarDps(\Rumbleh\Nfse\Dps\Dps $dps)
 * @method static string consultarNfse(string $chaveAcesso)
 * @method static ?string consultarChavePorNumero(int|string $numero, int|string|null $serie = null)
 * @method static bool numeroJaEmitido(int|string $numero, int|string|null $serie = null)
 * @method static \Rumbleh\Nfse\Resultados\EventoResultado cancelar(string $chaveAcesso, string $justificativa, int $codigoMotivo = 1)
 * @method static array consultarEventos(string $chaveAcesso, ?string $tipoEvento = null, ?int $numSeqEvento = null)
 * @method static string danfse(string $chaveAcesso)
 * @method static \Rumbleh\Nfse\Http\AdnClient parametros()
 * @method static \Rumbleh\Nfse\Http\SefinClient sefin()
 * @method static \Rumbleh\Nfse\Http\AdnClient adn()
 * @method static \Rumbleh\Nfse\Certificate\Certificate certificado()
 * @method static \Rumbleh\Nfse\Support\Ambiente ambiente()
 * @method static \Rumbleh\Nfse\Dps\Prestador prestador()
 * @method static string montarIdDps(int|string $numero, int|string|null $serie = null)
 * @method static \Rumbleh\Nfse\NfseManager comConfig(array $overrides)
 * @method static string serie()
 *
 * @see NfseManager
 */
class Nfse extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return NfseManager::class;
    }
}
