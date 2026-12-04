<?php

declare(strict_types=1);

namespace VeloCargo\Dominio;

use DateTimeImmutable;
use InvalidArgumentException;

final class EventoRastreamento {
    private readonly DateTimeImmutable $dataHora;
    private readonly string $descricao;

    public function __construct(string $descricao, ?DateTimeImmutable $dataHora = null) {
        $descricao = trim($descricao);
        if ($descricao === '') {
            throw new InvalidArgumentException('A descrição do evento é obrigatória.');
        }

        $this->descricao = $descricao;
        $this->dataHora = $dataHora ?? new DateTimeImmutable();
    }

    public function formatar(): string {
        return sprintf('[%s] %s', $this->dataHora->format('d/m/Y H:i:s'), $this->descricao);
    }

    // Getters
    public function getDataHora(): DateTimeImmutable {
        return $this->dataHora;
    }

    public function getDescricao(): string {
        return $this->descricao;
    }
}