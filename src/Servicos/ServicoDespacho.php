<?php

declare(strict_types=1);

namespace VeloCargo\Servicos;

use DomainException;
use VeloCargo\Dominio\Cliente;
use VeloCargo\Dominio\DetalhamentoFinanceiro;
use VeloCargo\Dominio\PedidoFrete;
use VeloCargo\Dominio\Veiculo;
use VeloCargo\Enums\StatusPedido;
use VeloCargo\Enums\TipoPercurso;
use VeloCargo\Repositorios\FrotaRepositorio;
use VeloCargo\Repositorios\PedidoRepositorio;

final class ServicoDespacho {
    public function __construct(
        private readonly FrotaRepositorio $frota,
        private readonly PedidoRepositorio $pedidos,
        private readonly CalculadoraFrete $calculadora
    ) {}

    public function registrarPedido(
        Cliente $remetente,
        string $destinatarioNome,
        string $destinatarioEndereco,
        float $distanciaKm,
        TipoPercurso $percurso
    ): PedidoFrete {
        $pedido = new PedidoFrete($remetente, $destinatarioNome, $destinatarioEndereco, $distanciaKm, $percurso);
        $this->pedidos->adicionar($pedido);

        return $pedido;
    }

    // Avalia cada veículo da frota para o pedido: motivo é null quando o veículo está apto.
    /** @return array<int, array{veiculo: Veiculo, motivo: ?string}> */
    public function avaliarFrota(PedidoFrete $pedido): array {
        $avaliacoes = [];
        foreach ($this->frota->todos() as $veiculo) {
            $avaliacoes[] = [
                'veiculo' => $veiculo,
                'motivo' => $veiculo->validarPara($pedido),
            ];
        }

        return $avaliacoes;
    }

    // Prévia para confirmação do operador: valida e calcula sem alterar nada.
    public function previaAlocacao(PedidoFrete $pedido, Veiculo $veiculo): DetalhamentoFinanceiro {
        $this->validarAlocacao($pedido, $veiculo);

        return $this->calculadora->calcular($pedido, $veiculo);
    }

    // Ordem fixa: validar, calcular (sem efeitos) e só então alocar. O pedido desfaz a si mesmo se falhar.
    public function alocar(PedidoFrete $pedido, Veiculo $veiculo): DetalhamentoFinanceiro {
        $detalhamento = $this->previaAlocacao($pedido, $veiculo);
        $pedido->alocar($veiculo, $detalhamento);

        return $detalhamento;
    }

    public function iniciarTransito(PedidoFrete $pedido): void {
        $pedido->iniciarTransito();
    }

    public function entregar(PedidoFrete $pedido): void {
        $pedido->entregar();
    }

    public function registrarOcorrencia(PedidoFrete $pedido, string $descricao): void {
        $pedido->registrarOcorrencia($descricao);
    }

    private function validarAlocacao(PedidoFrete $pedido, Veiculo $veiculo): void {
        if ($this->pedidos->buscarPorCodigo($pedido->getCodigo()) !== $pedido) {
            throw new DomainException('O pedido informado não pertence ao sistema.');
        }

        if ($this->frota->buscarPorPlaca($veiculo->getPlaca()) !== $veiculo) {
            throw new DomainException('O veículo informado não pertence à frota.');
        }

        if ($pedido->getStatus() !== StatusPedido::REGISTRADO) {
            throw new DomainException(sprintf(
                'O pedido %s está "%s"; só pedidos registrados podem ser alocados.',
                $pedido->getCodigo(),
                $pedido->getStatus()->rotulo()
            ));
        }

        if ($pedido->getVolumes() === []) {
            throw new DomainException('Não é possível alocar um pedido sem volumes.');
        }

        $motivo = $veiculo->validarPara($pedido);
        if ($motivo !== null) {
            throw new DomainException($motivo);
        }
    }
}