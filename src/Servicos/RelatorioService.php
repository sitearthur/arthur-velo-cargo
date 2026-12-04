<?php

declare(strict_types=1);

namespace VeloCargo\Servicos;

use VeloCargo\Dominio\Cliente;
use VeloCargo\Dominio\DetalhamentoFinanceiro;
use VeloCargo\Dominio\PedidoFrete;
use VeloCargo\Dominio\Veiculo;
use VeloCargo\Enums\StatusPedido;
use VeloCargo\Repositorios\ClienteRepositorio;
use VeloCargo\Repositorios\FrotaRepositorio;
use VeloCargo\Repositorios\PedidoRepositorio;

// Única fonte de todo texto de listagem e ficha. Os métodos devolvem o corpo da tela, sem título.
final class RelatorioService {
    private const LARGURA_NOME = 28;
    private const LARGURA_ROTULO = 40;
    private const LARGURA_ROTULO_CONSOLIDACAO = 46;
    private const LARGURA_VALOR = 12;

    public function __construct(
        private readonly FrotaRepositorio $frota,
        private readonly ClienteRepositorio $clientes,
        private readonly PedidoRepositorio $pedidos
    ) {}

    // Resumo de duas linhas exibido no topo do menu principal.
    public function painel(): string {
        $disponiveis = 0;
        $emRota = 0;
        foreach ($this->frota->todos() as $veiculo) {
            if ($veiculo->estaDisponivel()) {
                $disponiveis++;
            } else {
                $emRota++;
            }
        }

        $totalFrota = $disponiveis + $emRota;
        $frota = $totalFrota === 0
            ? 'Frota: 0'
            : sprintf('Frota: %d (%d disponíveis, %d em rota)', $totalFrota, $disponiveis, $emRota);

        $contagem = [];
        foreach ($this->pedidos->todos() as $pedido) {
            $chave = $pedido->getStatus()->value;
            $contagem[$chave] = ($contagem[$chave] ?? 0) + 1;
        }

        $partes = [];
        foreach (StatusPedido::cases() as $status) {
            $quantidade = $contagem[$status->value] ?? 0;
            if ($quantidade > 0) {
                $partes[] = $quantidade . ' ' . strtolower($status->rotulo());
            }
        }

        $totalPedidos = count($this->pedidos->todos());
        $pedidos = $totalPedidos === 0
            ? 'Pedidos: 0'
            : sprintf('Pedidos: %d (%s)', $totalPedidos, implode(', ', $partes));

        return $frota . ' | Clientes: ' . count($this->clientes->todos()) . PHP_EOL . $pedidos;
    }

    // Relatório 1: frota separada em disponíveis e em rota, com as especificações técnicas.
    public function listaFrota(): string {
        $disponiveis = [];
        $emRota = [];
        foreach ($this->frota->todos() as $veiculo) {
            if ($veiculo->estaDisponivel()) {
                $disponiveis[] = $veiculo;
            } else {
                $emRota[] = $veiculo;
            }
        }

        $total = count($disponiveis) + count($emRota);
        if ($total === 0) {
            return 'Nenhum veículo cadastrado.';
        }

        return implode(PHP_EOL, [
            sprintf('Total: %d | Disponíveis: %d | Em rota: %d', $total, count($disponiveis), count($emRota)),
            '',
            $this->secaoVeiculos('DISPONÍVEIS', $disponiveis),
            '',
            $this->secaoVeiculos('EM ROTA', $emRota),
        ]);
    }

    // Lista numerada; a numeração segue a ordem do repositório (usada também na escolha do remetente).
    public function listaClientes(): string {
        $clientes = array_values($this->clientes->todos());
        if ($clientes === []) {
            return 'Nenhum cliente cadastrado.';
        }

        $linhas = [];
        foreach ($clientes as $indice => $cliente) {
            $linhas[] = sprintf(
                '%2d) %s | %s %s | %s | %s',
                $indice + 1,
                $cliente->getNome(),
                $this->rotuloDocumento($cliente),
                $cliente->documentoFormatado(),
                $cliente->getTipo()->rotulo(),
                $this->plural($this->contarPedidosDoCliente($cliente), 'pedido', 'pedidos')
            );
            $linhas[] = '    Coleta: ' . $cliente->getEnderecoColeta();
        }

        $linhas[] = '';
        $linhas[] = 'Total: ' . $this->plural(count($clientes), 'cliente', 'clientes');

        return implode(PHP_EOL, $linhas);
    }

