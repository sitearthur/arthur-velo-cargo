<?php

declare(strict_types=1);

namespace VeloCargo\Enums;

enum TipoPercurso: string {
    case URBANO = 'URBANO';
    case INTERMUNICIPAL = 'INTERMUNICIPAL';

    public function rotulo(): string {
        return match ($this) {
            self::URBANO => 'Urbano',
            self::INTERMUNICIPAL => 'Intermunicipal',
        };
    }
}