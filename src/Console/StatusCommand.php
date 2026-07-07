<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Console;

use Illuminate\Console\Command;
use Rumbleh\Nfse\Exceptions\NfseException;
use Rumbleh\Nfse\Http\RespostaParser;
use Rumbleh\Nfse\NfseManager;

/**
 * Diagnóstico da configuração: certificado, ambiente e convênio do município.
 * É o primeiro comando a rodar depois de configurar o .env.
 */
class StatusCommand extends Command
{
    protected $signature = 'nfse:status {--municipio= : Código IBGE a consultar (default: município do prestador)}';

    protected $description = 'Verifica certificado, ambiente e convênio do município no Sistema Nacional NFS-e';

    public function handle(NfseManager $nfse): int
    {
        $this->line('<info>── Ambiente ─────────────────────────────</info>');
        $this->line('Ambiente: ' . $nfse->ambiente()->label() . ' (tpAmb=' . $nfse->ambiente()->value . ')');

        $this->line('');
        $this->line('<info>── Certificado ──────────────────────────</info>');
        try {
            $cert = $nfse->certificado();
            $this->line('Titular (CN): ' . $cert->commonName());
            $this->line('CNPJ/CPF: ' . ($cert->cnpj() ?? $cert->cpf() ?? 'não identificado no CN'));
            $this->line('Válido de ' . $cert->validFrom()->format('d/m/Y') . ' até ' . $cert->validTo()->format('d/m/Y'));
            if ($cert->isExpired()) {
                $this->error('CERTIFICADO EXPIRADO — renove antes de emitir.');

                return self::FAILURE;
            }
            $cert->assertUsable();
            $this->info('Certificado OK.');
        } catch (NfseException $e) {
            $this->error('Erro no certificado: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->line('');
        $this->line('<info>── Prestador ────────────────────────────</info>');
        try {
            $prestador = $nfse->prestador();
            $this->line('Inscrição: ' . ($prestador->cnpj ?? $prestador->cpf));
            $this->line('Município (cLocEmi): ' . $prestador->codigoMunicipio);
            $this->line('Simples Nacional (opSimpNac): ' . $prestador->opSimpNac);

            $certDoc = $nfse->certificado()->cnpj() ?? $nfse->certificado()->cpf();
            $prestDoc = $prestador->cnpj ?? $prestador->cpf;
            if ($certDoc !== null && $prestDoc !== null && !str_starts_with($prestDoc, substr($certDoc, 0, 8))) {
                $this->warn('Atenção: o CNPJ/CPF do certificado difere do prestador configurado — a DPS deve ser assinada com o certificado do emitente (regra E0718).');
            }
        } catch (NfseException $e) {
            $this->error('Configuração do prestador inválida: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->line('');
        $this->line('<info>── Convênio do município ────────────────</info>');
        $municipio = (string) ($this->option('municipio') ?: $prestador->codigoMunicipio);
        try {
            $convenio = $nfse->parametros()->consultarConvenio($municipio);
            $parametros = RespostaParser::campo($convenio, 'parametrosConvenio');
            if (!is_array($parametros)) {
                $this->warn('Município ' . $municipio . ': sem parâmetros de convênio (município não conveniado ao Sistema Nacional?).');
                $this->line('Resposta: ' . json_encode($convenio, JSON_UNESCAPED_UNICODE));
            } else {
                $aderenteEmissor = RespostaParser::campo($parametros, 'aderenteEmissorNacional');
                $this->line('aderenteAmbienteNacional: ' . var_export(RespostaParser::campo($parametros, 'aderenteAmbienteNacional'), true));
                $this->line('aderenteEmissorNacional: ' . var_export($aderenteEmissor, true));
                $this->line('situacaoEmissaoPadraoContribuintesRFB: ' . var_export(RespostaParser::campo($parametros, 'situacaoEmissaoPadraoContribuintesRFB'), true));

                if ((int) $aderenteEmissor === 1) {
                    $this->info('Município apto: contribuintes podem emitir pelos emissores públicos nacionais (API SEFIN).');
                } else {
                    $this->warn('O convênio deste município NÃO permite emissão pelos emissores públicos nacionais (regra E0039). Contate a prefeitura.');
                }
            }
        } catch (NfseException $e) {
            $this->error('Falha na consulta do convênio: ' . $e->getMessage());
            $this->line('Se o erro for de mTLS (403/496), o certificado não foi aceito na conexão.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