    /**
     * Tabela numerada de pedidos. A numeração segue a ordem do array recebido
     * (ou de todos os pedidos, quando nenhum array é informado).
     *
     * @param PedidoFrete[]|null $pedidos
     */
    public function listaPedidos(?array $pedidos = null): string {
        $pedidos = array_values($pedidos ?? $this->pedidos->todos());
        if ($pedidos === []) {
            return 'Nenhum pedido registrado.';
        }

        $linhas = [];
        $faturados = 0;
        foreach ($pedidos as $indice => $pedido) {
            $detalhamento = $pedido->getDetalhamento();
            if ($detalhamento !== null) {
                $faturados++;
            }

            $linhas[] = [
                ($indice + 1) . ')',
                $pedido->getCodigo(),
                $this->cortar($pedido->getRemetente()->getNome(), self::LARGURA_NOME),
                $pedido->getStatus()->rotulo(),
                $this->numero($pedido->getPesoTotal()) . ' kg',
                $detalhamento === null ? 'frete a calcular' : $this->moeda($detalhamento->totalCobrado()),
            ];
        }

        $total = count($pedidos);

        return $this->tabela(['Nº', 'Código', 'Cliente', 'Status', 'Peso', 'Total cobrado'], $linhas, [0, 4, 5])
            . PHP_EOL . PHP_EOL
            . sprintf(
                'Total: %s | Faturados: %d | Aguardando alocação: %d',
                $this->plural($total, 'pedido', 'pedidos'),
                $faturados,
                $total - $faturados
            );
    }

    /**
     * Lista numerada da frota avaliada para um pedido (resultado de ServicoDespacho::avaliarFrota).
     *
     * @param array<int, array{veiculo: Veiculo, motivo: ?string}> $avaliacoes
     */
    public function listaAvaliacaoFrota(array $avaliacoes): string {
        if ($avaliacoes === []) {
            return 'Nenhum veículo cadastrado.';
        }

        $linhas = [];
        foreach (array_values($avaliacoes) as $indice => $avaliacao) {
            $linhas[] = sprintf(
                '%2d) %s | %s',
                $indice + 1,
                $this->rotuloVeiculo($avaliacao['veiculo']),
                $avaliacao['motivo'] === null ? 'APTO' : 'RECUSADO - ' . $avaliacao['motivo']
            );
        }

        return implode(PHP_EOL, $linhas);
    }

    public function tituloFicha(PedidoFrete $pedido): string {
        return 'PEDIDO ' . $pedido->getCodigo() . ' - ' . $this->maiusculas($pedido->getStatus()->rotulo());
    }

