<?php

namespace App\Services;

use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\Produto;
use App\Models\Retirada;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProducaoService
{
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
