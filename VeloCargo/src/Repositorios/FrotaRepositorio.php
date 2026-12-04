<?php

declare(strict_types=1);

namespace VeloCargo\Repositorios;

use DomainException;
use VeloCargo\Dominio\Veiculo;

final class FrotaRepositorio {
    /** @var Veiculo[] */
    private array $veiculos = [];

    public function adicionar(Veiculo $veiculo): void {
        if ($this->buscarPorPlaca($veiculo->getPlaca()) !== null) {
            throw new DomainException("Já existe um veículo cadastrado com a placa {$veiculo->getPlaca()}.");
        }

        $this->veiculos[] = $veiculo;
    }

    // Aceita a placa com ou sem hífen e em qualquer caixa.
    public function buscarPorPlaca(string $placa): ?Veiculo {
        $placa = strtoupper(str_replace(['-', ' '], '', trim($placa)));

        foreach ($this->veiculos as $veiculo) {
            if ($veiculo->getPlaca() === $placa) {
                return $veiculo;
            }
        }

        return null;
    }

    /** @return Veiculo[] */
    public function todos(): array {
        return $this->veiculos;
    }
}