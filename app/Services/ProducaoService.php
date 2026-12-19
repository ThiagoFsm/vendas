<?php

namespace App\Services;

use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\Produto;
use App\Models\Retirada;
use App\Models\Sabor;
use App\Models\TipoProduto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProducaoService
{
    /**
     * Lista os tipos de produtos elegíveis para a tela de produção, com seus respectivos
     * sabores e tamanhos:
     * - combinações com produto ativo no catálogo (`produtos.ativo = true`); OU
     * - combinações que possuam ao menos um item pendente de produção (produzido = false)
     *   em um pedido ativo, mesmo que o produto/tipo tenha sido inativado posteriormente.
     *
     * @return Collection<int, array{
     *     id: int,
     *     descricao: string,
     *     ativo: bool,
     *     sabores: Collection<int, array{
     *         id: int,
     *         descricao: string,
     *         ativo: bool,
     *         tamanhos: Collection<int, array{id: int, descricao: string, ativo: bool}>
     *     }>
     * }>
     */
    public function listarTiposProdutosComSaboresETamanhos(): Collection
    {
        $filtroProdutoElegivel = function (Builder $query): void {
            $query->where('produtos.ativo', true)
                ->orWhereHas('pedidos', function (Builder $q): void {
                    $q->where('pedidos.ativo', true)
                        ->where('pedido_produto.produzido', false);
                });
        };

        return TipoProduto::query()
            ->whereHas('produtos', $filtroProdutoElegivel)
            ->with([
                'produtos' => function ($query) use ($filtroProdutoElegivel): void {
                    $query->where($filtroProdutoElegivel)
                        ->with(['sabor', 'tamanho']);
                },
            ])
            ->orderByDesc('ativo')
            ->orderBy('id')
            ->get()
            ->map(function (TipoProduto $tipoProduto): array {
                /** @var Collection<int, array{id: int, descricao: string, ativo: bool, tamanhos: Collection<int, array{id: int, descricao: string, ativo: bool}>}> $sabores */
                $sabores = $tipoProduto->produtos
                    ->groupBy('sabor_id')
                    ->map(function (Collection $produtosDoSabor): array {
                        /** @var Produto $primeiroProduto */
                        $primeiroProduto = $produtosDoSabor->first();
                        $sabor = $primeiroProduto->sabor;

                        /** @var Collection<int, array{id: int, descricao: string, ativo: bool}> $tamanhos */
                        $tamanhos = $produtosDoSabor
                            ->groupBy('tamanho_id')
                            ->map(function (Collection $produtosDoTamanho): array {
                                /** @var Produto $primeiroDoTamanho */
                                $primeiroDoTamanho = $produtosDoTamanho->first();
                                $tamanho = $primeiroDoTamanho->tamanho;

                                $catalogoAtivo = $produtosDoTamanho->contains(
                                    fn (Produto $produto): bool => (bool) $produto->ativo
                                );

                                return [
                                    'id' => $tamanho->id,
                                    'descricao' => $tamanho->descricao,
                                    'ativo' => $catalogoAtivo,
                                ];
                            })
                            ->sortBy('id')
                            ->values();

                        $saborComProdutoAtivo = $produtosDoSabor->contains(
                            fn (Produto $produto): bool => (bool) $produto->ativo
                        );

                        return [
                            'id' => $sabor->id,
                            'descricao' => $sabor->descricao,
                            'ativo' => $saborComProdutoAtivo,
                            'tamanhos' => $tamanhos,
                        ];
                    })
                    ->filter(fn (array $sabor): bool => $sabor['tamanhos']->isNotEmpty())
                    ->sortBy('descricao', SORT_NATURAL | SORT_FLAG_CASE)
                    ->values();

                $tipoComProdutoAtivo = (bool) $tipoProduto->ativo
                    && $tipoProduto->produtos->contains(
                        fn (Produto $produto): bool => (bool) $produto->ativo
                    );

                return [
                    'id' => $tipoProduto->id,
                    'descricao' => $tipoProduto->descricao,
                    'ativo' => $tipoComProdutoAtivo,
                    'sabores' => $sabores,
                ];
            })
            ->filter(fn (array $tipo): bool => $tipo['sabores']->isNotEmpty())
            ->values();
    }

    /**
     * Lista os sabores e tamanhos elegíveis para a tela de produção:
     * - combinações com produto ativo no catálogo (`produtos.ativo = true`); OU
     * - combinações que possuam ao menos um item pendente de produção (produzido = false)
     *   em um pedido ativo, mesmo que o produto tenha sido inativado posteriormente.
     *
     * Sabores sem nenhum tamanho elegível são descartados.
     *
     * @return Collection<int, array{id: int, descricao: string, ativo: bool, tamanhos: Collection<int, array{id: int, descricao: string, ativo: bool}>}>
     */
    public function listarSaboresComTamanhosAtivos(): Collection
    {
        $filtroProdutoElegivel = function (Builder $query): void {
            $query->where('produtos.ativo', true)
                ->orWhereHas('pedidos', function (Builder $q): void {
                    $q->where('pedidos.ativo', true)
                        ->where('pedido_produto.produzido', false);
                });
        };

        return Sabor::query()
            ->whereHas('produtos', $filtroProdutoElegivel)
            ->with([
                'produtos' => function ($query) use ($filtroProdutoElegivel): void {
                    $query->where($filtroProdutoElegivel)
                        ->with(['tamanho', 'tipoProduto']);
                },
            ])
            ->orderBy('descricao')
            ->get()
            ->map(function (Sabor $sabor): array {
                /** @var Collection<int, array{id: int, descricao: string, ativo: bool}> $tamanhos */
                $tamanhos = $sabor->produtos
                    ->groupBy('tamanho_id')
                    ->map(function (Collection $produtosDoTamanho): array {
                        /** @var Produto $primeiroProduto */
                        $primeiroProduto = $produtosDoTamanho->first();
                        $tamanho = $primeiroProduto->tamanho;

                        $catalogoAtivo = $produtosDoTamanho->contains(
                            fn (Produto $produto): bool => (bool) $produto->ativo
                        );

                        return [
                            'id' => $tamanho->id,
                            'descricao' => $tamanho->descricao,
                            'ativo' => $catalogoAtivo,
                        ];
                    })
                    ->sortBy('id')
                    ->values();

                $saborComProdutoAtivo = $sabor->produtos->contains(
                    fn (Produto $produto): bool => (bool) $produto->ativo
                );

                return [
                    'id' => $sabor->id,
                    'descricao' => $sabor->descricao,
                    'ativo' => $saborComProdutoAtivo,
                    'tamanhos' => $tamanhos,
                ];
            })
            ->filter(fn (array $sabor): bool => $sabor['tamanhos']->isNotEmpty())
            ->values();
    }

    /**
     * Lista todos os itens (produtos) de pedidos ativos para a tela de produção,
     * enriquecidos com informações de cliente, produto, data e período de entrega/retirada.
     *
     * @return Collection<int, array{
     *     chave: string,
     *     pedido_id: int,
     *     pivot_id: int|null,
     *     produto_id: int,
     *     tipo_produto_id: int|null,
     *     tipo_produto_descricao: string,
     *     sabor_id: int|null,
     *     sabor_descricao: string,
     *     tamanho_id: int|null,
     *     tamanho_descricao: string,
     *     quantidade: int,
     *     cliente_nome: string,
     *     produzido: bool,
     *     pronta_entrega: bool,
     *     data: string|null,
     *     periodo: string|null,
     *     horas: string|null,
     *     modalidade: string|null
     * }>
     */
    public function listarItensProducao(): Collection
    {
        $pedidos = Pedido::query()
            ->where('ativo', true)
            ->whereHas('produtos')
            ->with([
                'cliente',
                'entrega_retirada',
                'produtos.tipoProduto',
                'produtos.sabor',
                'produtos.tamanho',
            ])
            ->orderByDesc('id')
            ->get();

        $ordemPeriodo = [
            'Manhã' => 1,
            'Tarde' => 2,
            'Noite' => 3,
        ];

        $itens = collect();

        foreach ($pedidos as $pedido) {
            $entregaRetirada = $pedido->entrega_retirada;
            $data = null;
            $periodo = null;
            $horas = null;
            $modalidade = null;

            if ($entregaRetirada instanceof Entrega) {
                $data = $entregaRetirada->data;
                $periodo = $entregaRetirada->periodo;
                $horas = $entregaRetirada->horas;
                $modalidade = 'Entrega';
            } elseif ($entregaRetirada instanceof Retirada) {
                $data = $entregaRetirada->data;
                $periodo = $entregaRetirada->periodo;
                $horas = $entregaRetirada->horas;
                $modalidade = 'Retirada';
            }

            foreach ($pedido->produtos as $idx => $produto) {
                $pivot = $produto->getAttribute('pivot');
                $pivotId = isset($pivot->id) ? (int) $pivot->id : null;

                $itens->push([
                    'chave' => $pivotId !== null ? "pivot-{$pivotId}" : "{$pedido->id}-{$produto->id}-{$idx}",
                    'pedido_id' => $pedido->id,
                    'pivot_id' => $pivotId,
                    'produto_id' => $produto->id,
                    'tipo_produto_id' => $produto->tipo_produto_id,
                    'tipo_produto_descricao' => $produto->tipoProduto->descricao ?? '-',
                    'sabor_id' => $produto->sabor_id,
                    'sabor_descricao' => $produto->sabor->descricao ?? '-',
                    'tamanho_id' => $produto->tamanho_id,
                    'tamanho_descricao' => $produto->tamanho->descricao ?? '-',
                    'quantidade' => (int) ($pivot->quantidade ?? 0),
                    'cliente_nome' => $pedido->cliente->nome ?? '-',
                    'produzido' => (bool) ($pivot->produzido ?? false),
                    'pronta_entrega' => (bool) ($pivot->pronta_entrega ?? false),
                    'data' => $data,
                    'periodo' => $periodo,
                    'horas' => $horas,
                    'modalidade' => $modalidade,
                ]);
            }
        }

        return $itens
            ->sortBy(function (array $item) use ($ordemPeriodo): array {
                return [
                    $item['produzido'] ? 1 : 0,
                    $item['data'] ?? '9999-12-31',
                    $ordemPeriodo[$item['periodo'] ?? ''] ?? 9,
                    $item['horas'] ?? '99:99:99',
                    -$item['pedido_id'],
                ];
            })
            ->values();
    }

    /**
     * @param int|string|null $sabor_id
     * @param int|string|null $tamanho_id
     * @param int|string|null $tipo_produto_id
     * @return Collection<int, Pedido>
     */
    public function filtarPedidos($sabor_id, $tamanho_id, $tipo_produto_id = null): Collection
    {
        $aplicarFiltroProduto = function ($query) use ($sabor_id, $tamanho_id, $tipo_produto_id): void {
            $query->where('sabor_id', $sabor_id)
                ->where('tamanho_id', $tamanho_id);

            if (!empty($tipo_produto_id)) {
                $query->where('tipo_produto_id', $tipo_produto_id);
            }
        };

        return Pedido::where('ativo', true)
            ->with([
                'cliente',
                // 1. FILTRA OS FILHOS: Para que só apareçam os produtos que batem com o filtro
                'produtos' => $aplicarFiltroProduto,
                'produtos.tipoProduto',
                'produtos.sabor',
                'produtos.tamanho',
            ])
            // 2. FILTRA O PAI: Para que o Pedido só seja retornado se possuir ao menos um produto desses
            ->whereHas('produtos', $aplicarFiltroProduto)
            ->get();
    }

    /**
     * @param Pedido $pedido
     * @param Produto $produto
     * @param int|null $pedidoProdutoId
     * @return Produto
     */
    public function marcarProdutoComoProduzido(Pedido $pedido, Produto $produto, ?int $pedidoProdutoId = null): Produto
    {
        return DB::transaction(function () use ($pedido, $produto, $pedidoProdutoId): Produto {
            /** @var Pedido $pedidoTravado */
            $pedidoTravado = Pedido::query()
                ->whereKey($pedido->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$pedidoTravado->ativo) {
                throw new InvalidArgumentException('Não é possível marcar item como produzido em um pedido inativo.');
            }

            if ($pedidoProdutoId !== null) {
                $item = PedidoProduto::query()
                    ->where('id', $pedidoProdutoId)
                    ->where('pedido_id', $pedidoTravado->id)
                    ->where('produto_id', $produto->id)
                    ->lockForUpdate()
                    ->first();

                if ($item === null) {
                    throw new InvalidArgumentException('O item informado não pertence a este pedido.');
                }

                $item->produzido = true;
                $item->save();
            } else {
                $atualizados = PedidoProduto::query()
                    ->where('pedido_id', $pedidoTravado->id)
                    ->where('produto_id', $produto->id)
                    ->lockForUpdate()
                    ->exists();

                if (!$atualizados) {
                    throw new InvalidArgumentException('O produto informado não pertence a este pedido.');
                }

                $pedidoTravado->produtos()->updateExistingPivot($produto, [
                    'produzido' => true,
                ]);
            }

            $pedidoTravado->load('produtos');
            $this->marcarPedidoComoProduzido($pedidoTravado);

            return $produto;
        });
    }

    /**
     * @param Pedido $pedido
     * @return bool
     */
    public function marcarPedidoComoProduzido(Pedido $pedido): bool
    {
        $produtos = $pedido->produtos ?? null;

        if ($produtos && $produtos->isNotEmpty()) {
            $todosProduzidos = $produtos->every(function ($produto) {
                return (bool) ($produto->pivot->produzido ?? false);
            });

            if ($todosProduzidos) {
                $pedido->produzido = true;
                return $pedido->save();
            }
        }

        return false;
    }

}
