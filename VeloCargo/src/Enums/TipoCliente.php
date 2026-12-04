<?php

declare(strict_types=1);

namespace VeloCargo\Enums;

enum TipoCliente: string {
    case PADRAO = 'PADRAO';
    case CORPORATIVO = 'CORPORATIVO';

    public function rotulo(): string {
        return match ($this) {
            self::PADRAO => 'Padrão',
            self::CORPORATIVO => 'Corporativo',
        };
    }
}