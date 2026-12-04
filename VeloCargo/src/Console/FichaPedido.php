<?php

declare(strict_types=1);

namespace VeloCargo\Console;

use Closure;
use DomainException;
use InvalidArgumentException;
use VeloCargo\Dominio\PedidoFrete;
use VeloCargo\Enums\StatusPedido;
use VeloCargo\Repositorios\PedidoRepositorio;
use VeloCargo\Servicos\RelatorioService;
use VeloCargo\Servicos\ServicoDespacho;

// Escolha do pedido, ficha completa e ações oferecidas conforme o status do pedido.
final class FichaPedido {
    public function __construct(
        private readonly Tela $tela,
        private readonly Entrada $entrada,
        private readonly PedidoRepositorio $pedidos,
        private readonly ServicoDespacho $despacho,
        private readonly RelatorioService $relatorios,
        private readonly Formularios $formularios
    ) {}

    // Lista os pedidos, abre o escolhido e volta à lista ao sair da ficha, até o operador digitar 0.
    public function abrirPorSelecao(string $titulo, bool $somenteLeitura = false): void {
        while (true) {
            $pedido = $this->escolherPedido($titulo);
            if ($pedido === null) {
                return;
            }

            $this->abrir($pedido, $somenteLeitura);
        }
    }

    public function abrir(PedidoFrete $pedido, bool $somenteLeitura = false): void {
        while (true) {
            $acoes = $somenteLeitura ? [] : $this->acoesDisponiveis($pedido);

            $this->tela->abrir($this->relatorios->tituloFicha($pedido));
            $this->tela->escrever($this->relatorios->ficha($pedido));
            $this->tela->escrever();
            $this->tela->divisoria();

            if ($acoes === []) {
                if (!$somenteLeitura) {
                    $this->tela->escrever('Nenhuma ação disponível para este pedido.');
                }
                $this->aguardarVoltar();

                return;
            }

            $this->tela->escrever('Ações disponíveis:');
            foreach ($acoes as $indice => $acao) {
                $this->tela->escrever(sprintf('%2d) %s', $indice + 1, $acao['rotulo']));
            }
            $this->tela->escrever(' 0) Voltar');

            $escolha = $this->entrada->lerInteiro('Escolha uma opção', 0, count($acoes));
            if ($escolha === 0) {
                return;
            }

            $this->executar($acoes[$escolha - 1]['executar']);
        }
    }

    // Retorna null se não houver pedidos ou se o operador digitar 0.
    private function escolherPedido(string $titulo): ?PedidoFrete {
        $pedidos = array_values($this->pedidos->todos());
        if ($pedidos === []) {
            $this->tela->avisar('Nenhum pedido registrado. Crie um em Pedidos > Novo pedido.');

            return null;
        }

        $this->tela->abrir($titulo);
        $this->tela->escrever($this->relatorios->listaPedidos($pedidos));
        $this->tela->escrever();

        while (true) {
            $selecao = $this->entrada->lerSelecao('Número ou código do pedido', count($pedidos));
            if ($selecao === null) {
                return null;
            }

            if (is_int($selecao)) {
                return $pedidos[$selecao - 1];
            }

            $pedido = $this->pedidos->buscarPorCodigo($selecao);
            if ($pedido !== null) {
                return $pedido;
            }

            $this->tela->escrever('  ! Pedido não encontrado. Informe o número da lista ou um código válido (ex.: VC-1001).');
        }
    }

    // Só oferece o que é válido para o status atual do pedido.
    /** @return array<int, array{rotulo: string, executar: Closure}> */
    private function acoesDisponiveis(PedidoFrete $pedido): array {
        $acoes = [];
        $status = $pedido->getStatus();

        if ($status === StatusPedido::REGISTRADO) {
            $acoes[] = ['rotulo' => 'Adicionar volume', 'executar' => fn () => $this->adicionarVolumes($pedido)];

            if ($pedido->getVolumes() !== []) {
                $acoes[] = ['rotulo' => 'Remover volume', 'executar' => fn () => $this->removerVolume($pedido)];
                $acoes[] = ['rotulo' => 'Alocar veículo', 'executar' => fn () => $this->alocarVeiculo($pedido)];
            }
        }

        if ($status === StatusPedido::ALOCADO) {
            $acoes[] = ['rotulo' => 'Iniciar trânsito', 'executar' => fn () => $this->iniciarTransito($pedido)];
        }

        if ($status === StatusPedido::EM_TRANSITO) {
            $acoes[] = ['rotulo' => 'Registrar entrega', 'executar' => fn () => $this->registrarEntrega($pedido)];
        }

        if ($status !== StatusPedido::ENTREGUE) {
            $acoes[] = ['rotulo' => 'Registrar ocorrência', 'executar' => fn () => $this->registrarOcorrencia($pedido)];
        }

        return $acoes;
    }

    // Recusas de regra de negócio voltam como aviso no topo da ficha.
    private function executar(Closure $acao): void {
        try {
            $acao();
        } catch (InvalidArgumentException | DomainException $erro) {
            $this->tela->avisarErro($erro->getMessage());
        }
    }

