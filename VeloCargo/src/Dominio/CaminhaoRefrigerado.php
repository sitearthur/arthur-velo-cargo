<?php

declare(strict_types=1);

namespace VeloCargo\Dominio;

use VeloCargo\Enums\NaturezaCarga;

class CaminhaoRefrigerado extends Veiculo {
    private const CUSTO_POR_KM = 4.50;
    private const TAXA_POR_KG = 0.70;

    private readonly float $temperaturaMinima;
    private readonly bool $certificadoSanitarioVigente;

    public function __construct(
        string $placa,
        string $modelo,
        int $ano,
        float $capacidadeKg,
        float $temperaturaMinima,
        bool $certificadoSanitarioVigente
    ) {
        parent::__construct($placa, $modelo, $ano, $capacidadeKg);

        $this->temperaturaMinima = $temperaturaMinima;
        $this->certificadoSanitarioVigente = $certificadoSanitarioVigente;
    }

    public function tipo(): string {
        return 'Caminhão Refrigerado';
    }

    public function custoPorKm(): float {
        return self::CUSTO_POR_KM;
    }

    public function taxaPorKg(): float {
        return self::TAXA_POR_KG;
    }

    public function especificacoes(): array {
        return [
            'Temperatura mínima' => $this->formatarNumero($this->temperaturaMinima, 1) . ' °C',
            'Certificado sanitário' => $this->certificadoSanitarioVigente ? 'Vigente' : 'Vencido',
        ];
    }

    protected function validarRegrasEspecificas(PedidoFrete $pedido): ?string {
        // Único veículo autorizado a carga refrigerada, e só com certificado vigente.
        if ($pedido->contemNatureza(NaturezaCarga::REFRIGERADA) && !$this->certificadoSanitarioVigente) {
            return 'Certificado sanitário do caminhão não está vigente; não pode transportar carga refrigerada.';
        }

        return null;
    }

    // Getters
    public function getTemperaturaMinima(): float {
        return $this->temperaturaMinima;
    }

    public function isCertificadoSanitarioVigente(): bool {
        return $this->certificadoSanitarioVigente;
    }
}