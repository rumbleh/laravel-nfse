<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Console;

use Illuminate\Console\Command;
use Rumbleh\Nfse\Exceptions\ApiException;
use Rumbleh\Nfse\Exceptions\NfseException;
use Rumbleh\Nfse\NfseManager;
use Rumbleh\Nfse\Support\Ambiente;

/**
 * Emite uma NFS-e de teste de FRETE MUNICIPAL em homologação (Produção
 * Restrita). Recusa-se a rodar em produção sem --forcar-producao.
 */
class EmitirTesteCommand extends Command
{
    protected $signature = 'nfse:emitir-teste
        {--numero= : Número da DPS (default: timestamp derivado, único)}
        {--valor=100.00 : Valor do serviço}
        {--descricao=Frete municipal de teste - carga fracionada : Descrição do serviço}
        {--municipio-execucao= : Código IBGE onde o transporte foi executado (default: município do prestador)}
        {--salvar-xml= : Caminho para salvar o XML da NFS-e retornada}
        {--forcar-producao : Permite rodar com ambiente=producao (emite nota REAL)}';

    protected $description = 'Emite uma NFS-e de teste (frete municipal, cTribNac 160201) no ambiente configurado';

    public function handle(NfseManager $nfse): int
    {
        if ($nfse->ambiente() === Ambiente::Producao && !$this->option('forcar-producao')) {
            $this->error('Ambiente configurado é PRODUÇÃO — este comando emitiria uma nota fiscal real.');
            $this->line('Use NFSE_AMBIENTE=homologacao para testar, ou --forcar-producao se souber o que está fazendo.');

            return self::FAILURE;
        }

        $prestador = $nfse->prestador();
        $numero = (string) ($this->option('numero') ?: $this->numeroDerivadoDoRelogio());
        $municipioExecucao = (string) ($this->option('municipio-execucao') ?: $prestador->codigoMunicipio);

        $this->line("Ambiente: {$nfse->ambiente()->label()}");
        $this->line("DPS: série {$nfse->serie()}, número {$numero}");
        $this->line("Serviço: frete municipal (160201) executado em {$municipioExecucao}");

        try {
            $dps = $nfse->dps()
                ->numero($numero)
                ->servicoFreteMunicipal((string) $this->option('descricao'), $municipioExecucao)
                ->valor((float) $this->option('valor'))
                ->build();

            $this->line("Id da DPS: {$dps->id()}");
            $resultado = $nfse->emitir($dps);
        } catch (ApiException $e) {
            $this->error('REJEITADA pelo SEFIN Nacional (HTTP ' . $e->httpStatus . '):');
            foreach ($e->erros as $erro) {
                $this->line(sprintf(
                    '  [%s] %s %s',
                    $erro['codigo'] ?? '?',
                    $erro['descricao'] ?? $erro['mensagem'] ?? '',
                    $erro['complemento'] ?? '',
                ));
            }
            $this->line('');
            $this->line('Consulte docs/10-erros-comuns.md para causa e correção dos códigos acima.');

            return self::FAILURE;
        } catch (NfseException $e) {
            $this->error('Falha: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info('NFS-e GERADA COM SUCESSO!');
        $this->line('Chave de acesso: ' . $resultado->chaveAcesso);
        $this->line('Número da NFS-e: ' . ($resultado->numeroNfse() ?? '?'));
        $this->line('Consulta pública: ' . $resultado->urlConsultaPublica());
        foreach ($resultado->alertas as $alerta) {
            $this->warn('Alerta: ' . json_encode($alerta, JSON_UNESCAPED_UNICODE));
        }

        $salvarEm = $this->option('salvar-xml');
        if ($salvarEm) {
            file_put_contents((string) $salvarEm, $resultado->nfseXml);
            $this->line("XML salvo em {$salvarEm}");
        }

        return self::SUCCESS;
    }

    /**
     * Número de DPS improvável de colidir para testes (segundos desde
     * 2026-01-01). Em produção use SEU sequencial persistido.
     */
    private function numeroDerivadoDoRelogio(): string
    {
        return (string) (time() - mktime(0, 0, 0, 1, 1, 2026));
    }
}
