<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\Retirada;
use App\Models\Vendedor;
use Illuminate\Support\Facades\DB;

class RelatorioService
{
    /**
     * Retorna os dados consolidados para a tela de Relatórios.
     *
     * @return array{
     *     pedidos: list<array<string, mixed>>,
     *     sobremesas: list<array<string, mixed>>,
     *     vendedores: list<array{id: int, nome: string}>
     * }
     */
    public function obterDados(): array
    {
        return [
            'pedidos' => $this->relatorioPedidos(),
            'sobremesas' => $this->relatorioSobremesas(),
            'vendedores' => Vendedor::query()
                ->orderBy('nome')
                ->get(['id', 'nome'])
                ->map(static fn (Vendedor $vendedor): array => [
                    'id' => (int) $vendedor->id,
                    'nome' => (string) $vendedor->nome,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Lista os pedidos ativos com suas informações financeiras, data de entrega/retirada e status de pagamento.
     *
     * @return list<array<string, mixed>>
     */
    public function relatorioPedidos(): array
    {
        return Pedido::query()
            ->where('ativo', true)
            ->with([
                'cliente.vendedor',
                'entrega_retirada',
            ])
            ->orderBy('id')
            ->get()
            ->map(function (Pedido $pedido): array {
                $cliente = $pedido->getRelationValue('cliente');
                $vendedor = $cliente instanceof Cliente ? $cliente->getRelationValue('vendedor') : null;
                $entregaRetirada = $pedido->entrega_retirada;

                $dataEntregaRetirada = ($entregaRetirada instanceof Entrega || $entregaRetirada instanceof Retirada)
                    && !empty($entregaRetirada->data)
                    ? (string) $entregaRetirada->data
                    : null;

                $valorUber = ($entregaRetirada instanceof Entrega
                    && $entregaRetirada->valor_uber !== null
                    && (float) $entregaRetirada->valor_uber > 0)
                    ? round((float) $entregaRetirada->valor_uber, 2)
                    : null;

                $valorTotal = round((float) ($pedido->valor_total ?? 0), 2);
                $valorProdutos = round((float) ($pedido->valor_produtos ?? max(0.0, $valorTotal - ($valorUber ?? 0.0))), 2);
                $valorAntecipado = round((float) ($pedido->valor_antecipado ?? 0), 2);
                $valorRestante = round((float) ($pedido->valor_restante ?? 0), 2);
                $troco = round((float) ($pedido->troco ?? max(0.0, $valorAntecipado - $valorTotal)), 2);

                return [
                    'id' => (int) $pedido->id,
                    'cliente' => $cliente instanceof Cliente ? $cliente->nome : null,
                    'vendedor_id' => $vendedor instanceof Vendedor ? (int) $vendedor->id : null,
                    'vendedor' => $vendedor instanceof Vendedor ? $vendedor->nome : null,
                    'data_entrega_retirada' => $dataEntregaRetirada,
                    'pago' => (bool) $pedido->pago,
                    'quantidade_itens' => (int) $pedido->quantidade_itens,
                    'valor_produtos' => $valorProdutos,
                    'valor_uber' => $valorUber,
                    'valor_antecipado' => $valorAntecipado,
                    'valor_restante' => $valorRestante,
                    'troco' => $troco,
                    'valor_total' => $valorTotal,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Agrupa os itens de pedidos ativos por tipo de produto, sabor e tamanho,
     * agrupados por sabor em ordem alfabética.
     *
     * @return list<array<string, mixed>>
     */
    public function relatorioSobremesas(): array
    {
        return DB::table('pedido_produto')
            ->join('pedidos', 'pedidos.id', '=', 'pedido_produto.pedido_id')
            ->join('produtos', 'produtos.id', '=', 'pedido_produto.produto_id')
            ->leftJoin('tipo_produtos', 'tipo_produtos.id', '=', 'produtos.tipo_produto_id')
            ->leftJoin('sabores', 'sabores.id', '=', 'produtos.sabor_id')
            ->leftJoin('tamanhos', 'tamanhos.id', '=', 'produtos.tamanho_id')
            ->where('pedidos.ativo', true)
            ->groupBy('produtos.id', 'tipo_produtos.descricao', 'sabores.descricao', 'tamanhos.descricao')
            ->select([
                'produtos.id as produto_id',
                'tipo_produtos.descricao as tipo_produto',
                'sabores.descricao as sabor',
                'tamanhos.descricao as tamanho',
                DB::raw('SUM(pedido_produto.quantidade) as quantidade'),
            ])
            ->orderBy('sabores.descricao')
            ->orderBy('tipo_produtos.descricao')
            ->orderBy('tamanhos.descricao')
            ->get()
            ->map(static fn (object $row): array => [
                'produto_id' => (int) $row->produto_id,
                'tipo_produto' => $row->tipo_produto,
                'sabor' => $row->sabor,
                'tamanho' => $row->tamanho,
                'quantidade' => (int) $row->quantidade,
            ])
            ->values()
            ->all();
    }

    /**
     * Filtra o relatório de pedidos aplicando os mesmos filtros ativos na tela de Relatórios.
     *
     * @param array<string, mixed> $filtros
     * @return list<array<string, mixed>>
     */
    public function relatorioPedidosFiltrados(array $filtros = []): array
    {
        $termo = $this->normalizarTexto((string) ($filtros['termo'] ?? ''));
        $termoNumero = str_replace('#', '', $termo);
        $vendedorId = $filtros['vendedor_id'] ?? null;
        $pagamento = (string) ($filtros['pagamento'] ?? '');

        return array_values(array_filter(
            $this->relatorioPedidos(),
            function (array $pedido) use ($termo, $termoNumero, $vendedorId, $pagamento): bool {
                if ($vendedorId !== null && $vendedorId !== '' && (string) ($pedido['vendedor_id'] ?? '') !== (string) $vendedorId) {
                    return false;
                }

                if ($pagamento === 'pago' && empty($pedido['pago'])) {
                    return false;
                }

                if ($pagamento === 'pendente' && !empty($pedido['pago'])) {
                    return false;
                }

                if ($termo !== '') {
                    $numero = (string) ($pedido['id'] ?? '');
                    $cliente = $this->normalizarTexto((string) ($pedido['cliente'] ?? ''));
                    $vendedor = $this->normalizarTexto((string) ($pedido['vendedor'] ?? ''));

                    $match = ($termoNumero !== '' && str_contains($numero, $termoNumero))
                        || str_contains($cliente, $termo)
                        || str_contains($vendedor, $termo);

                    if (!$match) {
                        return false;
                    }
                }

                return true;
            }
        ));
    }

    /**
     * Filtra o relatório de sobremesas aplicando os mesmos filtros ativos na tela de Relatórios
     * (busca por texto, sabor e tamanho).
     *
     * @param array<string, mixed> $filtros
     * @return list<array<string, mixed>>
     */
    public function relatorioSobremesasFiltradas(array $filtros = []): array
    {
        $termo = $this->normalizarTexto((string) ($filtros['termo'] ?? ''));
        $sabor = trim((string) ($filtros['sabor'] ?? ''));
        $tamanho = trim((string) ($filtros['tamanho'] ?? ''));

        if ($termo === '' && $sabor === '' && $tamanho === '') {
            return $this->relatorioSobremesas();
        }

        return array_values(array_filter(
            $this->relatorioSobremesas(),
            function (array $item) use ($termo, $sabor, $tamanho): bool {
                if ($sabor !== '' && trim((string) ($item['sabor'] ?? '')) !== $sabor) {
                    return false;
                }

                if ($tamanho !== '' && trim((string) ($item['tamanho'] ?? '')) !== $tamanho) {
                    return false;
                }

                if ($termo !== '' && !str_contains($this->normalizarTexto((string) ($item['sabor'] ?? '')), $termo)) {
                    return false;
                }

                return true;
            }
        ));
    }

    private function normalizarTexto(string $texto): string
    {
        $base = mb_strtolower(trim($texto));
        $transliterado = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base);

        return $transliterado !== false ? $transliterado : $base;
    }
}
