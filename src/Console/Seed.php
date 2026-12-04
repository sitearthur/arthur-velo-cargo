<?php

declare(strict_types=1);

namespace VeloCargo\Console;

use VeloCargo\Dominio\CaminhaoRefrigerado;
use VeloCargo\Dominio\Cliente;
use VeloCargo\Dominio\Motocicleta;
use VeloCargo\Dominio\UtilitarioUrbano;
use VeloCargo\Dominio\Volume;
use VeloCargo\Enums\NaturezaCarga;
use VeloCargo\Enums\TipoCliente;
use VeloCargo\Enums\TipoPercurso;
use VeloCargo\Repositorios\ClienteRepositorio;
use VeloCargo\Repositorios\FrotaRepositorio;
use VeloCargo\Servicos\ServicoDespacho;

// Carga inicial: usa os mesmos serviços do menu, então histórico, apólice e contador nascem corretos.
final class Seed {
    public function __construct(
        private readonly FrotaRepositorio $frota,
        private readonly ClienteRepositorio $clientes,
        private readonly ServicoDespacho $despacho
    ) {}

    public function carregar(): void {
        $moto = new Motocicleta('MTO4F21', 'Honda CG 160 Start', 2024, 30.0, 160, true);
        $vuc = new UtilitarioUrbano('VUC2B34', 'Renault Master Furgão', 2023, 1500.0, 12.0, true);
        $caminhao = new CaminhaoRefrigerado('FRI5C67', 'Mercedes-Benz Accelo 1016 Frigorífico', 2022, 5000.0, -18.0, true);

        foreach ([$moto, $vuc, $caminhao] as $veiculo) {
            $this->frota->adicionar($veiculo);
        }

        $marina = new Cliente(
            'Marina Souza Alves',
            '123.456.789-09',
            'Rua das Acácias, 120 - Centro, São Paulo/SP',
            TipoCliente::PADRAO
        );
        $alfa = new Cliente(
            'Distribuidora Alfa Alimentos S.A.',
            '12.345.678/0001-95',
            'Av. Industrial, 900 - Galpão 4, Guarulhos/SP',
            TipoCliente::CORPORATIVO
        );

        $this->clientes->adicionar($marina);
        $this->clientes->adicionar($alfa);

        // VC-1001: corporativo, intermunicipal, carga frágil; já alocado ao VUC (fica em rota).
        $pedido1 = $this->despacho->registrarPedido(
            $alfa,
            'Supermercado Bom Preço',
            'Rua XV de Novembro, 300 - Campinas/SP',
            80.0,
            TipoPercurso::INTERMUNICIPAL
        );
        $pedido1->adicionarVolume(new Volume('Caixas de porcelana', 40.0, NaturezaCarga::FRAGIL));
        $pedido1->adicionarVolume(new Volume('Caixas de utensílios', 60.0, NaturezaCarga::GERAL));
        $this->despacho->alocar($pedido1, $vuc);

        // VC-1002: urbano, carga refrigerada; fica REGISTRADO para testar a alocação no menu.
        $pedido2 = $this->despacho->registrarPedido(
            $marina,
            'Farmácia Saúde Viva',
            'Av. Paulista, 1500 - Bela Vista, São Paulo/SP',
            12.0,
            TipoPercurso::URBANO
        );
        $pedido2->adicionarVolume(new Volume('Vacinas em caixa térmica', 8.5, NaturezaCarga::REFRIGERADA));
        $pedido2->adicionarVolume(new Volume('Insumos de aplicação', 3.0, NaturezaCarga::GERAL));
    }
}