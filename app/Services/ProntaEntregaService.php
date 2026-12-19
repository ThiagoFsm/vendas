<?php

namespace App\Services;

use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\ProntaEntrega;
use App\Models\Retirada;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProntaEntregaService
{
    /**
     * @return Collection<int, ProntaEntrega>
     */
    public function listar(): Collection
    {
        return ProntaEntrega::with([
            'produto.tipoProduto',
            'produto.sabor',
            'produto.tamanho',
        ])
            ->where('quantidade', '>', 0)
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Retorna o total disponível em pronta entrega agrupado por produto_id.
     *
     * @return array<int, int>
     */
    public function mapaDisponivelPorProduto(): array
    {
        return ProntaEntrega::query()
            ->select('produto_id', DB::raw('SUM(quantidade) as total'))
            ->where('quantidade', '>', 0)
            ->groupBy('produto_id')
            ->pluck('total', 'produto_id')
            ->map(static fn ($total): int => (int) $total)
            ->toArray();
    }

    public function adicionar(int $produtoId, int $quantidade, ?int $pedidoOrigemId = null): ProntaEntrega
    {
        if ($quantidade < 1) {
            throw new InvalidArgumentException('A quantidade do item à pronta entrega deve ser pelo menos 1.');
        }

        return ProntaEntrega::create([
            'produto_id' => $produtoId,
            'quantidade' => $quantidade,
            'pedido_origem_id' => $pedidoOrigemId,
        ]);
    }

    public function atualizar(ProntaEntrega $prontaEntrega, int $produtoId, int $quantidade): ProntaEntrega
    {
        if ($quantidade < 1) {
            throw new InvalidArgumentException('A quantidade deve ser pelo menos 1.');
        }

        return DB::transaction(function () use ($prontaEntrega, $produtoId, $quantidade): ProntaEntrega {
            /** @var ProntaEntrega $registroTravado */
            $registroTravado = ProntaEntrega::query()
                ->whereKey($prontaEntrega->id)
                ->lockForUpdate()
                ->firstOrFail();

            $dadosAtualizar = [
                'produto_id' => $produtoId,
                'quantidade' => $quantidade,
            ];

            if ((int) $registroTravado->produto_id !== $produtoId) {
                $dadosAtualizar['pedido_origem_id'] = null;
            }

            $registroTravado->update($dadosAtualizar);

            return $registroTravado->fresh(['produto.tipoProduto', 'produto.sabor', 'produto.tamanho']) ?? $registroTravado;
        });
    }

    public function excluir(ProntaEntrega $prontaEntrega): bool
    {
        return (bool) $prontaEntrega->delete();
    }

    /**
     * Consome a quantidade solicitada de um produto na tabela pronta_entregas (ordem FIFO).
     */
    public function consumir(int $produtoId, int $quantidade): void
    {
        if ($quantidade <= 0) {
            return;
        }

        $registros = ProntaEntrega::query()
            ->where('produto_id', $produtoId)
            ->where('quantidade', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $totalDisponivel = (int) $registros->sum('quantidade');
        if ($totalDisponivel < $quantidade) {
            throw new InvalidArgumentException(
                "Quantidade insuficiente à pronta entrega para este produto (disponível: {$totalDisponivel}, solicitado: {$quantidade})."
            );
        }

        $restante = $quantidade;
        foreach ($registros as $registro) {
            if ($restante <= 0) {
                break;
            }

            if ($registro->quantidade <= $restante) {
                $restante -= $registro->quantidade;
                $registro->delete();
            } else {
                $registro->quantidade -= $restante;
                $registro->save();
                $restante = 0;
            }
        }
    }

    /**
     * Envia todos os itens já produzidos de um pedido para a tabela pronta_entregas,
     * exceto quando a entrega/retirada do pedido já foi realizada.
     */
    public function enviarItensProduzidosDoPedido(Pedido $pedido): void
    {
        $pedido->load(['produtos', 'entrega_retirada']);

        $entregaRetirada = $pedido->entrega_retirada;
        if (($entregaRetirada instanceof Entrega || $entregaRetirada instanceof Retirada) && $entregaRetirada->realizada) {
            return;
        }

        foreach ($pedido->produtos as $produto) {
            $produzido = (bool) ($produto->pivot->produzido ?? false);
            $quantidade = (int) ($produto->pivot->quantidade ?? 0);

            if ($produzido && $quantidade > 0) {
                $this->adicionar($produto->id, $quantidade, $pedido->id);
            }
        }
    }
}