    private function adicionarVolumes(PedidoFrete $pedido): void {
        $this->tela->escrever();
        $this->tela->escrever('--- NOVO VOLUME ---');

        $adicionados = 0;
        do {
            $pedido->adicionarVolume($this->formularios->novoVolume());
            $adicionados++;

            $this->tela->escrever(sprintf(
                'Volume adicionado. Peso total do pedido: %s kg.',
                $this->relatorios->numero($pedido->getPesoTotal())
            ));
        } while ($this->entrada->lerSimNao('Adicionar outro volume'));

        $this->tela->avisar(sprintf(
            '%s ao pedido %s. Peso total: %s kg.',
            $adicionados === 1 ? '1 volume adicionado' : $adicionados . ' volumes adicionados',
            $pedido->getCodigo(),
            $this->relatorios->numero($pedido->getPesoTotal())
        ));
    }

    // A numeração é a da tabela de volumes exibida na própria ficha.
    private function removerVolume(PedidoFrete $pedido): void {
        $this->tela->escrever();

        $escolha = $this->entrada->lerInteiro('Número do volume a remover (0 para cancelar)', 0, count($pedido->getVolumes()));
        if ($escolha === 0) {
            $this->tela->avisar('Remoção cancelada.');

            return;
        }

        $removido = $pedido->removerVolume($escolha - 1);
        $this->tela->avisar(sprintf(
            'Volume "%s" removido. Peso total atual: %s kg.',
            $removido->getDescricao(),
            $this->relatorios->numero($pedido->getPesoTotal())
        ));
    }

    private function alocarVeiculo(PedidoFrete $pedido): void {
        $avaliacoes = $this->despacho->avaliarFrota($pedido);
        if ($avaliacoes === []) {
            $this->tela->avisar('Nenhum veículo cadastrado na frota (Cadastros > Novo veículo).');

            return;
        }

        $algumApto = false;
        foreach ($avaliacoes as $avaliacao) {
            if ($avaliacao['motivo'] === null) {
                $algumApto = true;
                break;
            }
        }

        if (!$algumApto) {
            $this->tela->avisar(sprintf('Nenhum veículo apto para o pedido %s:', $pedido->getCodigo()));
            foreach ($avaliacoes as $avaliacao) {
                $this->tela->avisar('   ' . $avaliacao['veiculo']->getPlaca() . ' - ' . $avaliacao['motivo']);
            }

            return;
        }

        $this->tela->abrir('ALOCAÇÃO DE VEÍCULO - ' . $pedido->getCodigo());
        $this->tela->escrever(sprintf(
            'Pedido %s: %s kg, percurso %s.',
            $pedido->getCodigo(),
            $this->relatorios->numero($pedido->getPesoTotal()),
            strtolower($pedido->getPercurso()->rotulo())
        ));
        $this->tela->escrever();
        $this->tela->escrever($this->relatorios->listaAvaliacaoFrota($avaliacoes));
        $this->tela->escrever();

        while (true) {
            $escolha = $this->entrada->lerInteiro('Número do veículo (0 para cancelar)', 0, count($avaliacoes));
            if ($escolha === 0) {
                $this->tela->avisar('Alocação cancelada.');

                return;
            }

            $avaliacao = $avaliacoes[$escolha - 1];
            if ($avaliacao['motivo'] === null) {
                $veiculo = $avaliacao['veiculo'];
                break;
            }

            $this->tela->escrever('  ! Veículo recusado: ' . $avaliacao['motivo']);
        }

        // Prévia sem efeitos: o operador vê o valor antes de autorizar o despacho.
        $previa = $this->despacho->previaAlocacao($pedido, $veiculo);

        $this->tela->escrever();
        $this->tela->escrever('--- Prévia do frete com o veículo ' . $veiculo->getPlaca() . ' ---');
        $this->tela->escrever($this->relatorios->detalhamentoFinanceiro($previa));
        $this->tela->escrever();

        if (!$this->entrada->lerSimNao('Confirmar a alocação')) {
            $this->tela->avisar('Alocação cancelada. O pedido continua registrado.');

            return;
        }

        $detalhamento = $this->despacho->alocar($pedido, $veiculo);

        $this->tela->avisar(sprintf(
            'Pedido %s alocado ao veículo %s. Total cobrado: %s.',
            $pedido->getCodigo(),
            $veiculo->getPlaca(),
            $this->relatorios->moeda($detalhamento->totalCobrado())
        ));
        if ($detalhamento->getApolice() !== null) {
            $this->tela->avisar('Apólice emitida: ' . $detalhamento->getApolice()->getNumero());
        }
    }

    private function iniciarTransito(PedidoFrete $pedido): void {
        $this->despacho->iniciarTransito($pedido);
        $this->tela->avisar(sprintf('Pedido %s em trânsito.', $pedido->getCodigo()));
    }

    private function registrarEntrega(PedidoFrete $pedido): void {
        $placa = $pedido->getVeiculo()?->getPlaca();

        $this->despacho->entregar($pedido);

        $this->tela->avisar(sprintf('Pedido %s entregue.', $pedido->getCodigo()));
        if ($placa !== null) {
            $this->tela->avisar(sprintf('Veículo %s liberado e disponível.', $placa));
        }
    }

    private function registrarOcorrencia(PedidoFrete $pedido): void {
        $this->tela->escrever();

        $descricao = $this->entrada->lerTexto('Descrição da ocorrência (ex.: Chuva Intensa)');
        $this->despacho->registrarOcorrencia($pedido, $descricao);

        $this->tela->avisar(sprintf('Ocorrência registrada no histórico do pedido %s.', $pedido->getCodigo()));
    }

    private function aguardarVoltar(): void {
        do {
            $resposta = $this->entrada->lerTexto('Digite 0 para voltar');
        } while ($resposta !== '0');
    }
}