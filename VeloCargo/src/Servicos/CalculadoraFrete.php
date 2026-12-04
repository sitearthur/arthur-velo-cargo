<?php

declare(strict_types=1);

namespace VeloCargo\Servicos;

use DomainException;
use VeloCargo\Dominio\DetalhamentoFinanceiro;
use VeloCargo\Dominio\PedidoFrete;
use VeloCargo\Dominio\Veiculo;
use VeloCargo\Enums\NaturezaCarga;

// Cálculo puro: não altera pedido nem veículo, apenas devolve o detalhamento imutável.
final class CalculadoraFrete {
    public const TAXA_MANUSEIO_FRAGIL = 0.12;
    public const TAXA_CONTROLE_TERMICO = 0.18;
    public const TAXA_DESCONTO_CORPORATIVO = 0.08;
    public const DISTANCIA_MINIMA_DESCONTO_KM = 50.0;

    public function calcular(PedidoFrete $pedido, Veiculo $veiculo): DetalhamentoFinanceiro {
        if ($pedido->getVolumes() === []) {
            throw new DomainException('Não é possível calcular o frete de um pedido sem volumes.');
        }

        $possuiFragil = $pedido->contemNatureza(NaturezaCarga::FRAGIL);
        $possuiRefrigerada = $pedido->contemNatureza(NaturezaCarga::REFRIGERADA);

        // Custo base: distância × custo/km do veículo + peso × taxa/kg da categoria.
        $custoBase = round(
            $pedido->getDistanciaKm() * $veiculo->custoPorKm()
            + $pedido->getPesoTotal() * $veiculo->taxaPorKg(),
            2
        );

        // Adicionais incidem sobre o custo base e se somam quando há os dois tipos de carga.
        $adicionalManuseio = $possuiFragil ? round($custoBase * self::TAXA_MANUSEIO_FRAGIL, 2) : 0.0;
        $adicionalTermico = $possuiRefrigerada ? round($custoBase * self::TAXA_CONTROLE_TERMICO, 2) : 0.0;

        $subtotal = round($custoBase + $adicionalManuseio + $adicionalTermico, 2);
        $desconto = $this->calcularDesconto($pedido, $subtotal);

        return new DetalhamentoFinanceiro(
            $pedido->getCodigo(),
            $veiculo->getPlaca(),
            $pedido->getPesoTotal(),
            $possuiFragil,
            $possuiRefrigerada,
            $custoBase,
            $adicionalManuseio,
            $adicionalTermico,
            $desconto
        );
    }

    // Corporativo, distância estritamente maior que 50 km: 8% sobre o frete (o seguro fica de fora).
    private function calcularDesconto(PedidoFrete $pedido, float $subtotal): float {
        if (
            $pedido->getRemetente()->isCorporativo()
            && $pedido->getDistanciaKm() > self::DISTANCIA_MINIMA_DESCONTO_KM
        ) {
            return round($subtotal * self::TAXA_DESCONTO_CORPORATIVO, 2);
        }

        return 0.0;
    }
}