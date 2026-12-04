<?php

declare(strict_types=1);

namespace VeloCargo\Console;

use Closure;
use DomainException;
use InvalidArgumentException;
use VeloCargo\Dominio\CaminhaoRefrigerado;
use VeloCargo\Dominio\Cliente;
use VeloCargo\Dominio\Motocicleta;
use VeloCargo\Dominio\PedidoFrete;
use VeloCargo\Dominio\UtilitarioUrbano;
use VeloCargo\Dominio\Veiculo;
use VeloCargo\Dominio\Volume;
use VeloCargo\Enums\NaturezaCarga;
use VeloCargo\Enums\TipoCliente;
use VeloCargo\Enums\TipoPercurso;
use VeloCargo\Repositorios\ClienteRepositorio;
use VeloCargo\Repositorios\FrotaRepositorio;
use VeloCargo\Servicos\RelatorioService;
use VeloCargo\Servicos\ServicoDespacho;

// Formulários de cadastro: leem os dados, criam os objetos de domínio e guardam nos repositórios.
final class Formularios {
    public function __construct(
        private readonly Tela $tela,
        private readonly Entrada $entrada,
        private readonly FrotaRepositorio $frota,
        private readonly ClienteRepositorio $clientes,
        private readonly ServicoDespacho $despacho,
        private readonly RelatorioService $relatorios
    ) {}

    public function novoCliente(): void {
        $this->tela->abrir('NOVO CLIENTE');

        $cliente = $this->repetirAteConcluir(fn (): Cliente => $this->lerCliente());
        if ($cliente === null) {
            $this->tela->avisar('Cadastro de cliente cancelado.');

            return;
        }

        $this->tela->avisar(sprintf('Cliente cadastrado: %s (%s).', $cliente->getNome(), $cliente->getTipo()->rotulo()));
    }

    public function novoVeiculo(): void {
        $this->tela->abrir('NOVO VEÍCULO');

        $veiculo = $this->repetirAteConcluir(fn (): Veiculo => $this->lerVeiculo());
        if ($veiculo === null) {
            $this->tela->avisar('Cadastro de veículo cancelado.');

            return;
        }

        $this->tela->avisar(sprintf(
            'Veículo cadastrado: %s - %s (%s).',
            $veiculo->getPlaca(),
            $veiculo->tipo(),
            $veiculo->getModelo()
        ));
    }

    // Devolve o pedido criado (para o menu abrir a ficha) ou null se o operador cancelou.
    public function novoPedido(): ?PedidoFrete {
        if ($this->clientes->todos() === []) {
            $this->tela->avisar('Cadastre ao menos um cliente antes de criar um pedido (Cadastros > Novo cliente).');

            return null;
        }

        $this->tela->abrir('NOVO PEDIDO DE FRETE');
        $this->tela->escrever('Clientes remetentes:');
        $this->tela->escrever($this->relatorios->listaClientes());
        $this->tela->escrever();

        $pedido = $this->repetirAteConcluir(fn (): ?PedidoFrete => $this->lerPedido());
        if ($pedido === null) {
            $this->tela->avisar('Novo pedido cancelado.');

            return null;
        }

        $this->tela->avisar(sprintf('Pedido %s registrado. Adicione os volumes para poder alocar um veículo.', $pedido->getCodigo()));

        return $pedido;
    }

    // Usado pela ficha do pedido; imprime os campos na própria tela, sem limpar.
    public function novoVolume(): Volume {
        $descricao = $this->entrada->lerTexto('Descrição do volume');
        $peso = $this->entrada->lerNumeroPositivo('Peso do volume (kg)');

        $naturezas = NaturezaCarga::cases();
        $indice = $this->escolherOpcao(
            'Natureza da carga',
            array_map(static fn (NaturezaCarga $natureza): string => $natureza->rotulo(), $naturezas)
        );

        return new Volume($descricao, $peso, $naturezas[$indice]);
    }

    // Recusas de validação mostram o motivo e permitem corrigir; devolve null se o operador desistir.
    private function repetirAteConcluir(Closure $formulario): mixed {
        while (true) {
            try {
                return $formulario();
            } catch (InvalidArgumentException | DomainException $erro) {
                $this->tela->escrever();
                $this->tela->escrever('!! Operação não realizada: ' . $erro->getMessage());

                if (!$this->entrada->lerSimNao('Deseja corrigir e tentar novamente')) {
                    return null;
                }

                $this->tela->escrever();
            }
        }
    }

