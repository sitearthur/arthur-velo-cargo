<?php

declare(strict_types=1);

namespace VeloCargo\Dominio;

use InvalidArgumentException;
use VeloCargo\Enums\NaturezaCarga;
use VeloCargo\Enums\TipoPercurso;

class Motocicleta extends Veiculo {
    // Limite rígido de peso da categoria.
    public const LIMITE_PESO_KG = 30.0;

    private const CUSTO_POR_KM = 1.20;
    private const TAXA_POR_KG = 0.80;

    private readonly int $cilindrada;
    private readonly bool $bauTermico;

    public function __construct(
        string $placa,
        string $modelo,
        int $ano,
        float $capacidadeKg,
        int $cilindrada,
        bool $bauTermico
    ) {
        if ($capacidadeKg > self::LIMITE_PESO_KG) {
            throw new InvalidArgumentException(
                'A capacidade de uma motocicleta não pode exceder ' . $this->formatarNumero(self::LIMITE_PESO_KG) . ' kg.'
            );
        }

        if ($cilindrada <= 0) {
            throw new InvalidArgumentException('A cilindrada deve ser maior que zero.');
        }

        parent::__construct($placa, $modelo, $ano, $capacidadeKg);

        $this->cilindrada = $cilindrada;
        $this->bauTermico = $bauTermico;
    }

    public function tipo(): string {
        return 'Motocicleta de Entrega Rápida';
    }

    public function custoPorKm(): float {
        return self::CUSTO_POR_KM;
    }

    public function taxaPorKg(): float {
        return self::TAXA_POR_KG;
    }

    public function especificacoes(): array {
        return [
            'Cilindrada' => $this->cilindrada . ' cc',
            'Baú térmico' => $this->formatarBooleano($this->bauTermico),
            'Operação' => 'Exclusivamente urbana',
        ];
    }

    protected function validarRegrasEspecificas(PedidoFrete $pedido): ?string {
        // Perecíveis e farmacêuticos: somente o caminhão refrigerado, mesmo com baú térmico.
        if ($pedido->contemNatureza(NaturezaCarga::REFRIGERADA)) {
            return 'Motocicleta não está autorizada a transportar carga refrigerada.';
        }

        if ($pedido->getPercurso() !== TipoPercurso::URBANO) {
            return 'Motocicleta opera exclusivamente em perímetro urbano.';
        }

        return null;
    }

    // Getters
    public function getCilindrada(): int {
        return $this->cilindrada;
    }

    public function isBauTermico(): bool {
        return $this->bauTermico;
    }
}