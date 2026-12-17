<?php

namespace App\Services;

use App\Models\Bairro;
use App\Models\Cliente;
use App\Models\Produto;
use App\Models\Sabor;
use App\Models\Tamanho;
use App\Models\TipoProduto;
use App\Models\Vendedor;
use Exception;
use Illuminate\Support\Facades\DB;

class ClienteService
{
    public function gerenciarDependencias(): array
    {
        $dependencias['clientes'] = Cliente::all();
        $dependencias['vendedores'] = Vendedor::all();

        return $dependencias;
    }

    public function salvarCliente($dados)
    {
        if (is_null($dados)) return [];

        try {
            return DB::transaction(function () use ($dados) {
                $cliente = new Cliente();
                $cliente->nome = $dados['nome'];
                $cliente->vendedor_id = $dados['vendedor_id'];
                $cliente->save();

                return $cliente;
            });
        } catch (Exception $e) {
            return $e->getMessage();
        }
    }

    public function gerenciarDependenciasPedido(): array
    {
        $produtosAtivos = Produto::with(['tipoProduto', 'sabor', 'tamanho'])
            ->where('ativo', true)
            ->whereHas('tipoProduto', fn ($query) => $query->where('ativo', true))
            ->whereHas('sabor', fn ($query) => $query->where('ativo', true))
            ->whereHas('tamanho', fn ($query) => $query->where('ativo', true))
            ->get();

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
        $dependencias['bairros'] = Bairro::all();

        return $dependencias;
    }
}
