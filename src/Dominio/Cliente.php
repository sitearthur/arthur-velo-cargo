<?php

declare(strict_types=1);

namespace VeloCargo\Dominio;

use InvalidArgumentException;
use VeloCargo\Enums\TipoCliente;

final class Cliente {
    private readonly string $nome;
    private readonly string $documento;
    private readonly string $enderecoColeta;
    private readonly TipoCliente $tipo;

    public function __construct(string $nome, string $documento, string $enderecoColeta, TipoCliente $tipo) {
        $nome = trim($nome);
        if ($nome === '') {
            throw new InvalidArgumentException('O nome/razão social do cliente é obrigatório.');
        }

        // Validação apenas de formato: 11 dígitos (CPF) ou 14 dígitos (CNPJ).
        $digitos = (string) preg_replace('/\D/', '', $documento);
        if (strlen($digitos) !== 11 && strlen($digitos) !== 14) {
            throw new InvalidArgumentException('Documento inválido. Informe um CPF (11 dígitos) ou CNPJ (14 dígitos).');
        }

        $enderecoColeta = trim($enderecoColeta);
        if ($enderecoColeta === '') {
            throw new InvalidArgumentException('O endereço de coleta é obrigatório.');
        }

        $this->nome = $nome;
        $this->documento = $digitos;
        $this->enderecoColeta = $enderecoColeta;
        $this->tipo = $tipo;
    }

    public function isCorporativo(): bool {
        return $this->tipo === TipoCliente::CORPORATIVO;
    }

    public function documentoFormatado(): string {
        if (strlen($this->documento) === 11) {
            return (string) preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $this->documento);
        }

        return (string) preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $this->documento);
    }

    // Getters
    public function getNome(): string {
        return $this->nome;
    }

    public function getDocumento(): string {
        return $this->documento;
    }

    public function getEnderecoColeta(): string {
        return $this->enderecoColeta;
    }

    public function getTipo(): TipoCliente {
        return $this->tipo;
    }
}