    // Relatório 2 e ficha do pedido: cliente, veículo, volumes, financeiro e histórico completo.
    public function ficha(PedidoFrete $pedido): string {
        $remetente = $pedido->getRemetente();
        $veiculo = $pedido->getVeiculo();
        $detalhamento = $pedido->getDetalhamento();

        $linhas = [];
        $linhas[] = sprintf(
            'Percurso: %s (%s km)',
            $pedido->getPercurso()->rotulo(),
            $this->numero($pedido->getDistanciaKm())
        );

        $linhas[] = '';
        $linhas[] = $this->secao('Cliente remetente');
        $linhas[] = sprintf('  %s (%s)', $remetente->getNome(), $remetente->getTipo()->rotulo());
        $linhas[] = sprintf('  %s: %s', $this->rotuloDocumento($remetente), $remetente->documentoFormatado());
        $linhas[] = '  Coleta: ' . $remetente->getEnderecoColeta();

        $linhas[] = '';
        $linhas[] = $this->secao('Destinatário');
        $linhas[] = '  ' . $pedido->getDestinatarioNome();
        $linhas[] = '  ' . $pedido->getDestinatarioEndereco();

        $linhas[] = '';
        $linhas[] = $this->secao('Veículo');
        $linhas[] = $veiculo === null ? '  Ainda não alocado.' : '  ' . $this->rotuloVeiculo($veiculo);

        $linhas[] = '';
        $linhas[] = $this->secao('Volumes (peso total: ' . $this->numero($pedido->getPesoTotal()) . ' kg)');
        $volumes = array_values($pedido->getVolumes());
        if ($volumes === []) {
            $linhas[] = '  Nenhum volume cadastrado.';
        } else {
            $linhasVolumes = [];
            foreach ($volumes as $indice => $volume) {
                $linhasVolumes[] = [
                    ($indice + 1) . ')',
                    $volume->getDescricao(),
                    $this->numero($volume->getPesoKg()) . ' kg',
                    $volume->getNatureza()->rotulo(),
                ];
            }

            $linhas[] = $this->tabela([], $linhasVolumes, [0, 2], 2);
        }

        $linhas[] = '';
        $linhas[] = $this->secao('Financeiro');
        $linhas[] = $detalhamento === null
            ? '  Frete será calculado na alocação do veículo.'
            : $this->detalhamentoFinanceiro($detalhamento);

        $linhas[] = '';
        $linhas[] = $this->secao('Histórico');
        foreach ($pedido->getHistorico() as $evento) {
            $linhas[] = '  ' . $evento->formatar();
        }

        return implode(PHP_EOL, $linhas);
    }

    public function detalhamentoFinanceiro(DetalhamentoFinanceiro $detalhamento): string {
        $linhas = [$this->linhaValor('Custo base (km e peso)', $this->moeda($detalhamento->getCustoBase()))];

        if ($detalhamento->possuiCargaFragil()) {
            $linhas[] = $this->linhaValor(
                sprintf('Adicional de manuseio especial (%s%%)', $this->percentual(CalculadoraFrete::TAXA_MANUSEIO_FRAGIL)),
                $this->moeda($detalhamento->getAdicionalManuseio())
            );
        }

        if ($detalhamento->possuiCargaRefrigerada()) {
            $linhas[] = $this->linhaValor(
                sprintf('Taxa de controle térmico (%s%%)', $this->percentual(CalculadoraFrete::TAXA_CONTROLE_TERMICO)),
                $this->moeda($detalhamento->getAdicionalTermico())
            );
        }

        if ($detalhamento->getDesconto() > 0) {
            $linhas[] = $this->linhaValor(
                sprintf('Desconto corporativo (%s%%)', $this->percentual(CalculadoraFrete::TAXA_DESCONTO_CORPORATIVO)),
                '- ' . $this->moeda($detalhamento->getDesconto())
            );
        }

        $linhas[] = $this->linhaValor('Frete final', $this->moeda($detalhamento->getFreteFinal()));

        if ($detalhamento->exigeSeguro()) {
            $linhas[] = $this->linhaValor(
                sprintf('Seguro obrigatório (prêmio de %s%%)', $this->percentual(DetalhamentoFinanceiro::TAXA_PREMIO)),
                $this->moeda($detalhamento->calcularPremio())
            );
            $linhas[] = $this->linhaValor('Apólice', $detalhamento->emitirApolice()->getNumero());
        } else {
            $linhas[] = $this->linhaValor('Seguro', 'não exigido');
        }

        $linhas[] = $this->linhaValor('TOTAL COBRADO', $this->moeda($detalhamento->totalCobrado()));

        return implode(PHP_EOL, $linhas);
    }

