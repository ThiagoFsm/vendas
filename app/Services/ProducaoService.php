<?php

namespace App\Services;

use App\Models\Pedido;
use App\Models\Produto;
use App\Models\Sabor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ProducaoService
{
    /**
     * Lista os sabores e tamanhos elegíveis para a tela de produção:
     * - combinações com produto, tipo de produto, sabor e tamanho ativos no catálogo; OU
     * - combinações que possuam ao menos um item pendente de produção (produzido = false)
     *   em um pedido ativo, mesmo que algum cadastro tenha sido inativado.
     *
     * Sabores sem nenhum tamanho elegível são descartados.
     *
     * @return Collection<int, array{id: int, descricao: string, ativo: bool, tamanhos: Collection<int, array{id: int, descricao: string, ativo: bool}>}>
     */
    public function listarSaboresComTamanhosAtivos(): Collection
    {
        $filtroProdutoElegivel = function (Builder $query): void {
            $query->where(function (Builder $q): void {
                $q->where('produtos.ativo', true)
                    ->whereHas('tipoProduto', fn (Builder $tp) => $tp->where('ativo', true))
                    ->whereHas('sabor', fn (Builder $s) => $s->where('ativo', true))
                    ->whereHas('tamanho', fn (Builder $t) => $t->where('ativo', true));
            })->orWhereHas('pedidos', function (Builder $q): void {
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
                    ->map(function (Collection $produtosDoTamanho) use ($sabor): array {
                        /** @var Produto $primeiroProduto */
                        $primeiroProduto = $produtosDoTamanho->first();
                        $tamanho = $primeiroProduto->tamanho;

                        $catalogoAtivo = $sabor->ativo
                            && $tamanho->ativo
                            && $produtosDoTamanho->contains(
                                fn (Produto $produto): bool => $produto->ativo && $produto->tipoProduto->ativo
                            );

                        return [
                            'id' => $tamanho->id,
                            'descricao' => $tamanho->descricao,
                            'ativo' => $catalogoAtivo,
                        ];
                    })
                    ->sortBy('id')
                    ->values();

                return [
                    'id' => $sabor->id,
                    'descricao' => $sabor->descricao,
                    'ativo' => (bool) $sabor->ativo,
                    'tamanhos' => $tamanhos,
                ];
            })
            ->filter(fn (array $sabor): bool => $sabor['tamanhos']->isNotEmpty())
            ->values();
    }

    /**
     * @param $sabor_id
     * @param $tamanho_id
     * @return Collection
     */
    public function filtarPedidos($sabor_id, $tamanho_id): Collection
    {
        return Pedido::where('ativo', true)
            ->with([
            'cliente',
            // 1. FILTRA OS FILHOS: Para que só apareçam os produtos que batem com o filtro
            'produtos' => function ($query) use ($sabor_id, $tamanho_id) {
                $query->where('sabor_id', $sabor_id)
                    ->where('tamanho_id', $tamanho_id);
            },
            'produtos.tipoProduto',
            'produtos.sabor',
            'produtos.tamanho',
        ])
            // 2. FILTRA O PAI: Para que o Pedido só seja retornado se possuir ao menos um produto desses
            ->whereHas('produtos', function ($query) use ($sabor_id, $tamanho_id) {
                $query->where('sabor_id', $sabor_id)
                    ->where('tamanho_id', $tamanho_id);
            })->get();
    }

    /**
     * @param Pedido $pedido
     * @param Produto $produto
     * @return Produto
     */
    public function marcarProdutoComoProduzido(Pedido $pedido, Produto $produto): Produto
    {
        $pedido->produtos()->updateExistingPivot($produto, [
            'produzido' => true
        ]);

        $pedido->load('produtos');
        $this->marcarPedidoComoProduzido($pedido);

        return $produto;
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
