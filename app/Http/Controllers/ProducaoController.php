<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Models\Produto;
use App\Services\ProducaoService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class ProducaoController extends Controller
{
    protected ProducaoService $producaoService;

    public function __construct(ProducaoService $producaoService)
    {
        $this->producaoService = $producaoService;
    }

    /**
     * @param Request $request
     * @return View|JsonResponse
     */
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax() || $request->wantsJson()) {
            $sabor_id = $request->input('sabor_id');
            $tamanho_id = $request->input('tamanho_id');
            $tipo_produto_id = $request->input('tipo_produto_id');
            $pedidosFiltrados = $this->producaoService->filtarPedidos($sabor_id, $tamanho_id, $tipo_produto_id);

            return response()->json($pedidosFiltrados);
        }

        $tiposProdutos = $this->producaoService->listarTiposProdutosComSaboresETamanhos();

        return view('producao.index', compact('tiposProdutos'));
    }

    /**
     * @param Request $request
     * @param Produto $produto
     * @param Pedido $pedido
     * @return JsonResponse
     */
    public function store(Request $request, Produto $produto, Pedido $pedido): JsonResponse
    {
        if (!$pedido->ativo) {
            return response()->json([
                'message' => 'Não é possível marcar item como produzido em um pedido inativo.',
            ], 422);
        }

        $pedidoProdutoId = $request->filled('pedido_produto_id')
            ? (int) $request->input('pedido_produto_id')
            : null;

        try {
            $produtoProduzido = $this->producaoService->marcarProdutoComoProduzido($pedido, $produto, $pedidoProdutoId);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json($produtoProduzido);
    }
}
