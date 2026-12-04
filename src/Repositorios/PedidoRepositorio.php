<?php

declare(strict_types=1);

namespace VeloCargo\Repositorios;

use DomainException;
use VeloCargo\Dominio\PedidoFrete;

final class PedidoRepositorio {
    private const PREFIXO_CODIGO = 'VC-';

    /** @var PedidoFrete[] */
    private array $pedidos = [];

    public function adicionar(PedidoFrete $pedido): void {
        if ($this->buscarPorCodigo($pedido->getCodigo()) !== null) {
            throw new DomainException("Já existe um pedido com o código {$pedido->getCodigo()}.");
        }

        $this->pedidos[] = $pedido;
    }

    // Aceita "vc-1001" ou apenas "1001".
    public function buscarPorCodigo(string $codigo): ?PedidoFrete {
        $codigo = strtoupper(trim($codigo));
        if ($codigo !== '' && ctype_digit($codigo)) {
            $codigo = self::PREFIXO_CODIGO . $codigo;
        }

        foreach ($this->pedidos as $pedido) {
            if ($pedido->getCodigo() === $codigo) {
                return $pedido;
            }
        }

        return null;
    }

    /** @return PedidoFrete[] */
    public function todos(): array {
        return $this->pedidos;
    }
}