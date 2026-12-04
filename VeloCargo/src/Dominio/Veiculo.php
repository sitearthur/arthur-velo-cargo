<?php

declare(strict_types=1);

namespace VeloCargo\Dominio;

use DomainException;
use InvalidArgumentException;
use VeloCargo\Enums\StatusPedido;
use VeloCargo\Enums\StatusVeiculo;

abstract class Veiculo {
    private readonly string $placa;
    private readonly string $modelo;
    private readonly int $ano;
    private readonly float $capacidadeKg;
    private StatusVeiculo $status = StatusVeiculo::DISPONIVEL;
    private ?PedidoFrete $pedidoAtual = null;

    public function __construct(string $placa, string $modelo, int $ano, float $capacidadeKg) {
        // Aceita placa antiga (ABC-1234) e Mercosul (ABC1D23); armazena sem hífen.
        $placaNormalizada = strtoupper(str_replace(['-', ' '], '', trim($placa)));
        if (preg_match('/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/', $placaNormalizada) !== 1) {
            throw new InvalidArgumentException('Placa inválida. Use o formato ABC-1234 ou ABC1D23.');
        }

        $modelo = trim($modelo);
        if ($modelo === '') {
            throw new InvalidArgumentException('O modelo do veículo é obrigatório.');
        }

        $anoMaximo = (int) date('Y') + 1;
        if ($ano < 1950 || $ano > $anoMaximo) {
            throw new InvalidArgumentException("Ano de fabricação inválido. Informe um ano entre 1950 e {$anoMaximo}.");
        }

        if (!is_finite($capacidadeKg) || $capacidadeKg <= 0) {
            throw new InvalidArgumentException('A capacidade máxima de carga deve ser maior que zero.');
        }

        $this->placa = $placaNormalizada;
        $this->modelo = $modelo;
        $this->ano = $ano;
        $this->capacidadeKg = $capacidadeKg;
    }

    public function estaDisponivel(): bool {
        return $this->status === StatusVeiculo::DISPONIVEL;
    }

    // Contrato público de aptidão: derivado de validarPara(), que concentra as regras.
    public function podeTransportar(PedidoFrete $pedido): bool {
        return $this->validarPara($pedido) === null;
    }

    // Retorna null se o veículo está apto; caso contrário, o motivo da recusa.
    public function validarPara(PedidoFrete $pedido): ?string {
        if (!$this->estaDisponivel()) {
            return "Veículo {$this->placa} não está disponível (em rota).";
        }

        if ($pedido->getPesoTotal() > $this->capacidadeKg) {
            return sprintf(
                'Peso do pedido (%s kg) excede a capacidade do veículo (%s kg).',
                $this->formatarNumero($pedido->getPesoTotal()),
                $this->formatarNumero($this->capacidadeKg)
            );
        }

        return $this->validarRegrasEspecificas($pedido);
    }

    // Só reserva se o pedido já estiver ALOCADO a este veículo (chamado pelo próprio pedido).
    public function reservar(PedidoFrete $pedido): void {
        if (!$this->estaDisponivel()) {
            throw new DomainException("Veículo {$this->placa} já está em rota.");
        }

        if ($pedido->getVeiculo() !== $this || $pedido->getStatus() !== StatusPedido::ALOCADO) {
            throw new DomainException('Reserva recusada: o pedido não está alocado a este veículo.');
        }

        $this->status = StatusVeiculo::EM_ROTA;
        $this->pedidoAtual = $pedido;
    }

    // Só libera para o pedido que está em rota com ele e que já foi ENTREGUE.
    public function liberar(PedidoFrete $pedido): void {
        if ($this->pedidoAtual !== $pedido || $pedido->getStatus() !== StatusPedido::ENTREGUE) {
            throw new DomainException('Liberação recusada: o pedido não é o atual deste veículo ou ainda não foi entregue.');
        }

        $this->status = StatusVeiculo::DISPONIVEL;
        $this->pedidoAtual = null;
    }

    protected function formatarNumero(float $valor, int $casas = 2): string {
        return number_format($valor, $casas, ',', '.');
    }

    protected function formatarBooleano(bool $valor): string {
        return $valor ? 'Sim' : 'Não';
    }

    abstract public function tipo(): string;

    // Custo operacional por quilômetro rodado.
    abstract public function custoPorKm(): float;

    // Taxa cobrada por quilograma transportado, conforme a categoria.
    abstract public function taxaPorKg(): float;

    /** @return array<string, string> */
    abstract public function especificacoes(): array;

    // Regras próprias de cada categoria; retorna null se apto ou o motivo da recusa.
    abstract protected function validarRegrasEspecificas(PedidoFrete $pedido): ?string;

    // Getters
    public function getPlaca(): string {
        return $this->placa;
    }

    public function getModelo(): string {
        return $this->modelo;
    }

    public function getAno(): int {
        return $this->ano;
    }

    public function getCapacidadeKg(): float {
        return $this->capacidadeKg;
    }

    public function getStatus(): StatusVeiculo {
        return $this->status;
    }

    public function getPedidoAtual(): ?PedidoFrete {
        return $this->pedidoAtual;
    }
}