<?php

declare(strict_types=1);

use VeloCargo\Console\Entrada;
use VeloCargo\Console\FichaPedido;
use VeloCargo\Console\Formularios;
use VeloCargo\Console\Menu;
use VeloCargo\Console\Seed;
use VeloCargo\Console\Tela;
use VeloCargo\Repositorios\ClienteRepositorio;
use VeloCargo\Repositorios\FrotaRepositorio;
use VeloCargo\Repositorios\PedidoRepositorio;
use VeloCargo\Servicos\CalculadoraFrete;
use VeloCargo\Servicos\RelatorioService;
use VeloCargo\Servicos\ServicoDespacho;

if (PHP_SAPI !== 'cli') {
    exit('Este sistema funciona apenas no terminal. Execute: php index.php' . PHP_EOL);
}

date_default_timezone_set('America/Sao_Paulo');

// Autoload PSR-4 sem Composer: VeloCargo\Dominio\Veiculo => src/Dominio/Veiculo.php
spl_autoload_register(static function (string $classe): void {
    $prefixo = 'VeloCargo\\';
    if (strncmp($classe, $prefixo, strlen($prefixo)) !== 0) {
        return;
    }

    $arquivo = __DIR__ . '/src/' . str_replace('\\', '/', substr($classe, strlen($prefixo))) . '.php';
    if (is_file($arquivo)) {
        require $arquivo;
    }
});

try {
    // Tela configura UTF-8 e a limpeza do terminal (inclusive no Windows).
    $tela = new Tela();
    $entrada = new Entrada();

    $frota = new FrotaRepositorio();
    $clientes = new ClienteRepositorio();
    $pedidos = new PedidoRepositorio();

    $despacho = new ServicoDespacho($frota, $pedidos, new CalculadoraFrete());
    $relatorios = new RelatorioService($frota, $clientes, $pedidos);

    (new Seed($frota, $clientes, $despacho))->carregar();

    $formularios = new Formularios($tela, $entrada, $frota, $clientes, $despacho, $relatorios);
    $ficha = new FichaPedido($tela, $entrada, $pedidos, $despacho, $relatorios, $formularios);

    (new Menu($tela, $entrada, $formularios, $ficha, $relatorios))->iniciar();
} catch (RuntimeException $erro) {
    echo PHP_EOL . $erro->getMessage() . ' Expediente finalizado.' . PHP_EOL;
} catch (Throwable $erro) {
    echo PHP_EOL . 'Erro inesperado: ' . $erro->getMessage() . PHP_EOL;
    exit(1);
}