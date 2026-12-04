<?php

declare(strict_types=1);

namespace VeloCargo\Dominio;

use DomainException;
use InvalidArgumentException;
use Throwable;
use VeloCargo\Enums\NaturezaCarga;
use VeloCargo\Enums\StatusPedido;
use VeloCargo\Enums\TipoPercurso;

final class PedidoFrete {
    // Pedido urbano só é aceito até esta distância (regra de integridade do percurso).
    public const LIMITE_DISTANCIA_URBANA_KM = 40.0;

    private const PREFIXO_CODIGO = 'VC-';
    private const NUMERO_INICIAL = 1001;

    // Contador global de pedidos criados na sessão; também origina o código sequencial.
    private static int $totalCriados = 0;

    private readonly string $codigo;
    private readonly Cliente $remetente;
    private readonly string $destinatarioNome;
    private readonly string $destinatarioEndereco;
    private readonly float $distanciaKm;
    private readonly TipoPercurso $percurso;

    /** @var Volume[] */
    private array $volumes = [];

    /** @var EventoRastreamento[] */
    private array $historico = [];

    private StatusPedido $status = StatusPedido::REGISTRADO;
    private ?Veiculo $veiculo = null;
    private ?DetalhamentoFinanceiro $detalhamento = null;

    public function __construct(
        Cliente $remetente,
        string $destinatarioNome,
        string $destinatarioEndereco,
        float $distanciaKm,
        TipoPercurso $percurso
    ) {
        // Toda a validação vem antes de qualquer efeito: pedido rejeitado não consome código.
        $destinatarioNome = trim($destinatarioNome);
        if ($destinatarioNome === '') {
            throw new InvalidArgumentException('O nome do destinatário é obrigatório.');
        }

        $destinatarioEndereco = trim($destinatarioEndereco);
        if ($destinatarioEndereco === '') {
            throw new InvalidArgumentException('O endereço de entrega é obrigatório.');
        }

        if (!is_finite($distanciaKm) || $distanciaKm <= 0) {
            throw new InvalidArgumentException('A distância deve ser maior que zero.');
        }

        if ($percurso === TipoPercurso::URBANO && $distanciaKm > self::LIMITE_DISTANCIA_URBANA_KM) {
            throw new InvalidArgumentException(sprintf(
                'Percurso urbano não pode exceder %s km. Use percurso intermunicipal para esta distância.',
                $this->formatarNumero(self::LIMITE_DISTANCIA_URBANA_KM, 0)
            ));
        }

        $this->remetente = $remetente;
        $this->destinatarioNome = $destinatarioNome;
        $this->destinatarioEndereco = $destinatarioEndereco;
        $this->distanciaKm = $distanciaKm;
        $this->percurso = $percurso;
        $this->codigo = self::PREFIXO_CODIGO . (self::NUMERO_INICIAL + self::$totalCriados);

        $this->registrarEvento(sprintf(
            'Pedido Registrado (percurso %s, %s km)',
            strtolower($percurso->rotulo()),
            $this->formatarNumero($distanciaKm)
        ));

        // Último passo: só aqui o contador global avança.
        self::$totalCriados++;
    }

    // O peso total só muda por inclusão/remoção de volumes, e só antes da alocação.
    public function adicionarVolume(Volume $volume): void {
        $this->exigirStatus(StatusPedido::REGISTRADO, 'adicionar volumes');
        $this->volumes[] = $volume;
    }

    // Recebe o índice (a partir de 0) do volume na lista do pedido.
    public function removerVolume(int $indice): Volume {
        $this->exigirStatus(StatusPedido::REGISTRADO, 'remover volumes');

        if (!isset($this->volumes[$indice])) {
            throw new InvalidArgumentException('Volume inexistente: índice fora da lista do pedido.');
        }

        $removido = $this->volumes[$indice];
        array_splice($this->volumes, $indice, 1);

        return $removido;
    }

    public function contemNatureza(NaturezaCarga $natureza): bool {
        foreach ($this->volumes as $volume) {
            if ($volume->getNatureza() === $natureza) {
                return true;
            }
        }

        return false;
    }

