<?php

declare(strict_types=1);

namespace VeloCargo\Repositorios;

use DomainException;
use VeloCargo\Dominio\Cliente;

final class ClienteRepositorio {
    /** @var Cliente[] */
    private array $clientes = [];

    public function adicionar(Cliente $cliente): void {
        if ($this->buscarPorDocumento($cliente->getDocumento()) !== null) {
            throw new DomainException("Já existe um cliente cadastrado com o documento {$cliente->documentoFormatado()}.");
        }

        $this->clientes[] = $cliente;
    }

    // Aceita o documento com ou sem pontuação.
    public function buscarPorDocumento(string $documento): ?Cliente {
        $documento = (string) preg_replace('/\D/', '', $documento);

        foreach ($this->clientes as $cliente) {
            if ($cliente->getDocumento() === $documento) {
                return $cliente;
            }
        }

        return null;
    }

    /** @return Cliente[] */
    public function todos(): array {
        return $this->clientes;
    }
}