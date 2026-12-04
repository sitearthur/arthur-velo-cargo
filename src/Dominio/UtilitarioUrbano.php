<?php

declare(strict_types=1);

namespace VeloCargo\Dominio;

use InvalidArgumentException;
use VeloCargo\Enums\NaturezaCarga;

class UtilitarioUrbano extends Veiculo {
    private const CUSTO_POR_KM = 2.80;
    private const TAXA_POR_KG = 0.50;

    private readonly float $volumeM3;
    private readonly bool $eixoReforcado;

    public function __construct(
        string $placa,
        string $modelo,
        int $ano,
        float $capacidadeKg,
        float $volumeM3,
        bool $eixoReforcado
    ) {
        if (!is_finite($volumeM3) || $volumeM3 <= 0) {
            throw new InvalidArgumentException('O volume interno deve ser maior que zero.');
        }

        parent::__construct($placa, $modelo, $ano, $capacidadeKg);

        $this->volumeM3 = $volumeM3;
        $this->eixoReforcado = $eixoReforcado;
    }

    public function tipo(): string {
        return 'Utilitário Urbano (VUC)';
    }

    public function custoPorKm(): float {
        return self::CUSTO_POR_KM;
    }

    public function taxaPorKg(): float {
        return self::TAXA_POR_KG;
    }

    public function especificacoes(): array {
        return [
            'Volume interno' => $this->formatarNumero($this->volumeM3) . ' m³',
            'Eixo reforçado' => $this->formatarBooleano($this->eixoReforcado),
        ];
    }

    protected function validarRegrasEspecificas(PedidoFrete $pedido): ?string {
        // Perecíveis e farmacêuticos: somente o caminhão refrigerado.
        if ($pedido->contemNatureza(NaturezaCarga::REFRIGERADA)) {
            return 'Utilitário urbano não está autorizado a transportar carga refrigerada.';
        }

        return null;
    }

    // Getters
    public function getVolumeM3(): float {
        return $this->volumeM3;
    }

    public function isEixoReforcado(): bool {
        return $this->eixoReforcado;
    }
}