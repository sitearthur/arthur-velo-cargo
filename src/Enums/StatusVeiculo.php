<?php

declare(strict_types=1);

namespace VeloCargo\Enums;

enum StatusVeiculo: string {
    case DISPONIVEL = 'DISPONIVEL';
    case EM_ROTA = 'EM_ROTA';

    public function rotulo(): string {
        return match ($this) {
            self::DISPONIVEL => 'Disponível',
            self::EM_ROTA => 'Em rota',
        };
    }
}