    private function lerCliente(): Cliente {
        $nome = $this->entrada->lerTexto('Nome / razão social');
        $documento = $this->entrada->lerTexto('CPF ou CNPJ');
        $endereco = $this->entrada->lerTexto('Endereço de coleta');

        $tipos = TipoCliente::cases();
        $indice = $this->escolherOpcao(
            'Tipo de cliente',
            array_map(static fn (TipoCliente $tipo): string => $tipo->rotulo(), $tipos)
        );

        $cliente = new Cliente($nome, $documento, $endereco, $tipos[$indice]);
        $this->clientes->adicionar($cliente);

        return $cliente;
    }

    private function lerVeiculo(): Veiculo {
        $categoria = $this->escolherOpcao('Categoria', [
            'Motocicleta de Entrega Rápida',
            'Utilitário Urbano (VUC)',
            'Caminhão Refrigerado',
        ]);

        $placa = $this->entrada->lerTexto('Placa (ex.: ABC-1234 ou ABC1D23)');
        $modelo = $this->entrada->lerTexto('Modelo');
        $ano = $this->entrada->lerInteiro('Ano de fabricação', 1950, (int) date('Y') + 1);

        $rotuloCapacidade = 'Capacidade máxima de carga (kg)';
        if ($categoria === 0) {
            $rotuloCapacidade .= ' - limite da moto: ' . $this->relatorios->numero(Motocicleta::LIMITE_PESO_KG) . ' kg';
        }
        $capacidade = $this->entrada->lerNumeroPositivo($rotuloCapacidade);

        if ($categoria === 0) {
            $cilindrada = $this->entrada->lerInteiro('Cilindrada (cc)', 1);
            $bauTermico = $this->entrada->lerSimNao('Possui baú térmico');
            $veiculo = new Motocicleta($placa, $modelo, $ano, $capacidade, $cilindrada, $bauTermico);
        } elseif ($categoria === 1) {
            $volume = $this->entrada->lerNumeroPositivo('Volume interno (m³)');
            $eixoReforcado = $this->entrada->lerSimNao('Possui eixo reforçado');
            $veiculo = new UtilitarioUrbano($placa, $modelo, $ano, $capacidade, $volume, $eixoReforcado);
        } else {
            $temperatura = $this->entrada->lerNumero('Temperatura mínima suportada (°C)');
            $certificado = $this->entrada->lerSimNao('Certificado sanitário vigente');
            $veiculo = new CaminhaoRefrigerado($placa, $modelo, $ano, $capacidade, $temperatura, $certificado);
        }

        $this->frota->adicionar($veiculo);

        return $veiculo;
    }

    // Retorna null quando o operador cancela (0) na escolha do remetente.
    private function lerPedido(): ?PedidoFrete {
        $clientes = array_values($this->clientes->todos());

        $escolha = $this->entrada->lerInteiro('Número do cliente remetente (0 para cancelar)', 0, count($clientes));
        if ($escolha === 0) {
            return null;
        }

        $destinatario = $this->entrada->lerTexto('Nome do destinatário');
        $enderecoEntrega = $this->entrada->lerTexto('Endereço de entrega');
        $distancia = $this->entrada->lerNumeroPositivo('Distância estimada (km)');

        $indicePercurso = $this->escolherOpcao('Tipo de percurso', [
            sprintf('Urbano (até %s km)', $this->relatorios->numero(PedidoFrete::LIMITE_DISTANCIA_URBANA_KM, 0)),
            'Intermunicipal',
        ]);
        $percurso = $indicePercurso === 0 ? TipoPercurso::URBANO : TipoPercurso::INTERMUNICIPAL;

        return $this->despacho->registrarPedido($clientes[$escolha - 1], $destinatario, $enderecoEntrega, $distancia, $percurso);
    }

    /**
     * Exibe as opções numeradas e devolve o índice (a partir de 0) da escolhida.
     *
     * @param string[] $textos
     */
    private function escolherOpcao(string $rotulo, array $textos): int {
        $textos = array_values($textos);
        foreach ($textos as $indice => $texto) {
            $this->tela->escrever(sprintf('%2d) %s', $indice + 1, $texto));
        }

        return $this->entrada->lerInteiro($rotulo, 1, count($textos)) - 1;
    }
}