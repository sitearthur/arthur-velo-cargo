<?php

declare(strict_types=1);

namespace VeloCargo\Dominio;

use DomainException;
use InvalidArgumentException;
use VeloCargo\Contratos\Seguravel;
use VeloCargo\Enums\NaturezaCarga;

// Resultado financeiro imutável, criado uma única vez na alocação do pedido.
final class DetalhamentoFinanceiro implements Seguravel {
    public const TAXA_PREMIO = 0.03;
    public const LIMITE_ALTO_VALOR = 2000.0;

    private readonly string $codigoPedido;
    private readonly string $placaVeiculo;
    private readonly float $pesoTotalKg;
    private readonly bool $possuiCargaFragil;
    private readonly bool $possuiCargaRefrigerada;
    private readonly float $custoBase;
    private readonly float $adicionalManuseio;
    private readonly float $adicionalTermico;
    private readonly float $desconto;
    private readonly float $freteFinal;
    private readonly float $premio;
    private readonly ?Apolice $apolice;

    public function __construct(
        string $codigoPedido,
        string $placaVeiculo,
        float $pesoTotalKg,
        bool $possuiCargaFragil,
        bool $possuiCargaRefrigerada,
        float $custoBase,
        float $adicionalManuseio,
        float $adicionalTermico,
        float $desconto
    ) {
        $codigoPedido = trim($codigoPedido);
        $placaVeiculo = trim($placaVeiculo);
        if ($codigoPedido === '' || $placaVeiculo === '') {
            throw new InvalidArgumentException('Código do pedido e placa do veículo são obrigatórios no detalhamento.');
        }

        if (!is_finite($pesoTotalKg) || $pesoTotalKg <= 0) {
            throw new InvalidArgumentException('O peso total do detalhamento deve ser maior que zero.');
        }

        // Cada componente é arredondado a 2 casas; o frete final é a soma dos componentes já arredondados.
        $custoBase = self::normalizarValor($custoBase, 'custo base');
        $adicionalManuseio = self::normalizarValor($adicionalManuseio, 'adicional de manuseio');
        $adicionalTermico = self::normalizarValor($adicionalTermico, 'adicional térmico');
        $desconto = self::normalizarValor($desconto, 'desconto');

        if ($adicionalManuseio > 0 && !$possuiCargaFragil) {
            throw new InvalidArgumentException('Adicional de manuseio exige ao menos um volume frágil.');
        }

        if ($adicionalTermico > 0 && !$possuiCargaRefrigerada) {
            throw new InvalidArgumentException('Adicional térmico exige ao menos um volume refrigerado.');
        }

        if ($desconto > round($custoBase + $adicionalManuseio + $adicionalTermico, 2)) {
            throw new InvalidArgumentException('O desconto não pode exceder o valor do frete antes do desconto.');
        }

        $this->codigoPedido = $codigoPedido;
        $this->placaVeiculo = $placaVeiculo;
        $this->pesoTotalKg = $pesoTotalKg;
        $this->possuiCargaFragil = $possuiCargaFragil;
        $this->possuiCargaRefrigerada = $possuiCargaRefrigerada;
        $this->custoBase = $custoBase;
        $this->adicionalManuseio = $adicionalManuseio;
        $this->adicionalTermico = $adicionalTermico;
        $this->desconto = $desconto;
        $this->freteFinal = round($custoBase + $adicionalManuseio + $adicionalTermico - $desconto, 2);

        // Seguro obrigatório: carga frágil, refrigerada ou frete de alto valor (medido pelo frete final).
        if ($this->exigeSeguro()) {
            $this->premio = round($this->freteFinal * self::TAXA_PREMIO, 2);
            $this->apolice = new Apolice($codigoPedido, $this->premio);
        } else {
            $this->premio = 0.0;
            $this->apolice = null;
        }
    }

    public function exigeSeguro(): bool {
        return $this->possuiCargaFragil
            || $this->possuiCargaRefrigerada
            || $this->freteFinal > self::LIMITE_ALTO_VALOR;
    }

    public function calcularPremio(): float {
        return $this->premio;
    }

    public function emitirApolice(): Apolice {
        if ($this->apolice === null) {
            throw new DomainException('Este frete não exige seguro; não há apólice a emitir.');
        }

        return $this->apolice;
    }

    // Garante que o detalhamento pertence a este pedido, a este veículo e à carga atual.
    public function correspondeA(PedidoFrete $pedido, Veiculo $veiculo): bool {
        return $this->codigoPedido === $pedido->getCodigo()
            && $this->placaVeiculo === $veiculo->getPlaca()
            && abs($this->pesoTotalKg - $pedido->getPesoTotal()) < 0.0001
            && $this->possuiCargaFragil === $pedido->contemNatureza(NaturezaCarga::FRAGIL)
            && $this->possuiCargaRefrigerada === $pedido->contemNatureza(NaturezaCarga::REFRIGERADA);
    }

    public function subtotalAntesDoDesconto(): float {
        return round($this->custoBase + $this->adicionalManuseio + $this->adicionalTermico, 2);
    }

    // Total cobrado do cliente: frete final + prêmio do seguro.
    public function totalCobrado(): float {
        return round($this->freteFinal + $this->premio, 2);
    }

    private static function normalizarValor(float $valor, string $nome): float {
        if (!is_finite($valor) || $valor < 0) {
            throw new InvalidArgumentException("O valor de {$nome} não pode ser negativo.");
        }

        return round($valor, 2);
    }

    // Getters
    public function getCodigoPedido(): string {
        return $this->codigoPedido;
    }

    public function getPlacaVeiculo(): string {
        return $this->placaVeiculo;
    }

    public function getPesoTotalKg(): float {
        return $this->pesoTotalKg;
    }

    public function possuiCargaFragil(): bool {
        return $this->possuiCargaFragil;
    }

    public function possuiCargaRefrigerada(): bool {
        return $this->possuiCargaRefrigerada;
    }

    public function getCustoBase(): float {
        return $this->custoBase;
    }

    public function getAdicionalManuseio(): float {
        return $this->adicionalManuseio;
    }

    public function getAdicionalTermico(): float {
        return $this->adicionalTermico;
    }

    public function getDesconto(): float {
        return $this->desconto;
    }

    public function getFreteFinal(): float {
        return $this->freteFinal;
    }

    public function getPremio(): float {
        return $this->premio;
    }

    public function getApolice(): ?Apolice {
        return $this->apolice;
    }
}