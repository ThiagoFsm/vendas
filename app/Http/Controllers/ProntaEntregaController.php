<?php

namespace App\Http\Controllers;

use App\Models\Produto;
use App\Models\ProntaEntrega;
use App\Services\ProntaEntregaService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProntaEntregaController extends Controller
{
    public function __construct(
        private readonly ProntaEntregaService $prontaEntregaService
    ) {
    }

    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json($this->prontaEntregaService->listar());
        }

        return view('pronta_entrega.index');
    }

    public function dependencias(): JsonResponse
    {
        $produtos = Produto::with(['tipoProduto', 'sabor', 'tamanho'])
            ->where('ativo', true)
            ->whereHas('tipoProduto', static fn ($query) => $query->where('ativo', true))
            ->whereHas('sabor', static fn ($query) => $query->where('ativo', true))
            ->whereHas('tamanho', static fn ($query) => $query->where('ativo', true))
            ->get();

        $tipoProdutos = $produtos->pluck('tipoProduto')->filter()->unique('id')->sortBy('id')->values();
        $sabores = $produtos->pluck('sabor')->filter()->unique('id')->sortBy('descricao')->values();
        $tamanhos = $produtos->pluck('tamanho')->filter()->unique('id')->sortBy('id')->values();

        return response()->json([
            'produtos' => $produtos,
            'tipoProdutos' => $tipoProdutos,
            'sabores' => $sabores,
            'tamanhos' => $tamanhos,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'produto_id' => 'required|integer|exists:produtos,id',
            'quantidade' => 'required|integer|min:1',
        ], [
            'produto_id.required' => 'Selecione um produto válido (tipo, sabor e tamanho).',
            'produto_id.exists' => 'O produto informado não existe no catálogo.',
            'quantidade.required' => 'Informe a quantidade.',
            'quantidade.integer' => 'A quantidade deve ser um número inteiro.',
            'quantidade.min' => 'A quantidade deve ser pelo menos 1.',
        ]);

        $produto = Produto::with(['tipoProduto', 'sabor', 'tamanho'])->find((int) $dados['produto_id']);
        if (!$this->produtoTotalmenteAtivo($produto)) {
            return response()->json([
                'message' => 'Não é possível adicionar um produto inativo (ou com tipo, sabor ou tamanho inativos) à pronta entrega.',
            ], 422);
        }

        $item = $this->prontaEntregaService->adicionar(
            (int) $dados['produto_id'],
            (int) $dados['quantidade'],
            null
        );

        $item->load(['produto.tipoProduto', 'produto.sabor', 'produto.tamanho']);

        return response()->json([
            'message' => 'Item adicionado à pronta entrega com sucesso!',
            'item' => $item,
        ], 201);
    }

    public function update(Request $request, ProntaEntrega $prontaEntrega): JsonResponse
    {
        $dados = $request->validate([
            'produto_id' => 'required|integer|exists:produtos,id',
            'quantidade' => 'required|integer|min:1',
        ], [
            'produto_id.required' => 'Selecione um produto válido (tipo, sabor e tamanho).',
            'produto_id.exists' => 'O produto informado não existe no catálogo.',
            'quantidade.required' => 'Informe a quantidade.',
            'quantidade.integer' => 'A quantidade deve ser um número inteiro.',
            'quantidade.min' => 'A quantidade deve ser pelo menos 1.',
        ]);

        if ((int) $dados['produto_id'] !== (int) $prontaEntrega->produto_id) {
            $produto = Produto::with(['tipoProduto', 'sabor', 'tamanho'])->find((int) $dados['produto_id']);
            if (!$this->produtoTotalmenteAtivo($produto)) {
                return response()->json([
                    'message' => 'Não é possível vincular um produto inativo (ou com tipo, sabor ou tamanho inativos) à pronta entrega.',
                ], 422);
            }
        }

        $item = $this->prontaEntregaService->atualizar(
            $prontaEntrega,
            (int) $dados['produto_id'],
            (int) $dados['quantidade']
        );

        return response()->json([
            'message' => 'Item à pronta entrega atualizado com sucesso!',
            'item' => $item,
        ]);
    }

    private function produtoTotalmenteAtivo(?Produto $produto): bool
    {
        return $produto !== null
            && (bool) $produto->ativo
            && (bool) ($produto->tipoProduto?->ativo ?? false)
            && (bool) ($produto->sabor?->ativo ?? false)
            && (bool) ($produto->tamanho?->ativo ?? false);
    }

    public function destroy(ProntaEntrega $prontaEntrega): JsonResponse
    {
        $this->prontaEntregaService->excluir($prontaEntrega);

        return response()->json([
            'message' => 'Item removido da pronta entrega com sucesso!',
        ]);
    }
}
