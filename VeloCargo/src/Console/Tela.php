<?php

declare(strict_types=1);

namespace VeloCargo\Console;

// Saída de terminal: limpeza de tela, cabeçalhos e avisos da última ação.
final class Tela {
    public const LARGURA = 60;

    // Altere para false para manter o histórico de rolagem do terminal.
    private const LIMPAR_TELA = true;

    private const MODO_NENHUM = 0;
    private const MODO_ANSI = 1;
    private const MODO_CLS = 2;

    private int $modoLimpeza = self::MODO_NENHUM;

    /** @var string[] */
    private array $avisos = [];

    public function __construct() {
        $ehWindows = PHP_OS_FAMILY === 'Windows';

        if ($ehWindows) {
            $this->configurarUtf8();
        }

        // Fora de um terminal real (saída redirecionada) não há o que limpar.
        if (!self::LIMPAR_TELA || !stream_isatty(STDOUT)) {
            return;
        }

        if (!$ehWindows) {
            $this->modoLimpeza = self::MODO_ANSI;

            return;
        }

        $this->modoLimpeza = $this->ativarAnsiNoWindows() ? self::MODO_ANSI : self::MODO_CLS;
    }

    // Limpa a tela; devolve false quando a limpeza está desativada ou indisponível.
    public function limpar(): bool {
        if ($this->modoLimpeza === self::MODO_ANSI) {
            echo "\033[H\033[2J";

            return true;
        }

        if ($this->modoLimpeza === self::MODO_CLS) {
            system('cls');

            return true;
        }

        return false;
    }

    // Nova tela: limpa, mostra o título, o painel (opcional) e os avisos pendentes.
    public function abrir(string $titulo, string $painel = ''): void {
        if (!$this->limpar()) {
            $this->escrever();
        }

        $this->cabecalho($titulo);

        if ($painel !== '') {
            $this->escrever($painel);
            $this->divisoria();
        }

        $this->exibirAvisos();
    }

    // Título em destaque, sem limpar a tela.
    public function cabecalho(string $titulo): void {
        $linha = str_repeat('=', self::LARGURA);

        $this->escrever($linha);
        $this->escrever($titulo);
        $this->escrever($linha);
    }

    public function divisoria(): void {
        $this->escrever(str_repeat('-', self::LARGURA));
    }

    public function escrever(string $texto = ''): void {
        echo $texto . PHP_EOL;
    }

    // Aviso exibido no topo da próxima tela que for aberta.
    public function avisar(string $mensagem): void {
        $this->avisos[] = '>> ' . $mensagem;
    }

    public function avisarErro(string $mensagem): void {
        $this->avisos[] = '!! Operação não realizada: ' . $mensagem;
    }

    // Exibe e descarta os avisos pendentes (usado quando a tela não será reaberta).
    public function exibirAvisos(): void {
        if ($this->avisos === []) {
            return;
        }

        foreach ($this->avisos as $aviso) {
            $this->escrever($aviso);
        }

        $this->escrever();
        $this->avisos = [];
    }

    private function configurarUtf8(): void {
        if (function_exists('sapi_windows_cp_set')) {
            sapi_windows_cp_set(65001);
        }

        @shell_exec('chcp 65001 > nul');
    }

    private function ativarAnsiNoWindows(): bool {
        return function_exists('sapi_windows_vt100_support') && @sapi_windows_vt100_support(STDOUT, true);
    }
}