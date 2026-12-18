<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Vendedor;

class ClienteService
{
    /**
     * @return array{vendedores: \Illuminate\Database\Eloquent\Collection<int, Vendedor>}
     */
    public function gerenciarDependencias(): array
    {
        return [
            'vendedores' => Vendedor::orderBy('nome')->get(),
        ];
    }

    /**
     * Lista os pedidos ativos com o nome do cliente e o nome do vendedor,
     * ordenados alfabeticamente pelo nome do cliente.
     *
     * @return list<array{pedido_id: int, cliente: string|null, vendedor_id: int|null, vendedor: string|null}>
     */
    public function listarClientesPedidos(): array
    {
        return Pedido::query()
            ->select('pedidos.*')
            ->leftJoin('clientes', 'clientes.id', '=', 'pedidos.cliente_id')
            ->where('pedidos.ativo', true)
            ->with(['cliente.vendedor'])
            ->orderBy('clientes.nome')
            ->orderBy('pedidos.id')
            ->get()
            ->map(static function (Pedido $pedido): array {
                $cliente = $pedido->getRelationValue('cliente');
                $vendedor = $cliente instanceof Cliente ? $cliente->getRelationValue('vendedor') : null;

                return [
                    'pedido_id' => (int) $pedido->id,
                    'cliente' => $cliente instanceof Cliente ? $cliente->nome : null,
                    'vendedor_id' => $vendedor instanceof Vendedor ? (int) $vendedor->id : null,
                    'vendedor' => $vendedor instanceof Vendedor ? $vendedor->nome : null,
                ];
            })
            ->values()
            ->all();
    }
}
