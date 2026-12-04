# VeloCargo - Sistema de Despacho e Faturamento de Fretes

Sistema em **PHP orientado a objetos**, executado **no terminal (console)**, para a VeloCargo Logística & Distribuição. Ele cobre a gestão da frota, os pedidos de frete com rastreabilidade, o motor de precificação com seguros e os relatórios gerenciais.

- **Autor:** Arthur Soares Cordeiro
- **Disciplina / turma:** ANALISE E PROJETO DE SISTEMAS ORIENTADOS A OBJETOS

---

## Requisitos

- **PHP 8.1 ou superior** (desenvolvido com o PHP 8.6 CLI no Windows). O projeto usa enums, propriedades `readonly` e tipos união, recursos do PHP 8.1.
- Nenhuma biblioteca externa e **nenhum Composer**: as classes são carregadas por um autoload PSR-4 próprio, escrito no `index.php`.

Para conferir a versão instalada:

```
php -v
```

## Como executar

Descompacte o projeto (ou clone o repositório) e escolha uma das formas abaixo.

**Opção 1 - Windows, pelo atalho `console.bat`**

Dê um duplo clique no arquivo `console.bat`, que fica na raiz do projeto, ao lado do `index.php`. Ele apenas executa o comando da opção 2:

```
@echo off
php index.php
```

**Opção 2 - Terminal (Windows, macOS ou Linux)**

1. Abra o terminal **dentro da pasta do projeto** (a que contém o `index.php`).
2. Execute:

```
php index.php
```

Em qualquer uma das formas, o menu principal aparece e fica ativo até o operador escolher **0) Encerrar expediente** e confirmar.

Se alguma mensagem de erro aparecer e a janela do `console.bat` fechar rápido demais para ler, execute pela opção 2.

**Observações**

- No Windows, o sistema configura sozinho o terminal para UTF-8 e ativa a limpeza de tela. Se os acentos aparecerem trocados, use o Windows Terminal ou rode `chcp 65001` antes de iniciar.
- Os dados ficam **somente em memória**, conforme o enunciado. Ao encerrar, tudo é perdido, e a carga inicial (seed) recria os dados na próxima execução.
- Para manter o histórico de rolagem do terminal, altere a constante `LIMPAR_TELA` para `false` em `src/Console/Tela.php`.

---

## Carga inicial (seed)

Ao iniciar, o sistema cadastra automaticamente:

| Tipo | Dados |
|---|---|
| Veículos (3) | Motocicleta `MTO4F21` (30 kg) · VUC `VUC2B34` (1.500 kg) · Caminhão Refrigerado `FRI5C67` (5.000 kg, certificado vigente) |
| Clientes (2) | Marina Souza Alves (CPF, Padrão) · Distribuidora Alfa Alimentos S.A. (CNPJ, Corporativo) |
| Pedidos (2) | **VC-1001**: Alfa, 80 km intermunicipal, 100 kg com carga frágil, já alocado ao VUC (que aparece "em rota") · **VC-1002**: Marina, 12 km urbano, carga refrigerada, ainda **registrado**, para testar a alocação |

O pedido VC-1001 serve de exemplo de cálculo: custo base R$ 274,00, manuseio especial R$ 32,88, desconto corporativo de R$ 24,55, frete final R$ 282,33, seguro R$ 8,47 e total cobrado R$ 290,80.

---

## Como usar o sistema

O menu é organizado **por objeto** e tem um painel de resumo sempre no topo (frota, clientes e pedidos por status).

```
1) Pedidos
     1. Novo pedido
     2. Abrir pedido       -> ficha do pedido + ações válidas para o status
2) Cadastros
     1. Novo cliente
     2. Novo veículo
3) Consultas e relatórios
     1. Frota (disponíveis x em rota)
     2. Clientes
     3. Pedidos (listagem geral)
     4. Consulta de pedido por código
     5. Consolidação financeira
0) Encerrar expediente
```

### Ficha do pedido

Ao abrir um pedido, o sistema mostra cliente, destinatário, veículo, volumes, financeiro e histórico completo, e oferece **somente as ações válidas** para o momento:

| Status | Ações oferecidas |
|---|---|
| Registrado, sem volumes | Adicionar volume · Registrar ocorrência |
| Registrado, com volumes | Adicionar volume · Remover volume · **Alocar veículo** · Registrar ocorrência |
| Alocado | Iniciar trânsito · Registrar ocorrência |
| Em trânsito | Registrar entrega · Registrar ocorrência |
| Entregue | nenhuma (somente leitura) |

Na **alocação**, o sistema lista a frota indicando quais veículos estão aptos (e o motivo da recusa dos demais), mostra a **prévia do frete** com o veículo escolhido e só despacha após a confirmação do operador.

### Ciclo de vida do pedido

`Registrado -> Alocado -> Em trânsito -> Entregue`

Cada mudança de status adiciona um evento ao histórico do pedido. Ocorrências (ex.: "Chuva Intensa") são eventos livres que não alteram o status e só podem ser registradas antes da entrega.

---

## Regras de negócio implementadas

### Frota

| Categoria | Custo/km | Taxa/kg | Regras próprias |
|---|---|---|---|
| Motocicleta de Entrega Rápida | R$ 1,20 | R$ 0,80 | capacidade máxima de 30 kg; só percurso urbano; nunca carga refrigerada |
| Utilitário Urbano (VUC) | R$ 2,80 | R$ 0,50 | nunca carga refrigerada |
| Caminhão Refrigerado | R$ 4,50 | R$ 0,70 | único autorizado a carga refrigerada, e só com certificado sanitário vigente |

Todo veículo valida se está apto (`podeTransportar`) antes do despacho: precisa estar disponível, comportar o peso total do pedido e atender às regras da sua categoria.

### Cálculo do frete

1. **Custo base** = distância × custo/km do veículo + peso total × taxa/kg da categoria.
2. **Adicionais** sobre o custo base: +12% se houver volume frágil e +18% se houver volume refrigerado (somam-se quando há os dois).
3. **Desconto corporativo**: 8% sobre o frete (custo base + adicionais) para cliente Corporativo com distância **superior a 50 km**.
4. **Frete final** = custo base + adicionais - desconto.
5. **Seguro obrigatório** quando há carga frágil, refrigerada ou frete final acima de R$ 2.000,00. O prêmio é de 3% do frete final, e a apólice tem o número `AP-` + código do pedido (ex.: `AP-VC-1001`).
6. **Total cobrado** = frete final + prêmio do seguro.

Cada componente é arredondado a duas casas, e o frete é calculado **uma única vez, na alocação**, e a partir daí fica imutável.

### Pedidos

- Código de rastreamento sequencial e único gerado pelo sistema (`VC-1001`, `VC-1002`...), com contador global de pedidos criados na sessão.
- Peso total calculado pela soma dos volumes; não existe forma de alterá-lo diretamente.
- Volumes só podem ser adicionados ou removidos enquanto o pedido está **Registrado**.
- Validações: peso e distância maiores que zero, pedido sem volumes não pode ser alocado, veículo em rota não pode ser reutilizado, placa e documento não podem se repetir.

### Relatórios do enunciado

| Relatório | Onde está |
|---|---|
| Listagem da frota (disponíveis x em rota, com especificações técnicas) | Consultas e relatórios > Frota |
| Consulta detalhada por código de rastreamento | Consultas e relatórios > Consulta de pedido por código |
| Consolidação financeira (faturamento bruto, seguros, peso movimentado, pedido de maior valor) | Consultas e relatórios > Consolidação financeira |

A consolidação considera apenas os pedidos **já alocados**, pois são os únicos com frete, seguro e veículo definidos. O faturamento bruto soma os fretes; os seguros aparecem em linha separada, junto do total geral cobrado.

---

## Arquitetura

```
console.bat                    atalho para executar no Windows (chama php index.php)
index.php                      ponto de entrada: autoload, montagem das peças e início do menu
src/
  Enums/                       NaturezaCarga, StatusVeiculo, StatusPedido, TipoCliente, TipoPercurso
  Contratos/                   Seguravel
  Dominio/                     Veiculo (abstrata), Motocicleta, UtilitarioUrbano, CaminhaoRefrigerado,
                               Cliente, Volume, EventoRastreamento, Apolice,
                               DetalhamentoFinanceiro, PedidoFrete
  Servicos/                    CalculadoraFrete, ServicoDespacho, RelatorioService
  Repositorios/                FrotaRepositorio, ClienteRepositorio, PedidoRepositorio (arrays em memória)
  Console/                     Menu, Formularios, FichaPedido, Entrada, Tela, Seed
docs/                          diagrama de classes UML
```