    // Valida tudo antes de alterar qualquer campo; se o veículo ainda recusar, desfaz as mudanças.
    public function alocar(Veiculo $veiculo, DetalhamentoFinanceiro $detalhamento): void {
        $this->exigirStatus(StatusPedido::REGISTRADO, 'alocar veículo');

        if ($this->volumes === []) {
            throw new DomainException('Não é possível alocar um pedido sem volumes.');
        }

        $motivo = $veiculo->validarPara($this);
        if ($motivo !== null) {
            throw new DomainException($motivo);
        }

        if (!$detalhamento->correspondeA($this, $veiculo)) {
            throw new DomainException('O detalhamento financeiro não corresponde a este pedido e veículo.');
        }

        $this->veiculo = $veiculo;
        $this->status = StatusPedido::ALOCADO;

        try {
            $veiculo->reservar($this);
        } catch (Throwable $erro) {
            $this->veiculo = null;
            $this->status = StatusPedido::REGISTRADO;
            throw $erro;
        }

        $this->detalhamento = $detalhamento;

        $descricao = sprintf('Alocado ao Veículo %s (%s)', $veiculo->getPlaca(), $veiculo->tipo());
        if ($detalhamento->getApolice() !== null) {
            $descricao .= sprintf(' — Apólice %s emitida', $detalhamento->getApolice()->getNumero());
        }

        $this->registrarEvento($descricao);
    }

    public function iniciarTransito(): void {
        $this->exigirStatus(StatusPedido::ALOCADO, 'iniciar o trânsito');

        $this->status = StatusPedido::EM_TRANSITO;
        $this->registrarEvento('Em Trânsito');
    }

    // Ao entregar, o pedido libera o veículo; se a liberação falhar, o status é restaurado.
    public function entregar(): void {
        $this->exigirStatus(StatusPedido::EM_TRANSITO, 'registrar a entrega');

        $this->status = StatusPedido::ENTREGUE;

        try {
            $this->veiculo?->liberar($this);
        } catch (Throwable $erro) {
            $this->status = StatusPedido::EM_TRANSITO;
            throw $erro;
        }

        $this->registrarEvento('Entregue');
    }

    // Ocorrência não altera o status; só é vedada depois da entrega.
    public function registrarOcorrencia(string $descricao): void {
        if ($this->status === StatusPedido::ENTREGUE) {
            throw new DomainException('Não é possível registrar ocorrência em um pedido já entregue.');
        }

        $descricao = trim($descricao);
        if ($descricao === '') {
            throw new InvalidArgumentException('A descrição da ocorrência é obrigatória.');
        }

        $this->registrarEvento('Ocorrência: ' . $descricao);
    }

    private function registrarEvento(string $descricao): void {
        $this->historico[] = new EventoRastreamento($descricao);
    }

    private function exigirStatus(StatusPedido $esperado, string $acao): void {
        if ($this->status !== $esperado) {
            throw new DomainException(sprintf(
                'Não é possível %s: o pedido %s está "%s" (esperado: "%s").',
                $acao,
                $this->codigo,
                $this->status->rotulo(),
                $esperado->rotulo()
            ));
        }
    }

    private function formatarNumero(float $valor, int $casas = 2): string {
        return number_format($valor, $casas, ',', '.');
    }

    // Getters
    public function getCodigo(): string {
        return $this->codigo;
    }

    public function getRemetente(): Cliente {
        return $this->remetente;
    }

    public function getDestinatarioNome(): string {
        return $this->destinatarioNome;
    }

    public function getDestinatarioEndereco(): string {
        return $this->destinatarioEndereco;
    }

    public function getDistanciaKm(): float {
        return $this->distanciaKm;
    }

    public function getPercurso(): TipoPercurso {
        return $this->percurso;
    }

    public function getStatus(): StatusPedido {
        return $this->status;
    }

    public function getVeiculo(): ?Veiculo {
        return $this->veiculo;
    }

    public function getDetalhamento(): ?DetalhamentoFinanceiro {
        return $this->detalhamento;
    }

    // Peso calculado dinamicamente pela soma dos volumes; não existe setter.
    public function getPesoTotal(): float {
        $total = 0.0;
        foreach ($this->volumes as $volume) {
            $total += $volume->getPesoKg();
        }

        return $total;
    }

    /** @return Volume[] */
    public function getVolumes(): array {
        return $this->volumes;
    }

    /** @return EventoRastreamento[] */
    public function getHistorico(): array {
        return $this->historico;
    }

    // Total global de pedidos criados na sessão operacional.
    public static function getTotalCriados(): int {
        return self::$totalCriados;
    }
}