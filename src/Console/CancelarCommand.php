<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Console;

use Illuminate\Console\Command;
use Rumbleh\Nfse\Exceptions\ApiException;
use Rumbleh\Nfse\Exceptions\NfseException;
use Rumbleh\Nfse\NfseManager;
use Rumbleh\Nfse\Support\Ambiente;

class CancelarCommand extends Command
{
    protected $signature = 'nfse:cancelar
        {chave : Chave de acesso da NFS-e (50 dígitos)}
        {justificativa : Motivo do cancelamento (15 a 255 caracteres)}
        {--motivo=1 : Código: 1=erro na emissão, 2=serviço não prestado, 9=outros}
        {--sim : Não pedir confirmação}';

    protected $description = 'Cancela uma NFS-e (evento e101101). Cancelamento não pode ser revertido!';

    public function handle(NfseManager $nfse): int
    {
        $chave = (string) $this->argument('chave');

        if ($nfse->ambiente() === Ambiente::Producao && !$this->option('sim')) {
            $this->warn('Ambiente de PRODUÇÃO: o cancelamento é definitivo e não pode ser revertido (Res. CGNFS-E 3/2023, art. 7º).');
            if (!$this->confirm("Cancelar a NFS-e {$chave}?")) {
                return self::SUCCESS;
            }
        }

        try {
            $resultado = $nfse->cancelar(
                $chave,
                (string) $this->argument('justificativa'),
                (int) $this->option('motivo'),
            );
        } catch (ApiException $e) {
            $this->error('Cancelamento rejeitado (HTTP ' . $e->httpStatus . '):');
            foreach ($e->erros as $erro) {
                $this->line(sprintf('  [%s] %s %s', $erro['codigo'] ?? '?', $erro['descricao'] ?? $erro['mensagem'] ?? '', $erro['complemento'] ?? ''));
            }

            return self::FAILURE;
        } catch (NfseException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('NFS-e cancelada com sucesso.');
        $this->line('Processado em: ' . ($resultado->dataHoraProcessamento ?? '?'));

        return self::SUCCESS;
    }
}
