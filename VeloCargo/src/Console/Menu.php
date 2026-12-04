<?php

declare(strict_types=1);

namespace VeloCargo\Console;

use VeloCargo\Servicos\RelatorioService;

// Navegação por objeto: Pedidos, Cadastros e Consultas e relatórios. Só roteia; as telas ficam em outras classes.
final class Menu {
    private const TITULO = 'VELOCARGO LOGÍSTICA & DISTRIBUIÇÃO';

    public function __construct(
        private readonly Tela $tela,
        private readonly Entrada $entrada,
        private readonly Formularios $formularios,
        private readonly FichaPedido $ficha,
        private readonly RelatorioService $relatorios
    ) {}

    // Menu contínuo: só termina quando o operador confirma o encerramento do expediente.
    public function iniciar(): void {
        do {
            $this->abrirMenu(self::TITULO);
            $opcao = $this->lerOpcao(['Pedidos', 'Cadastros', 'Consultas e relatórios'], 'Encerrar expediente');

            match ($opcao) {
                1 => $this->menuPedidos(),
                2 => $this->menuCadastros(),
                3 => $this->menuConsultas(),
                default => null,
            };

            $encerrar = $opcao === 0 && $this->entrada->lerSimNao('Deseja encerrar o expediente');
        } while (!$encerrar);

        $this->tela->limpar();
        $this->tela->escrever('Expediente encerrado. Até a próxima operação!');
    }

    private function menuPedidos(): void {
        do {
            $this->abrirMenu('PEDIDOS');
            $opcao = $this->lerOpcao(['Novo pedido', 'Abrir pedido'], 'Voltar');

            if ($opcao === 1) {
                $pedido = $this->formularios->novoPedido();
                if ($pedido !== null) {
                    $this->ficha->abrir($pedido);
                }
            } elseif ($opcao === 2) {
                $this->ficha->abrirPorSelecao('ABRIR PEDIDO');
            }
        } while ($opcao !== 0);
    }

    private function menuCadastros(): void {
        do {
            $this->abrirMenu('CADASTROS');
            $opcao = $this->lerOpcao(['Novo cliente', 'Novo veículo'], 'Voltar');

            if ($opcao === 1) {
                $this->formularios->novoCliente();
            } elseif ($opcao === 2) {
                $this->formularios->novoVeiculo();
            }
        } while ($opcao !== 0);
    }

    // Depois de exibir um relatório, o menu reaparece embaixo dele, sem limpar a tela.
    private function menuConsultas(): void {
        $relatorioNaTela = false;

        do {
            if ($relatorioNaTela) {
                $this->tela->escrever();
                $this->tela->divisoria();
            } else {
                $this->abrirMenu('CONSULTAS E RELATÓRIOS');
            }

            $opcao = $this->lerOpcao(
                [
                    'Frota (disponíveis x em rota)',
                    'Clientes',
                    'Pedidos (listagem geral)',
                    'Consulta de pedido por código',
                    'Consolidação financeira',
                ],
                'Voltar'
            );

            $relatorioNaTela = $opcao !== 0 && $this->emitirConsulta($opcao);
        } while ($opcao !== 0);
    }

    // Retorna true quando um relatório ficou na tela (o menu não deve limpá-la ao reaparecer).
    private function emitirConsulta(int $opcao): bool {
        if ($opcao === 4) {
            $this->ficha->abrirPorSelecao('CONSULTA DE PEDIDO', true);

            return false;
        }

        [$titulo, $corpo] = match ($opcao) {
            1 => ['RELATÓRIO DA FROTA', $this->relatorios->listaFrota()],
            2 => ['CLIENTES CADASTRADOS', $this->relatorios->listaClientes()],
            3 => ['LISTAGEM DE PEDIDOS', $this->relatorios->listaPedidos()],
            5 => ['CONSOLIDAÇÃO FINANCEIRA', $this->relatorios->consolidacaoFinanceira()],
        };

        $this->tela->abrir($titulo);
        $this->tela->escrever($corpo);

        return true;
    }

    // Todo menu abre com o painel de resumo no topo (e os avisos da última ação, se houver).
    private function abrirMenu(string $titulo): void {
        $this->tela->abrir($titulo, $this->relatorios->painel());
    }

    /**
     * Exibe as opções numeradas a partir de 1 e a opção 0; devolve a escolhida.
     *
     * @param string[] $rotulos
     */
    private function lerOpcao(array $rotulos, string $rotuloZero): int {
        foreach (array_values($rotulos) as $indice => $rotulo) {
            $this->tela->escrever(sprintf('%2d) %s', $indice + 1, $rotulo));
        }
        $this->tela->escrever(sprintf(' 0) %s', $rotuloZero));
        $this->tela->escrever();

        return $this->entrada->lerInteiro('Escolha uma opção', 0, count($rotulos));
    }
}