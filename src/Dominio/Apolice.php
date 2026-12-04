<?php

declare(strict_types=1);

namespace VeloCargo\Dominio;

use InvalidArgumentException;

final class Apolice {
    private const PREFIXO = 'AP-';

    private readonly string $numero;
    private readonly string $codigoPedido;
    private readonly float $premio;

    public function __construct(string $codigoPedido, float $premio) {
        $codigoPedido = trim($codigoPedido);
        if ($codigoPedido === '') {
            throw new InvalidArgumentException('O código do pedido é obrigatório para emitir a apólice.');
        }

        if (!is_finite($premio) || $premio < 0) {
            throw new InvalidArgumentException('O prêmio do seguro não pode ser negativo.');
        }

        // Número derivado do código do pedido (ex.: AP-VC-1003): emitir não gera efeito colateral.
        $this->numero = self::PREFIXO . $codigoPedido;
        $this->codigoPedido = $codigoPedido;
        $this->premio = round($premio, 2);
    }

    // Getters
    public function getNumero(): string {
        return $this->numero;
    }

    public function getCodigoPedido(): string {
        return $this->codigoPedido;
    }

    public function getPremio(): float {
        return $this->premio;
    }
}