| Camada | Responsabilidade |
|---|---|
| **Dominio** | Entidades e suas regras de negócio e invariantes |
| **Contratos** | Interface `Seguravel` (prêmio e emissão de apólice) |
| **Servicos** | Cálculo do frete, despacho (alocar, transitar, entregar) e geração dos textos dos relatórios |
| **Repositorios** | Armazenamento em memória, com busca por placa, documento e código |
| **Console** | Interface textual: navegação, formulários, leitura e validação de entradas, limpeza de tela |

### Princípios de POO aplicados

- **Encapsulamento e proteção de estado:** atributos privados e `readonly`; `Volume`, `EventoRastreamento`, `Apolice` e `DetalhamentoFinanceiro` são imutáveis; o peso total do pedido não tem setter; o status do veículo só muda por `reservar()` e `liberar()`, que recusam chamadas que não venham de um pedido em situação coerente.
- **Herança e abstração:** `Veiculo` é abstrata e concentra os dados e regras comuns; as três categorias a especializam.
- **Polimorfismo:** `custoPorKm()`, `taxaPorKg()`, `especificacoes()` e `validarRegrasEspecificas()` variam por categoria, e o resto do sistema trata qualquer veículo pelo tipo base.
- **Interface (contrato):** `Seguravel` define `exigeSeguro()`, `calcularPremio()` e `emitirApolice()`, e é implementada por `DetalhamentoFinanceiro`.
- **Composição:** `PedidoFrete` é composto por `Cliente`, lista de `Volume`, lista de `EventoRastreamento`, `Veiculo` e `DetalhamentoFinanceiro` (que por sua vez contém a `Apolice`).
- **Membros estáticos:** o contador global de pedidos e o gerador do código sequencial ficam em `PedidoFrete`.
- **Enums:** natureza da carga, status, tipo de cliente e tipo de percurso.

---

## Decisões de projeto (pontos não definidos no enunciado)

| Decisão | Motivo |
|---|---|
| Valores de custo/km, taxa/kg, limite da moto (30 kg), limite de alto valor (R$ 2.000) e prêmio (3%) são **estimados** | O enunciado não os define; ficam como constantes nas classes e são fáceis de ajustar. A relação entre as categorias é que importa (taxa por kg: VUC < Caminhão < Moto) |
| **Tipo de percurso** (urbano ou intermunicipal) no pedido, com limite de 40 km para urbano | Permite aplicar a regra "moto opera exclusivamente em perímetro urbano" de forma explícita, e não por aproximação de distância |
| Frete calculado e congelado na **alocação** | O valor depende do veículo, que só é escolhido após o peso do pedido estar definido; congelar impede alterações posteriores |
| Confirmação do operador antes do despacho | Mostra o valor antes de autorizar a saída do veículo |
| Moto nunca leva carga refrigerada, mesmo com baú térmico | O enunciado diz que o caminhão é o único autorizado a perecíveis e farmacêuticos |
| Carga farmacêutica tratada como carga refrigerada | Os volumes só têm as classificações Geral, Frágil e Refrigerada |
| Seguro fora do desconto e do faturamento bruto | O desconto incide sobre o frete; o seguro é totalizado em separado, como pede o relatório |
| CPF/CNPJ validados só por formato (11 ou 14 dígitos) | Fora do escopo do enunciado; o cálculo de dígito verificador pode ser acrescentado depois |

## Limitações conhecidas

- Sem persistência: os dados existem apenas durante a execução.
- Não há cancelamento nem edição de pedidos já alocados.
- A "consolidação do dia" considera todos os pedidos da sessão em memória, sem filtro por data.

---

## Diagrama de classes (UML)

O diagrama de classes está em `docs/` (arquivo `diagrama-classes.drawio`).
