<?php

declare(strict_types=1);

namespace VeloCargo\Dominio;

use InvalidArgumentException;
use VeloCargo\Enums\NaturezaCarga;

// Imutável: o peso de um pedido só muda por inclusão/remoção de volumes.
final class Volume {
    private readonly string $descricao;
    private readonly float $pesoKg;
    private readonly NaturezaCarga $natureza;

    public function __construct(string $descricao, float $pesoKg, NaturezaCarga $natureza) {
        $descricao = trim($descricao);
        if ($descricao === '') {
            throw new InvalidArgumentException('A descrição do volume é obrigatória.');
        }

        if (!is_finite($pesoKg) || $pesoKg <= 0) {
            throw new InvalidArgumentException('O peso do volume deve ser maior que zero.');
        }

        $this->descricao = $descricao;
        $this->pesoKg = $pesoKg;
        $this->natureza = $natureza;
    }

    // Getters
    public function getDescricao(): string {
        return $this->descricao;
    }

    public function getPesoKg(): float {
        return $this->pesoKg;
    }

    public function getNatureza(): NaturezaCarga {
        return $this->natureza;
    }
}