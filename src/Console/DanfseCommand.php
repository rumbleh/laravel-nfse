<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Console;

use Illuminate\Console\Command;
use Rumbleh\Nfse\Exceptions\NfseException;
use Rumbleh\Nfse\NfseManager;

class DanfseCommand extends Command
{
    protected $signature = 'nfse:danfse
        {chave : Chave de acesso da NFS-e (50 dígitos)}
        {arquivo? : Caminho do PDF de saída (default: danfse-{chave}.pdf)}';

    protected $description = 'Baixa o DANFSE (PDF) de uma NFS-e';

    public function handle(NfseManager $nfse): int
    {
        $chave = preg_replace('/\D/', '', (string) $this->argument('chave'));
        $arquivo = (string) ($this->argument('arquivo') ?? "danfse-{$chave}.pdf");

        try {
            $pdf = $nfse->danfse($chave);
        } catch (NfseException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        file_put_contents($arquivo, $pdf);
        $this->info("DANFSE salvo em {$arquivo} (" . strlen($pdf) . ' bytes).');

        return self::SUCCESS;
    }
}