    // Relatório 3: considera só pedidos já alocados (únicos com frete, seguro e veículo definidos).
    public function consolidacaoFinanceira(): string {
        $faturamentoBruto = 0.0;
        $totalSeguros = 0.0;
        $pesoMovimentado = 0.0;
        $faturados = 0;
        $aguardando = 0;
        $maiorPedido = null;
        $maiorValor = 0.0;

        foreach ($this->pedidos->todos() as $pedido) {
            $detalhamento = $pedido->getDetalhamento();
            if ($detalhamento === null) {
                $aguardando++;
                continue;
            }

            $faturados++;
            $faturamentoBruto += $detalhamento->getFreteFinal();
            $totalSeguros += $detalhamento->getPremio();
            $pesoMovimentado += $pedido->getPesoTotal();

            // Empate: vale o primeiro código (comparação estrita).
            if ($maiorPedido === null || $detalhamento->getFreteFinal() > $maiorValor) {
                $maiorPedido = $pedido;
                $maiorValor = $detalhamento->getFreteFinal();
            }
        }

        $largura = self::LARGURA_ROTULO_CONSOLIDACAO;
        $linhas = [
            $this->linhaValor('Pedidos criados na sessão', (string) PedidoFrete::getTotalCriados(), $largura),
            $this->linhaValor('Pedidos faturados (alocados ou posteriores)', (string) $faturados, $largura),
            $this->linhaValor('Pedidos aguardando alocação', (string) $aguardando, $largura),
            '',
        ];

        if ($faturados === 0) {
            $linhas[] = 'Nenhum pedido faturado até o momento.';
            $linhas[] = '';
        }

        $linhas[] = $this->linhaValor('Faturamento bruto (fretes)', $this->moeda($faturamentoBruto), $largura);
        $linhas[] = $this->linhaValor('Arrecadado com seguros', $this->moeda($totalSeguros), $largura);
        $linhas[] = $this->linhaValor('Total geral cobrado', $this->moeda($faturamentoBruto + $totalSeguros), $largura);
        $linhas[] = $this->linhaValor('Peso total movimentado', $this->numero($pesoMovimentado) . ' kg', $largura);
        $linhas[] = $this->linhaTexto(
            'Pedido de maior valor (frete final)',
            $maiorPedido === null
                ? 'Nenhum pedido faturado'
                : sprintf('%s - %s - %s', $maiorPedido->getCodigo(), $maiorPedido->getRemetente()->getNome(), $this->moeda($maiorValor))
        );

        return implode(PHP_EOL, $linhas);
    }

    // Formatação padrão de números e valores do sistema (vírgula decimal, ponto de milhar).
    public function numero(float $valor, int $casas = 2): string {
        return number_format($valor, $casas, ',', '.');
    }

    public function moeda(float $valor): string {
        return 'R$ ' . number_format($valor, 2, ',', '.');
    }

    /** @param Veiculo[] $veiculos */
    private function secaoVeiculos(string $titulo, array $veiculos): string {
        $linhas = [$this->secao($titulo . ' (' . count($veiculos) . ')')];

        if ($veiculos === []) {
            $linhas[] = '  Nenhum veículo nesta situação.';
        }

        foreach ($veiculos as $veiculo) {
            $linhas[] = $this->blocoVeiculo($veiculo);
        }

        return implode(PHP_EOL, $linhas);
    }

    private function blocoVeiculo(Veiculo $veiculo): string {
        $especificacoes = [];
        foreach ($veiculo->especificacoes() as $nome => $valor) {
            $especificacoes[] = $nome . ': ' . $valor;
        }

        $linhas = [
            sprintf('  %s (%d)', $this->rotuloVeiculo($veiculo), $veiculo->getAno()),
            sprintf(
                '    Capacidade: %s kg | Custo operacional: %s/km | Taxa: %s/kg',
                $this->numero($veiculo->getCapacidadeKg()),
                $this->moeda($veiculo->custoPorKm()),
                $this->moeda($veiculo->taxaPorKg())
            ),
            '    ' . implode(' | ', $especificacoes),
        ];

        if (!$veiculo->estaDisponivel()) {
            $linhas[] = '    Em rota com o pedido ' . ($veiculo->getPedidoAtual()?->getCodigo() ?? '-');
        }

        return implode(PHP_EOL, $linhas);
    }

