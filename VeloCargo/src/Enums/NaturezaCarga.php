<?php

declare(strict_types=1);

namespace VeloCargo\Enums;

enum NaturezaCarga: string {
    case GERAL = 'GERAL';
    case FRAGIL = 'FRAGIL';
    case REFRIGERADA = 'REFRIGERADA';

    public function rotulo(): string {
        return match ($this) {
            self::GERAL => 'Carga Geral',
            self::FRAGIL => 'Carga Frágil',
            self::REFRIGERADA => 'Carga Refrigerada',
        };
    }
}