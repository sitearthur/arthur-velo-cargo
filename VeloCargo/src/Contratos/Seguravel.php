<?php

declare(strict_types=1);

namespace VeloCargo\Contratos;

use VeloCargo\Dominio\Apolice;

interface Seguravel {
    // Indica se a operação exige seguro obrigatório.
    public function exigeSeguro(): bool;

    // Prêmio do seguro; retorna 0.0 quando o seguro não é exigido.
    public function calcularPremio(): float;

    // Emite a apólice correspondente; só pode ser chamado se exigeSeguro() for verdadeiro.
    public function emitirApolice(): Apolice;
}