    private function rotuloVeiculo(Veiculo $veiculo): string {
        return $veiculo->getPlaca() . ' | ' . $veiculo->tipo() . ' | ' . $veiculo->getModelo();
    }

    private function rotuloDocumento(Cliente $cliente): string {
        return strlen($cliente->getDocumento()) === 11 ? 'CPF' : 'CNPJ';
    }

    private function contarPedidosDoCliente(Cliente $cliente): int {
        $total = 0;
        foreach ($this->pedidos->todos() as $pedido) {
            if ($pedido->getRemetente() === $cliente) {
                $total++;
            }
        }

        return $total;
    }

    private function secao(string $texto): string {
        return '--- ' . $texto . ' ---';
    }

    private function linhaValor(
        string $rotulo,
        string $valor,
        int $larguraRotulo = self::LARGURA_ROTULO,
        int $larguraValor = self::LARGURA_VALOR
    ): string {
        return '  ' . $this->preencher($rotulo, $larguraRotulo) . '  ' . $this->preencher($valor, $larguraValor, true);
    }

    private function linhaTexto(string $rotulo, string $valor): string {
        return '  ' . $rotulo . ': ' . $valor;
    }

    /**
     * Monta uma tabela de texto com colunas alinhadas. Sem cabeçalhos ([]), só as linhas são exibidas.
     *
     * @param string[] $cabecalhos
     * @param array<int, array<int, string>> $linhas
     * @param int[] $colunasDireita índices das colunas alinhadas à direita
     */
    private function tabela(array $cabecalhos, array $linhas, array $colunasDireita = [], int $recuo = 1): string {
        $todas = $cabecalhos === [] ? $linhas : array_merge([$cabecalhos], $linhas);

        $larguras = [];
        foreach ($todas as $linha) {
            foreach ($linha as $coluna => $celula) {
                $larguras[$coluna] = max($larguras[$coluna] ?? 0, $this->comprimento($celula));
            }
        }

        $saida = [];
        foreach ($todas as $linha) {
            $celulas = [];
            foreach ($linha as $coluna => $celula) {
                $celulas[] = $this->preencher($celula, $larguras[$coluna], in_array($coluna, $colunasDireita, true));
            }

            $saida[] = str_repeat(' ', $recuo) . rtrim(implode('  ', $celulas));
        }

        return implode(PHP_EOL, $saida);
    }

    // Comprimento em caracteres (não bytes), para alinhar textos com acentos.
    private function comprimento(string $texto): int {
        return (int) preg_match_all('/./us', $texto);
    }

    private function preencher(string $texto, int $largura, bool $aDireita = false): string {
        $espacos = str_repeat(' ', max(0, $largura - $this->comprimento($texto)));

        return $aDireita ? $espacos . $texto : $texto . $espacos;
    }

    private function cortar(string $texto, int $largura): string {
        if ($this->comprimento($texto) <= $largura) {
            return $texto;
        }

        $caracteres = preg_split('//u', $texto, -1, PREG_SPLIT_NO_EMPTY);
        if ($caracteres === false) {
            return $texto;
        }

        return implode('', array_slice($caracteres, 0, $largura - 1)) . '…';
    }

    private function maiusculas(string $texto): string {
        return strtr(strtoupper($texto), [
            'á' => 'Á', 'à' => 'À', 'â' => 'Â', 'ã' => 'Ã',
            'é' => 'É', 'ê' => 'Ê', 'í' => 'Í',
            'ó' => 'Ó', 'ô' => 'Ô', 'õ' => 'Õ',
            'ú' => 'Ú', 'ç' => 'Ç',
        ]);
    }

    private function plural(int $quantidade, string $singular, string $plural): string {
        return $quantidade . ' ' . ($quantidade === 1 ? $singular : $plural);
    }

    private function percentual(float $taxa): string {
        return number_format($taxa * 100, 0, ',', '.');
    }
}