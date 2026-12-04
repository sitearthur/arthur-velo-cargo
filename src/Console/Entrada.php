<?php

declare(strict_types=1);

namespace VeloCargo\Console;

use RuntimeException;

// Leitura e validação das entradas do operador no terminal.
final class Entrada {
    public function lerTexto(string $rotulo): string {
        while (true) {
            $valor = $this->lerLinha($rotulo);
            if ($valor !== '') {
                return $valor;
            }

            $this->avisar('Este campo é obrigatório.');
        }
    }

    // Aceita qualquer número, inclusive negativo (ex.: temperatura). Vírgula ou ponto como decimal.
    public function lerNumero(string $rotulo): float {
        while (true) {
            $texto = $this->lerLinha($rotulo);
            if (preg_match('/^-?\d+([.,]\d+)?$/', $texto) === 1) {
                $numero = (float) str_replace(',', '.', $texto);
                if (is_finite($numero)) {
                    return $numero;
                }
            }

            $this->avisar('Valor inválido. Informe um número (ex.: 12,5).');
        }
    }

    // Peso e distância: valores negativos ou zero são recusados.
    public function lerNumeroPositivo(string $rotulo): float {
        while (true) {
            $numero = $this->lerNumero($rotulo);
            if ($numero > 0) {
                return $numero;
            }

            $this->avisar('O valor deve ser maior que zero.');
        }
    }

    public function lerInteiro(string $rotulo, int $minimo, int $maximo = PHP_INT_MAX): int {
        while (true) {
            $texto = $this->lerLinha($rotulo);
            if (preg_match('/^-?\d+$/', $texto) !== 1) {
                $this->avisar('Informe um número inteiro.');
                continue;
            }

            $numero = (int) $texto;
            if ($numero >= $minimo && $numero <= $maximo) {
                return $numero;
            }

            $this->avisar(
                $maximo === PHP_INT_MAX
                    ? sprintf('Informe um valor maior ou igual a %d.', $minimo)
                    : sprintf('Informe um valor entre %d e %d.', $minimo, $maximo)
            );
        }
    }

    // Lê "número da lista ou código". Devolve int (posição de 1 a $total na lista),
    // string (texto digitado, tratado como código) ou null quando o operador digita 0 para voltar.
    public function lerSelecao(string $rotulo, int $total): int|string|null {
        while (true) {
            $texto = $this->lerLinha($rotulo . ' (0 para voltar)');

            if ($texto === '') {
                $this->avisar('Informe o número da lista ou o código.');
                continue;
            }

            if ($texto === '0') {
                return null;
            }

            if (preg_match('/^\d+$/', $texto) === 1 && (int) $texto >= 1 && (int) $texto <= $total) {
                return (int) $texto;
            }

            return $texto;
        }
    }

    public function lerSimNao(string $pergunta): bool {
        while (true) {
            $resposta = strtolower($this->lerLinha($pergunta . ' (s/n)'));

            if (in_array($resposta, ['s', 'sim'], true)) {
                return true;
            }

            if (in_array($resposta, ['n', 'nao', 'não'], true)) {
                return false;
            }

            $this->avisar('Responda com "s" ou "n".');
        }
    }

    private function avisar(string $mensagem): void {
        echo '  ! ' . $mensagem . PHP_EOL;
    }

    private function lerLinha(string $rotulo): string {
        echo $rotulo . ': ';

        return trim($this->lerBruto());
    }

    // Se a entrada padrão for encerrada, interrompe em vez de repetir o prompt indefinidamente.
    private function lerBruto(): string {
        $linha = fgets(STDIN);
        if ($linha === false) {
            throw new RuntimeException('Entrada de dados encerrada.');
        }

        return $linha;
    }
}