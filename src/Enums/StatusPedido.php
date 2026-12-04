<?php

declare(strict_types=1);

namespace VeloCargo\Enums;

enum StatusPedido: string {
    case REGISTRADO = 'REGISTRADO';
    case ALOCADO = 'ALOCADO';
    case EM_TRANSITO = 'EM_TRANSITO';
    case ENTREGUE = 'ENTREGUE';

    public function rotulo(): string {
        return match ($this) {
            self::REGISTRADO => 'Registrado',
            self::ALOCADO => 'Alocado',
            self::EM_TRANSITO => 'Em trânsito',
            self::ENTREGUE => 'Entregue',
        };
    }
}