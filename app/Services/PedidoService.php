<?php

namespace App\Services;

use App\Models\Bairro;
use App\Models\Cliente;
use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\Produto;
use App\Models\ProntaEntrega;
use App\Models\Retirada;
use App\Models\Vendedor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class PedidoService
{
    public function __construct(
        private readonly ProntaEntregaService $prontaEntregaService
    ) {
    }
    /**
     * @return Collection<int, Pedido>
     */
    public function gerenciarDadosListagem(): Collection
    {
        $pedidos = Pedido::with([
            'cliente.vendedor',
            'entrega_retirada',
            'produtos',
        ])
            ->get();

        foreach ($pedidos as $pedido) {
            if ($pedido->ativo && !$pedido->produzido && $pedido->produtos->isNotEmpty()) {
                $todosProduzidos = $pedido->produtos->every(function ($produto) {
                    return (bool) ($produto->pivot->produzido ?? false);
                });

                if ($todosProduzidos) {
                    $pedido->produzido = true;
                    $pedido->save();
                }
            }
        }

        return $pedidos;
    }

    /**
     * Retorna os pedidos completos (produtos, cliente, vendedor, entrega/retirada com bairro e entregador)
     * aplicando os mesmos filtros ativos da tela de Pedidos para exportação em PDF.
     *
     * @param array<string, mixed> $filtros
     * @return \Illuminate\Support\Collection<int, Pedido>
     */
    public function gerenciarDadosExportacaoPdf(array $filtros = []): \Illuminate\Support\Collection
    {
        $status = (string) ($filtros['status'] ?? 'ativo');
        $vendedorId = $filtros['vendedor_id'] ?? null;
        $producao = (string) ($filtros['producao'] ?? '');
        $termo = trim((string) ($filtros['termo'] ?? ''));

        $query = Pedido::with([
            'cliente.vendedor',
            'entrega_retirada' => static function ($morphTo): void {
                $morphTo->morphWith([
                    Entrega::class => ['bairro', 'entregador'],
                ]);
            },
            'produtos.tipoProduto',
            'produtos.sabor',
            'produtos.tamanho',
        ])->orderBy('id');

        if ($status === 'ativo') {
            $query->where('ativo', true);
        } elseif ($status === 'inativo') {
            $query->where('ativo', false);
        }

        if ($vendedorId !== null && $vendedorId !== '') {
            $query->whereHas('cliente', static function ($q) use ($vendedorId): void {
                $q->where('vendedor_id', (int) $vendedorId);
            });
        }

        $pedidos = $query->get();

        $normalizar = static function (?string $texto): string {
            $base = mb_strtolower(trim((string) $texto));
            $transliterado = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base);

            return $transliterado !== false ? $transliterado : $base;
        };

        $termoNormalizado = $termo !== '' ? $normalizar($termo) : '';

        return $pedidos->filter(static function (Pedido $pedido) use ($termoNormalizado, $producao, $normalizar): bool {
            if ($termoNormalizado !== '') {
                $clienteRel = $pedido->getRelationValue('cliente');
                $nomeCliente = $normalizar($clienteRel instanceof Cliente ? $clienteRel->nome : '');
                if (!str_contains($nomeCliente, $termoNormalizado)) {
                    return false;
                }
            }

            if ($producao === 'feito' && !$pedido->produzido) {
                return false;
            }

            if ($producao === 'a_fazer' && $pedido->produzido) {
                return false;
            }

            if ($producao === 'pronta_entrega') {
                $temProntaEntrega = $pedido->produtos->contains(
                    static fn (Produto $produto): bool => (bool) ($produto->pivot->pronta_entrega ?? false)
                );
                if (!$temProntaEntrega) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    /**
     * @param Pedido $pedido
     * @return Pedido
     */
    public function gerenciarModalListagem(Pedido $pedido): Pedido
    {
        $pedido->load([
            'cliente',
            'entrega_retirada' => function ($morphTo) {
                $morphTo->morphWith([
                    Entrega::class => ['entregador', 'bairro'],
                ]);
            },
            'produtos.tipoProduto',
            'produtos.sabor',
            'produtos.tamanho',
        ]);

        if ($pedido->ativo && !$pedido->produzido && $pedido->produtos->isNotEmpty()) {
            $todosProduzidos = $pedido->produtos->every(function ($produto) {
                return (bool) ($produto->pivot->produzido ?? false);
            });

            if ($todosProduzidos) {
                $pedido->produzido = true;
                $pedido->save();
            }
        }

        return $pedido;
    }

    /**
     * @param int|string|null $idCliente
     * @return array<string, mixed>
     */
    public function gerenciarDependencias($idCliente = null): array
    {
        $produtosAtivos = Produto::with(['tipoProduto', 'sabor', 'tamanho'])
            ->where('ativo', true)
            ->whereHas('tipoProduto', static fn ($query) => $query->where('ativo', true))
            ->whereHas('sabor', static fn ($query) => $query->where('ativo', true))
            ->whereHas('tamanho', static fn ($query) => $query->where('ativo', true))
            ->get();

        $dependencias = [];
        $dependencias['cliente'] = !is_null($idCliente)
            ? Cliente::with('vendedor')->find($idCliente)
            : session('cliente_pendente_pedido');
        $dependencias['produtos'] = $produtosAtivos;
        $dependencias['tipoProdutos'] = $produtosAtivos
            ->pluck('tipoProduto')
            ->filter()
            ->unique('id')
            ->sortBy('id')
            ->values();
        $dependencias['sabores'] = $produtosAtivos
            ->pluck('sabor')
            ->filter()
            ->unique('id')
            ->sortBy('descricao', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
        $dependencias['tamanhos'] = $produtosAtivos
            ->pluck('tamanho')
            ->filter()
            ->unique('id')
            ->sortBy('id')
            ->values();
        $dependencias['vendedores'] = Vendedor::all();
        $dependencias['bairros'] = Bairro::orderBy('descricao')->get();
        $dependencias['prontaEntregaDisponivel'] = $this->prontaEntregaService->mapaDisponivelPorProduto();

        return $dependencias;
    }

    /**
     * @param array<string, mixed>|null $dados
     */
    public function gerenciarEntregaRetirada(?array $dados, ?string $tipo = null, bool $realizada = false): Entrega|Retirada|null
    {
        if (empty($dados)) {
            return null;
        }

        $modalidade = $this->resolverModalidadeEntregaRetirada($dados, $tipo);
        if ($modalidade === null) {
            return null;
        }

        $atributos = $this->montarAtributosEntregaRetirada($dados, $modalidade, $realizada);

        if ($modalidade === 'retirada') {
            return Retirada::create($atributos);
        }

        return Entrega::create($atributos);
    }

    /**
     * @param array<string, mixed>|null $dados
     * @param array<int, array{pivot_id: int|null, origem_pivot_id: int|null, produto_id: int, quantidade: int, valor_unitario: float, produzido: bool|null, pronta_entrega: bool}>|null $produtosPreparados
     * @return array<string, mixed>|null
     */
    public function prepararPedidoSalvar($dados, ?array $produtosPreparados = null): ?array
    {
        if (is_null($dados)) {
            return null;
        }

        $itens = $produtosPreparados ?? (is_array($dados['pedido'] ?? null) ? $dados['pedido'] : []);
        $dadosEntregaRetirada = is_array($dados['entrega_retirada'] ?? null) ? $dados['entrega_retirada'] : [];
        $tipoEntregaRetirada = is_string($dados['tipo_entrega_retirada'] ?? null) ? $dados['tipo_entrega_retirada'] : null;

        $modalidade = $this->resolverModalidadeEntregaRetirada($dadosEntregaRetirada, $tipoEntregaRetirada);
        $valorUber = $modalidade === 'uber'
            ? round($this->normalizarValorMonetario($dadosEntregaRetirada['valor_uber'] ?? 0), 2)
            : 0.0;

        $valorTotal = $this->calcularValorTotalPedido($itens, $dadosEntregaRetirada, $tipoEntregaRetirada);
        $valorProdutos = max(0.0, round($valorTotal - $valorUber, 2));

        $pedido = [];
        $pedido['cliente_id'] = $dados['cliente']['id'] ?? $dados['cliente_id'] ?? null;
        $pedido['quantidade_itens'] = array_sum(array_column($itens, 'quantidade'));
        $pedido['valor_produtos'] = $valorProdutos;
        $pedido['valor_total'] = $valorTotal;
        $pedido['valor_antecipado'] = round($this->normalizarValorMonetario($dados['valor_antecipado'] ?? 0), 2);
        $diferenca = round((float) $pedido['valor_total'] - (float) $pedido['valor_antecipado'], 2);

        if ($diferenca <= 0.00) {
            $pedido['pago'] = true;
            $pedido['valor_restante'] = 0.00;
            $pedido['troco'] = round(abs($diferenca), 2);
        } else {
            $pedido['pago'] = false;
            $pedido['valor_restante'] = $diferenca;
            $pedido['troco'] = 0.00;
        }

        return $pedido;
    }

    /**
     * Calcula o valor total do pedido no backend: soma dos produtos (valor_unitario * quantidade)
     * acrescida do valor do Uber apenas quando a modalidade for "uber".
     *
     * @param array<int, array<string, mixed>> $itens
     * @param array<string, mixed> $dadosEntregaRetirada
     */
    private function calcularValorTotalPedido(array $itens, array $dadosEntregaRetirada, ?string $tipoEntregaRetirada): float
    {
        $produtoIdsSemValor = array_values(array_unique(array_filter(
            array_map(
                static fn (array $item): int => array_key_exists('valor_unitario', $item) && $item['valor_unitario'] !== null
                    ? 0
                    : (int) ($item['produto_id'] ?? 0),
                $itens
            ),
            static fn (int $id): bool => $id > 0
        )));

        $valoresProdutos = empty($produtoIdsSemValor)
            ? collect()
            : Produto::whereIn('id', $produtoIdsSemValor)->pluck('valor_produto', 'id');

        $totalProdutos = 0.0;
        foreach ($itens as $item) {
            $produtoId = (int) ($item['produto_id'] ?? 0);
            $quantidade = (int) ($item['quantidade'] ?? 0);
            $valorUnitario = array_key_exists('valor_unitario', $item) && $item['valor_unitario'] !== null
                ? (float) $item['valor_unitario']
                : (float) ($valoresProdutos->get($produtoId) ?? 0.0);

            $totalProdutos += $valorUnitario * $quantidade;
        }

        $modalidade = $this->resolverModalidadeEntregaRetirada($dadosEntregaRetirada, $tipoEntregaRetirada);
        $valorUber = $modalidade === 'uber'
            ? $this->normalizarValorMonetario($dadosEntregaRetirada['valor_uber'] ?? 0)
            : 0.0;

        return round($totalProdutos + $valorUber, 2);
    }

    /**
     * @param array<string, mixed> $pedidoPreparado
     * @param array<string, mixed>|null $dadosEntregaRetirada
     * @param string|null $tipoEntregaRetirada
     * @param array<int, array{pivot_id: int|null, origem_pivot_id: int|null, produto_id: int, quantidade: int, valor_unitario: float, produzido: bool|null, pronta_entrega: bool}> $produtos
     * @param array<string, mixed>|null $dadosCliente
     * @return Pedido
     * @throws Throwable
     */
    public function salvarPedido(
        array $pedidoPreparado,
        ?array $dadosEntregaRetirada,
        ?string $tipoEntregaRetirada,
        array $produtos,
        ?array $dadosCliente = null
    ): Pedido {
        return DB::transaction(function () use ($pedidoPreparado, $dadosEntregaRetirada, $tipoEntregaRetirada, $produtos, $dadosCliente) {
            if (empty($pedidoPreparado['cliente_id']) && !empty($dadosCliente)) {
                $nome = trim((string) ($dadosCliente['nome'] ?? ''));
                $vendedorId = (int) ($dadosCliente['vendedor_id'] ?? 0);

                if ($nome === '' || $vendedorId <= 0) {
                    throw new InvalidArgumentException('É obrigatório informar um cliente válido para criar o pedido.');
                }

                $cliente = Cliente::create([
                    'nome' => $nome,
                    'vendedor_id' => $vendedorId,
                ]);
                $pedidoPreparado['cliente_id'] = $cliente->id;
            }

            if (empty($pedidoPreparado['cliente_id'])) {
                throw new InvalidArgumentException('É obrigatório informar um cliente válido para criar o pedido.');
            }

            $entregaRetirada = $this->gerenciarEntregaRetirada($dadosEntregaRetirada, $tipoEntregaRetirada, false);
            if (!$entregaRetirada) {
                throw new InvalidArgumentException('Informe os dados de entrega ou retirada.');
            }

            $pedido = new Pedido($pedidoPreparado);
            $pedido->entrega_retirada()->associate($entregaRetirada);
            $pedido->save();

            if (!empty($produtos)) {
                $consumoProntaEntrega = [];
                $itensPersistir = [];

                foreach ($produtos as $item) {
                    $ehProntaEntrega = $item['pronta_entrega'];
                    $produzido = $ehProntaEntrega;

                    if ($ehProntaEntrega) {
                        $pid = $item['produto_id'];
                        $consumoProntaEntrega[$pid] = ($consumoProntaEntrega[$pid] ?? 0) + $item['quantidade'];
                    }

                    $itensPersistir[] = [
                        'pedido_id' => $pedido->id,
                        'produto_id' => $item['produto_id'],
                        'quantidade' => $item['quantidade'],
                        'valor_unitario' => $item['valor_unitario'],
                        'produzido' => $produzido,
                        'pronta_entrega' => $ehProntaEntrega,
                    ];
                }

                foreach ($consumoProntaEntrega as $produtoId => $qtdConsumir) {
                    $this->prontaEntregaService->consumir($produtoId, $qtdConsumir);
                }

                foreach ($itensPersistir as $linha) {
                    PedidoProduto::create($linha);
                }

                $todosProduzidos = collect($itensPersistir)->every(static fn (array $p): bool => $p['produzido']);
                if ($todosProduzidos) {
                    $pedido->produzido = true;
                    $pedido->save();
                }
            }

            return $pedido;
        });
    }

    /**
     * Verifica se o produto e todas as suas dependências (tipo, sabor e tamanho) estão ativos.
     */
    private function produtoTotalmenteAtivo(?Produto $produto): bool
    {
        return $produto !== null
            && (bool) $produto->ativo
            && (bool) $produto->tipoProduto->ativo
            && (bool) $produto->sabor->ativo
            && (bool) $produto->tamanho->ativo;
    }

    /**
     * Prepara os itens do pedido resolvendo o valor_unitario autoritativo no backend:
     * - Na criação: sempre utiliza o valor vigente do catálogo e exige produto, tipo, sabor e tamanho ativos.
     * - Na edição: permite sobrescrever o valor_unitario (> 0) apenas para aquele item/pedido (incluindo divisão
     *   de unidades de um mesmo item via origem_pivot_id sem perder o status de produção nem exigir reativação do catálogo).
     *
     * @param array<int, array<string, mixed>>|null $dadosPedido
     * @param int|string|null $pedidoId
     * @return array<int, array{pivot_id: int|null, origem_pivot_id: int|null, produto_id: int, quantidade: int, valor_unitario: float, produzido: bool|null, pronta_entrega: bool}>
     */
    public function prepararProdutosSalvar($dadosPedido, $pedidoId = null): array
    {
        if (is_null($dadosPedido) || empty($dadosPedido)) {
            return [];
        }

        $emEdicao = !is_null($pedidoId);

        $produtoIds = array_values(array_unique(array_filter(
            array_map(static fn (array $item): int => (int) ($item['produto_id'] ?? 0), $dadosPedido),
            static fn (int $id): bool => $id > 0
        )));

        $produtosCatalogo = empty($produtoIds)
            ? collect()
            : Produto::with(['tipoProduto', 'sabor', 'tamanho'])
                ->whereIn('id', $produtoIds)
                ->get()
                ->keyBy('id');

        $pivotsExistentes = $emEdicao
            ? PedidoProduto::where('pedido_id', $pedidoId)->get()->keyBy('id')
            : collect();

        $pivotsUsados = [];
        $qtdAlocadaPorPivot = [];
        $itens = [];

        foreach ($dadosPedido as $produto) {
            $produtoId = (int) $produto['produto_id'];
            $quantidade = (int) $produto['quantidade'];
            $pivotId = !empty($produto['pivot_id']) ? (int) $produto['pivot_id'] : null;
            $origemPivotId = $emEdicao && !empty($produto['origem_pivot_id']) ? (int) $produto['origem_pivot_id'] : null;
            $ehProntaEntrega = !empty($produto['pronta_entrega']);
            /** @var Produto|null $produtoCatalogo */
            $produtoCatalogo = $produtosCatalogo->get($produtoId);
            $valorCatalogo = round((float) ($produtoCatalogo->valor_produto ?? 0.0), 2);

            $valorInformado = null;
            if ($emEdicao && array_key_exists('valor_unitario', $produto) && $produto['valor_unitario'] !== null && $produto['valor_unitario'] !== '') {
                $valorInformado = round((float) $produto['valor_unitario'], 2);
                if ($valorInformado <= 0.0) {
                    throw new InvalidArgumentException('O valor unitário do item deve ser maior que zero.');
                }
            }

            $produzidoInformado = ($emEdicao && array_key_exists('produzido', $produto) && $produto['produzido'] !== null)
                ? (bool) $produto['produzido']
                : null;

            $pivotExistente = ($pivotId !== null && !isset($pivotsUsados[$pivotId]))
                ? $pivotsExistentes->get($pivotId)
                : null;

            if ($pivotExistente instanceof PedidoProduto && (int) $pivotExistente->produto_id === $produtoId) {
                $pivotsUsados[$pivotId] = true;
                $qtdExistente = (int) $pivotExistente->quantidade;
                $valorHistorico = round((float) $pivotExistente->valor_unitario, 2);
                $valorUnitarioLinha = $valorInformado ?? $valorHistorico;

                if ($quantidade <= $qtdExistente) {
                    $qtdAlocadaPorPivot[$pivotId] = ($qtdAlocadaPorPivot[$pivotId] ?? 0) + $quantidade;
                    $itens[] = [
                        'pivot_id' => $pivotId,
                        'origem_pivot_id' => null,
                        'produto_id' => $produtoId,
                        'quantidade' => $quantidade,
                        'valor_unitario' => $valorUnitarioLinha,
                        'produzido' => $produzidoInformado,
                        'pronta_entrega' => $ehProntaEntrega,
                    ];
                } else {
                    if (!$this->produtoTotalmenteAtivo($produtoCatalogo)) {
                        throw new InvalidArgumentException(
                            'Não é possível adicionar novas unidades de um produto inativo (ou com tipo, sabor ou tamanho inativos).'
                        );
                    }

                    $qtdAlocadaPorPivot[$pivotId] = ($qtdAlocadaPorPivot[$pivotId] ?? 0) + $qtdExistente;
                    $qtdExtra = $quantidade - $qtdExistente;
                    $valorExtra = $valorInformado ?? $valorCatalogo;
                    $mesmoPreco = abs($valorExtra - $valorUnitarioLinha) < 0.001;
                    $mesmaModalidadePE = $ehProntaEntrega === (bool) $pivotExistente->pronta_entrega;
                    $podeUnificar = $mesmoPreco && $mesmaModalidadePE && ($ehProntaEntrega || !(bool) $pivotExistente->produzido || $produzidoInformado === false);

                    if ($podeUnificar) {
                        $itens[] = [
                            'pivot_id' => $pivotId,
                            'origem_pivot_id' => null,
                            'produto_id' => $produtoId,
                            'quantidade' => $quantidade,
                            'valor_unitario' => $valorUnitarioLinha,
                            'produzido' => $produzidoInformado,
                            'pronta_entrega' => $ehProntaEntrega,
                        ];
                    } else {
                        $itens[] = [
                            'pivot_id' => $pivotId,
                            'origem_pivot_id' => null,
                            'produto_id' => $produtoId,
                            'quantidade' => $qtdExistente,
                            'valor_unitario' => $valorUnitarioLinha,
                            'produzido' => $produzidoInformado,
                            'pronta_entrega' => $ehProntaEntrega,
                        ];
                        $itens[] = [
                            'pivot_id' => null,
                            'origem_pivot_id' => null,
                            'produto_id' => $produtoId,
                            'quantidade' => $qtdExtra,
                            'valor_unitario' => $valorExtra,
                            'produzido' => null,
                            'pronta_entrega' => $ehProntaEntrega,
                        ];
                    }
                }
            } else {
                /** @var PedidoProduto|null $origemPivot */
                $origemPivot = $origemPivotId !== null ? $pivotsExistentes->get($origemPivotId) : null;
                $origemValida = $origemPivot instanceof PedidoProduto
                    && (int) $origemPivot->produto_id === $produtoId;

                if ($origemValida) {
                    $jaAlocado = $qtdAlocadaPorPivot[$origemPivotId] ?? 0;
                    $restanteOrigem = max(0, (int) $origemPivot->quantidade - $jaAlocado);
                    $qtdDaOrigem = min($quantidade, $restanteOrigem);
                    $qtdExcedente = $quantidade - $qtdDaOrigem;

                    if ($qtdDaOrigem > 0) {
                        $qtdAlocadaPorPivot[$origemPivotId] = $jaAlocado + $qtdDaOrigem;
                        $itens[] = [
                            'pivot_id' => null,
                            'origem_pivot_id' => $origemPivotId,
                            'produto_id' => $produtoId,
                            'quantidade' => $qtdDaOrigem,
                            'valor_unitario' => $valorInformado ?? round((float) $origemPivot->valor_unitario, 2),
                            'produzido' => $produzidoInformado,
                            'pronta_entrega' => $ehProntaEntrega,
                        ];
                    }

                    if ($qtdExcedente > 0) {
                        if (!$this->produtoTotalmenteAtivo($produtoCatalogo)) {
                            throw new InvalidArgumentException(
                                'Não é possível adicionar novas unidades de um produto inativo (ou com tipo, sabor ou tamanho inativos).'
                            );
                        }

                        $itens[] = [
                            'pivot_id' => null,
                            'origem_pivot_id' => null,
                            'produto_id' => $produtoId,
                            'quantidade' => $qtdExcedente,
                            'valor_unitario' => $valorInformado ?? $valorCatalogo,
                            'produzido' => null,
                            'pronta_entrega' => $ehProntaEntrega,
                        ];
                    }
                } else {
                    if (!$this->produtoTotalmenteAtivo($produtoCatalogo)) {
                        throw new InvalidArgumentException(
                            'Não é possível adicionar um produto inativo (ou com tipo, sabor ou tamanho inativos) ao pedido.'
                        );
                    }

                    $itens[] = [
                        'pivot_id' => null,
                        'origem_pivot_id' => null,
                        'produto_id' => $produtoId,
                        'quantidade' => $quantidade,
                        'valor_unitario' => $emEdicao && $valorInformado !== null ? $valorInformado : $valorCatalogo,
                        'produzido' => null,
                        'pronta_entrega' => $ehProntaEntrega,
                    ];
                }
            }
        }

        return $itens;
    }

    /**
     * @param int|string $pedidoId
     * @param array<string, mixed> $pedidoPreparado
     * @param array<string, mixed>|null $dadosEntregaRetirada
     * @param string|null $tipoEntregaRetirada
     * @param array<int, array{pivot_id: int|null, origem_pivot_id: int|null, produto_id: int, quantidade: int, valor_unitario: float, produzido: bool|null, pronta_entrega: bool}> $produtos
     * @param array<string, mixed>|null $dadosCliente
     * @return Pedido
     * @throws Throwable
     */
    public function atualizarPedido(
        $pedidoId,
        array $pedidoPreparado,
        ?array $dadosEntregaRetirada,
        ?string $tipoEntregaRetirada,
        array $produtos,
        ?array $dadosCliente = null
    ): Pedido {
        return DB::transaction(function () use ($pedidoId, $pedidoPreparado, $dadosEntregaRetirada, $tipoEntregaRetirada, $produtos, $dadosCliente) {
            /** @var Pedido $pedido */
            $pedido = Pedido::with(['entrega_retirada', 'cliente'])
                ->whereKey($pedidoId)
                ->lockForUpdate()
                ->firstOrFail();

            if (empty($pedido->cliente_id)) {
                throw new InvalidArgumentException('Não é possível editar um pedido sem cliente vinculado.');
            }

            if (!$pedido->ativo) {
                throw new InvalidArgumentException('Não é possível editar um pedido inativo. Ative o pedido primeiro.');
            }

            if ($this->pedidoEntregaRetiradaRealizada($pedido)) {
                $acao = $pedido->entrega_retirada instanceof Retirada ? 'retirado' : 'entregue';
                throw new InvalidArgumentException("Não é possível editar um pedido que já foi {$acao}.");
            }

            // Não permite trocar o cliente vinculado do pedido na edição, apenas atualizar seu nome
            unset($pedidoPreparado['cliente_id']);

            if (is_array($dadosCliente) && array_key_exists('nome', $dadosCliente)) {
                $novoNomeCliente = trim((string) $dadosCliente['nome']);
                if ($novoNomeCliente === '') {
                    throw new InvalidArgumentException('O nome do cliente é obrigatório.');
                }

                $cliente = $pedido->getRelationValue('cliente');
                if ($cliente instanceof Cliente && $cliente->nome !== $novoNomeCliente) {
                    $cliente->nome = $novoNomeCliente;
                    $cliente->save();
                }
            }

            $itensAtuais = PedidoProduto::where('pedido_id', $pedido->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $oldProntaEntrega = [];
            $oldProduzidoNormal = [];

            foreach ($itensAtuais as $atual) {
                $pid = (int) $atual->produto_id;
                $qtd = (int) $atual->quantidade;

                if ($atual->pronta_entrega) {
                    $oldProntaEntrega[$pid] = ($oldProntaEntrega[$pid] ?? 0) + $qtd;
                } elseif ($atual->produzido) {
                    $oldProduzidoNormal[$pid] = ($oldProduzidoNormal[$pid] ?? 0) + $qtd;
                }
            }

            $atualizacoesExistentes = [];
            $novosItens = [];
            $pivotsMantidosIds = [];
            $newProntaEntrega = [];
            $newProduzidoNormal = [];
            $qtdDesmarcadaProduzido = [];
            $todosStatusProduzido = [];

            foreach ($produtos as $item) {
                $pid = $item['produto_id'];
                $qtd = $item['quantidade'];
                $ehProntaEntrega = $item['pronta_entrega'];
                $pivotId = $item['pivot_id'];
                /** @var PedidoProduto|null $atual */
                $atual = ($pivotId !== null && !in_array($pivotId, $pivotsMantidosIds, true))
                    ? $itensAtuais->get($pivotId)
                    : null;

                if ($atual instanceof PedidoProduto && (int) $atual->produto_id === $pid) {
                    $pivotsMantidosIds[] = $atual->id;

                    if ($ehProntaEntrega) {
                        $atualizacoesExistentes[] = [
                            'model' => $atual,
                            'quantidade' => $qtd,
                            'valor_unitario' => $item['valor_unitario'],
                            'produzido' => true,
                            'pronta_entrega' => true,
                        ];
                        $newProntaEntrega[$pid] = ($newProntaEntrega[$pid] ?? 0) + $qtd;
                        $todosStatusProduzido[] = true;
                    } else {
                        // Permite desmarcar produzido na edição sem enviar para pronta entrega; impede promover para produzido sem passar pela produção
                        $jaProduzidoNoBanco = (bool) $atual->produzido && !(bool) $atual->pronta_entrega;
                        $desmarcouProduzido = $jaProduzidoNoBanco && $item['produzido'] === false;
                        $produzidoFinal = $jaProduzidoNoBanco && !$desmarcouProduzido;
                        $qtdExistente = (int) $atual->quantidade;

                        if ($desmarcouProduzido) {
                            $qtdDesmarcadaProduzido[$pid] = ($qtdDesmarcadaProduzido[$pid] ?? 0) + min($qtd, $qtdExistente);
                        }

                        if ($produzidoFinal && $qtd > $qtdExistente) {
                            $atualizacoesExistentes[] = [
                                'model' => $atual,
                                'quantidade' => $qtdExistente,
                                'valor_unitario' => $item['valor_unitario'],
                                'produzido' => true,
                                'pronta_entrega' => false,
                            ];
                            $newProduzidoNormal[$pid] = ($newProduzidoNormal[$pid] ?? 0) + $qtdExistente;
                            $todosStatusProduzido[] = true;

                            $novosItens[] = [
                                'pedido_id' => $pedido->id,
                                'produto_id' => $pid,
                                'quantidade' => $qtd - $qtdExistente,
                                'valor_unitario' => $item['valor_unitario'],
                                'produzido' => false,
                                'pronta_entrega' => false,
                            ];
                            $todosStatusProduzido[] = false;
                        } else {
                            $atualizacoesExistentes[] = [
                                'model' => $atual,
                                'quantidade' => $qtd,
                                'valor_unitario' => $item['valor_unitario'],
                                'produzido' => $produzidoFinal,
                                'pronta_entrega' => false,
                            ];
                            if ($produzidoFinal) {
                                $newProduzidoNormal[$pid] = ($newProduzidoNormal[$pid] ?? 0) + $qtd;
                            }
                            $todosStatusProduzido[] = $produzidoFinal;
                        }
                    }
                } else {
                    $origemPivotId = $item['origem_pivot_id'] ?? null;
                    /** @var PedidoProduto|null $origemAtual */
                    $origemAtual = $origemPivotId !== null ? $itensAtuais->get($origemPivotId) : null;

                    if ($origemAtual instanceof PedidoProduto && (int) $origemAtual->produto_id === $pid) {
                        if ($ehProntaEntrega) {
                            $produzidoNovo = true;
                            $newProntaEntrega[$pid] = ($newProntaEntrega[$pid] ?? 0) + $qtd;
                        } else {
                            $jaProduzidoOrigem = (bool) $origemAtual->produzido && !(bool) $origemAtual->pronta_entrega;
                            $desmarcouOrigem = $jaProduzidoOrigem && $item['produzido'] === false;
                            $produzidoNovo = $jaProduzidoOrigem && !$desmarcouOrigem;
                            if ($desmarcouOrigem) {
                                $qtdDesmarcadaProduzido[$pid] = ($qtdDesmarcadaProduzido[$pid] ?? 0) + $qtd;
                            } elseif ($produzidoNovo) {
                                $newProduzidoNormal[$pid] = ($newProduzidoNormal[$pid] ?? 0) + $qtd;
                            }
                        }
                    } else {
                        $produzidoNovo = $ehProntaEntrega;
                        if ($ehProntaEntrega) {
                            $newProntaEntrega[$pid] = ($newProntaEntrega[$pid] ?? 0) + $qtd;
                        }
                    }

                    $novosItens[] = [
                        'pedido_id' => $pedido->id,
                        'produto_id' => $pid,
                        'quantidade' => $qtd,
                        'valor_unitario' => $item['valor_unitario'],
                        'produzido' => $produzidoNovo,
                        'pronta_entrega' => $ehProntaEntrega,
                    ];
                    $todosStatusProduzido[] = $produzidoNovo;
                }
            }

            $todosProdutoIds = array_unique(array_merge(
                array_keys($oldProntaEntrega),
                array_keys($newProntaEntrega),
                array_keys($oldProduzidoNormal),
                array_keys($newProduzidoNormal)
            ));

            foreach ($todosProdutoIds as $pid) {
                $qtdAntigaPE = $oldProntaEntrega[$pid] ?? 0;
                $qtdNovaPE = $newProntaEntrega[$pid] ?? 0;
                $qtdAntigaProd = $oldProduzidoNormal[$pid] ?? 0;
                $qtdNovaProd = $newProduzidoNormal[$pid] ?? 0;
                $qtdRemovidaProd = max(0, $qtdAntigaProd - $qtdNovaProd - ($qtdDesmarcadaProduzido[$pid] ?? 0));

                // Devolve primeiro ao estoque (PE reduzido + itens produzidos removidos) antes de consumir novas unidades
                if ($qtdAntigaPE > $qtdNovaPE) {
                    $this->prontaEntregaService->adicionar($pid, $qtdAntigaPE - $qtdNovaPE, $pedido->id);
                }

                if ($qtdRemovidaProd > 0) {
                    $this->prontaEntregaService->adicionar($pid, $qtdRemovidaProd, $pedido->id);
                }

                if ($qtdNovaPE > $qtdAntigaPE) {
                    $this->prontaEntregaService->consumir($pid, $qtdNovaPE - $qtdAntigaPE);
                }
            }

            $pedido->update($pedidoPreparado);

            // Remove apenas itens que saíram do pedido, preservando os IDs dos itens mantidos
            $idsParaRemover = $itensAtuais->keys()->diff($pivotsMantidosIds)->values()->all();
            if ($idsParaRemover !== []) {
                PedidoProduto::where('pedido_id', $pedido->id)
                    ->whereIn('id', $idsParaRemover)
                    ->delete();
            }

            foreach ($atualizacoesExistentes as $upd) {
                /** @var PedidoProduto $modelo */
                $modelo = $upd['model'];
                $modelo->quantidade = $upd['quantidade'];
                $modelo->valor_unitario = $upd['valor_unitario'];
                $modelo->produzido = $upd['produzido'];
                $modelo->pronta_entrega = $upd['pronta_entrega'];
                $modelo->save();
            }

            foreach ($novosItens as $linha) {
                PedidoProduto::create($linha);
            }

            if ($todosStatusProduzido !== []) {
                $pedido->produzido = !in_array(false, $todosStatusProduzido, true);
                $pedido->save();
            }

            if (!empty($dadosEntregaRetirada)) {
                $this->atualizarEntregaRetiradaExistente($pedido, $dadosEntregaRetirada, $tipoEntregaRetirada);
            }

            return $pedido;
        });
    }

    public function pedidoEntregaRetiradaRealizada(Pedido $pedido): bool
    {
        $pedido->loadMissing('entrega_retirada');
        $entregaRetirada = $pedido->entrega_retirada;

        return ($entregaRetirada instanceof Entrega || $entregaRetirada instanceof Retirada)
            && (bool) $entregaRetirada->realizada;
    }

    /**
     * Exclui o pedido ou o inativa caso esteja ativo e já possua itens produzidos
     * (preservando o pedido_origem_id dos itens enviados para Pronta Entrega).
     *
     * @return 'excluido'|'inativado'
     */
    public function excluirPedido(Pedido $pedido): string
    {
        return DB::transaction(function () use ($pedido): string {
            /** @var Pedido $pedidoTravado */
            $pedidoTravado = Pedido::with('entrega_retirada')
                ->whereKey($pedido->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->pedidoEntregaRetiradaRealizada($pedidoTravado)) {
                $acao = $pedidoTravado->entrega_retirada instanceof Retirada ? 'retirado' : 'entregue';
                throw new InvalidArgumentException("Não é possível excluir um pedido que já foi {$acao}.");
            }

            if ($pedidoTravado->ativo) {
                $possuiItensProduzidos = $pedidoTravado->produzido
                    || PedidoProduto::where('pedido_id', $pedidoTravado->id)
                        ->where('produzido', true)
                        ->lockForUpdate()
                        ->exists();

                if ($possuiItensProduzidos) {
                    $this->inativarPedido($pedidoTravado);

                    return 'inativado';
                }
            }

            ProntaEntrega::where('pedido_origem_id', $pedidoTravado->id)->update([
                'pedido_origem_id' => null,
            ]);

            $pedidoTravado->entrega_retirada?->delete();
            $pedidoTravado->produtos()->detach();
            $pedidoTravado->delete();

            return 'excluido';
        });
    }

    public function inativarPedido(Pedido $pedido): bool
    {
        return DB::transaction(function () use ($pedido) {
            /** @var Pedido $pedidoTravado */
            $pedidoTravado = Pedido::with('entrega_retirada')
                ->whereKey($pedido->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->pedidoEntregaRetiradaRealizada($pedidoTravado)) {
                $acao = $pedidoTravado->entrega_retirada instanceof Retirada ? 'retirado' : 'entregue';
                throw new InvalidArgumentException("Não é possível inativar um pedido que já foi {$acao}.");
            }

            if (!$pedidoTravado->ativo) {
                return false;
            }

            $this->prontaEntregaService->enviarItensProduzidosDoPedido($pedidoTravado);

            PedidoProduto::where('pedido_id', $pedidoTravado->id)->update([
                'produzido' => false,
                'pronta_entrega' => false,
            ]);

            $pedidoTravado->produzido = false;
            $pedidoTravado->ativo = false;

            return $pedidoTravado->save();
        });
    }

    public function ativarPedido(Pedido $pedido): bool
    {
        return DB::transaction(function () use ($pedido) {
            /** @var Pedido $pedidoTravado */
            $pedidoTravado = Pedido::with('entrega_retirada')
                ->whereKey($pedido->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($pedidoTravado->ativo) {
                return false;
            }

            if ($this->pedidoEntregaRetiradaRealizada($pedidoTravado)) {
                $pedidoTravado->ativo = true;

                return $pedidoTravado->save();
            }

            PedidoProduto::where('pedido_id', $pedidoTravado->id)->update([
                'produzido' => false,
                'pronta_entrega' => false,
            ]);

            $pedidoTravado->produzido = false;
            $pedidoTravado->ativo = true;

            return $pedidoTravado->save();
        });
    }

    public function marcarPedidoComoPago(Pedido $pedidoAtualizar): bool
    {
        return DB::transaction(function () use ($pedidoAtualizar): bool {
            /** @var Pedido $pedido */
            $pedido = Pedido::query()
                ->whereKey($pedidoAtualizar->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$pedido->ativo) {
                throw new InvalidArgumentException('Não é possível marcar como pago um pedido inativo. Ative o pedido primeiro.');
            }

            if ($pedido->pago) {
                return false;
            }

            $pedido->valor_antecipado = round(
                (float) ($pedido->valor_antecipado ?? 0) + (float) ($pedido->valor_restante ?? 0),
                2
            );
            $pedido->valor_restante = 0.0;
            $pedido->troco = max(
                0.0,
                round((float) $pedido->valor_antecipado - (float) $pedido->valor_total, 2)
            );
            $pedido->pago = true;

            return $pedido->save();
        });
    }

    public function marcarPedidoComoProduzido(Pedido $pedido): bool
    {
        return DB::transaction(function () use ($pedido): bool {
            /** @var Pedido $pedidoTravado */
            $pedidoTravado = Pedido::query()
                ->whereKey($pedido->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$pedidoTravado->ativo) {
                throw new InvalidArgumentException('Não é possível marcar como feito um pedido inativo. Ative o pedido primeiro.');
            }

            if ($pedidoTravado->produzido) {
                return false;
            }

            PedidoProduto::where('pedido_id', $pedidoTravado->id)
                ->lockForUpdate()
                ->update(['produzido' => true]);

            $pedidoTravado->produzido = true;

            return $pedidoTravado->save();
        });
    }

    public function marcarEntregaRetiradaComoRealizada(Pedido $pedido): bool
    {
        return DB::transaction(function () use ($pedido): bool {
            /** @var Pedido $pedidoTravado */
            $pedidoTravado = Pedido::with(['entrega_retirada', 'produtos'])
                ->whereKey($pedido->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$pedidoTravado->ativo) {
                throw new InvalidArgumentException('Não é possível concluir entrega ou retirada de um pedido inativo. Ative o pedido primeiro.');
            }

            $entregaRetirada = $pedidoTravado->entrega_retirada;

            if (!($entregaRetirada instanceof Entrega || $entregaRetirada instanceof Retirada)) {
                throw new InvalidArgumentException('Este pedido não possui entrega ou retirada vinculada.');
            }

            if ($entregaRetirada->realizada) {
                return false;
            }

            $todosItensProduzidos = $pedidoTravado->produtos->isNotEmpty()
                ? $pedidoTravado->produtos->every(fn ($produto): bool => (bool) ($produto->pivot->produzido ?? false))
                : (bool) $pedidoTravado->produzido;

            if (!$pedidoTravado->produzido || !$todosItensProduzidos) {
                $acao = $entregaRetirada instanceof Retirada ? 'marcar como retirado' : 'marcar como entregue';
                throw new InvalidArgumentException("Não é possível {$acao}: todos os itens do pedido precisam estar produzidos primeiro.");
            }

            $entregaRetirada->realizada = true;

            return $entregaRetirada->save();
        });
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function atualizarEntregaRetiradaExistente(Pedido $pedido, array $dados, ?string $tipo = null): void
    {
        $modalidade = $this->resolverModalidadeEntregaRetirada($dados, $tipo);
        if ($modalidade === null) {
            return;
        }

        $atual = $pedido->entrega_retirada;
        $realizadaAtual = ($atual instanceof Entrega || $atual instanceof Retirada)
            ? (bool) $atual->realizada
            : false;

        $atributos = $this->montarAtributosEntregaRetirada($dados, $modalidade, $realizadaAtual);

        if ($modalidade === 'retirada' && $atual instanceof Retirada) {
            $atual->update($atributos);

            return;
        }

        if (($modalidade === 'uber' || $modalidade === 'entrega') && $atual instanceof Entrega) {
            $atual->update($atributos);

            return;
        }

        $novoRegistro = $modalidade === 'retirada'
            ? Retirada::create($atributos)
            : Entrega::create($atributos);

        $pedido->entrega_retirada()->associate($novoRegistro);
        $pedido->save();

        $atual?->delete();
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function resolverModalidadeEntregaRetirada(array $dados, ?string $tipo = null): ?string
    {
        if (in_array($tipo, ['uber', 'entrega', 'retirada'], true)) {
            return $tipo;
        }

        if (!empty($dados['entregador_id'])) {
            return 'entrega';
        }

        if (!empty($dados['bairro_id']) || !empty($dados['rua']) || (isset($dados['valor_uber']) && $dados['valor_uber'] !== '')) {
            return 'uber';
        }

        if (!empty($dados['bairro'])) {
            return 'retirada';
        }

        return null;
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function montarAtributosEntregaRetirada(array $dados, string $modalidade, bool $realizada): array
    {
        $data = !empty($dados['data']) ? $dados['data'] : null;
        $periodo = !empty($dados['periodo']) ? $dados['periodo'] : null;
        $horas = !empty($dados['horas']) ? $dados['horas'] : null;

        if ($modalidade === 'retirada') {
            return [
                'bairro' => trim((string) ($dados['bairro'] ?? '')),
                'data' => $data,
                'periodo' => $periodo,
                'horas' => $horas,
                'realizada' => $realizada,
            ];
        }

        if ($modalidade === 'uber') {
            $valorUber = isset($dados['valor_uber']) && $dados['valor_uber'] !== ''
                ? round($this->normalizarValorMonetario($dados['valor_uber']), 2)
                : null;
            if ($valorUber !== null && $valorUber <= 0.0) {
                $valorUber = null;
            }

            return [
                'bairro_id' => !empty($dados['bairro_id']) ? (int) $dados['bairro_id'] : null,
                'rua' => !empty($dados['rua']) ? trim((string) $dados['rua']) : null,
                'numero' => !empty($dados['numero']) ? trim((string) $dados['numero']) : null,
                'valor_uber' => $valorUber,
                'entregador_id' => null,
                'origem' => !empty($dados['origem']) ? trim((string) $dados['origem']) : null,
                'data' => $data,
                'periodo' => $periodo,
                'horas' => $horas,
                'realizada' => $realizada,
            ];
        }

        return [
            'entregador_id' => !empty($dados['entregador_id']) ? (int) $dados['entregador_id'] : null,
            'origem' => !empty($dados['origem']) ? trim((string) $dados['origem']) : null,
            'bairro_id' => !empty($dados['bairro_id']) ? (int) $dados['bairro_id'] : null,
            'rua' => !empty($dados['rua']) ? trim((string) $dados['rua']) : null,
            'numero' => !empty($dados['numero']) ? trim((string) $dados['numero']) : null,
            'valor_uber' => null,
            'data' => $data,
            'periodo' => $periodo,
            'horas' => $horas,
            'realizada' => $realizada,
        ];
    }

    private function normalizarValorMonetario(mixed $valor): float
    {
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }

        if (!is_string($valor)) {
            return 0.0;
        }

        $limpo = trim(str_replace(['R$', ' '], '', $valor));
        if ($limpo === '') {
            return 0.0;
        }

        if (str_contains($limpo, ',')) {
            $limpo = str_replace('.', '', $limpo);
            $limpo = str_replace(',', '.', $limpo);
        }

        return is_numeric($limpo) ? (float) $limpo : 0.0;
    }
}
