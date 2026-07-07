<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Console;

use Illuminate\Console\Command;
use Rumbleh\Nfse\Exceptions\NfseException;
use Rumbleh\Nfse\NfseManager;

class ConsultarCommand extends Command
{
    protected $signature = 'nfse:consultar
        {chave? : Chave de acesso da NFS-e (50 dígitos)}
        {--numero= : Consultar pela DPS: número}
        {--serie= : Consultar pela DPS: série (default: config)}
        {--salvar-xml= : Caminho para salvar o XML retornado}';

    protected $description = 'Consulta uma NFS-e pela chave de acesso ou pelo número da DPS';

    public function handle(NfseManager $nfse): int
    {
        try {
            $chave = (string) ($this->argument('chave') ?? '');

            if ($chave === '' && $this->option('numero')) {
                $chaveEncontrada = $nfse->consultarChavePorNumero(
                    (string) $this->option('numero'),
                    $this->option('serie') ? (string) $this->option('serie') : null,
                );
                if ($chaveEncontrada === null) {
                    $this->warn('Nenhuma NFS-e emitida para essa DPS.');

                    return self::FAILURE;
                }
                $this->line('Chave de acesso: ' . $chaveEncontrada);
                $chave = $chaveEncontrada;
            }

            if ($chave === '') {
                $this->error('Informe a chave de acesso ou --numero=N.');

                return self::INVALID;
            }

            $xml = $nfse->consultarNfse($chave);
        } catch (NfseException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $salvarEm = $this->option('salvar-xml');
        if ($salvarEm) {
            file_put_contents((string) $salvarEm, $xml);
            $this->info("XML salvo em {$salvarEm}");
        } else {
            $this->line($xml);
        }

        return self::SUCCESS;
    }
}
