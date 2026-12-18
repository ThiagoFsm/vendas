<?php

namespace App\Http\Controllers;

use App\Models\Bairro;
use App\Models\Retirada;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RetiradaController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @param Request $request
     * @return View|JsonResponse
     */
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax() || $request->wantsJson()) {
            $query = Retirada::with([
                'pedido.cliente.vendedor',
                'pedido.produtos.tipoProduto',
                'pedido.produtos.sabor',
                'pedido.produtos.tamanho',
            ])->where(function ($q) {
                $q->whereDoesntHave('pedido')
                    ->orWhereHas('pedido', fn ($pedidoQuery) => $pedidoQuery->where('ativo', true));
            });

            if ($request->filled('data')) {
                $query->whereDate('data', $request->input('data'));
            }

            if ($request->filled('periodo')) {
                $query->where('periodo', $request->input('periodo'));
            }

            if ($request->filled('bairro')) {
                $query->where('bairro', 'like', '%' . $request->input('bairro') . '%');
            }

            $retiradas = $query->orderBy('data', 'desc')
                ->orderBy('id', 'desc')
                ->get();

            return response()->json($retiradas);
        }

        return view('retiradas.index');
    }

    /**
     * Retorna dependências para filtros e formulários
     *
     * @return JsonResponse
     */
    public function dependencias(): JsonResponse
    {
        return response()->json([
            'bairros' => Bairro::orderBy('descricao')->get(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return View|JsonResponse
     */
    public function create(): View|JsonResponse
    {
        return response()->json([
            'bairros' => Bairro::orderBy('descricao')->get(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'bairro' => 'required|string|in:Jacy,Tiradentes',
            'data' => 'nullable|date',
            'periodo' => 'nullable|string|in:Manhã,Tarde,Noite',
            'horas' => 'nullable|date_format:H:i',
            'realizada' => 'nullable|boolean',
        ], [
            'bairro.in' => 'O local da retirada deve ser Jacy ou Tiradentes.',
            'periodo.in' => 'O período deve ser Manhã, Tarde ou Noite.',
            'horas.date_format' => 'O horário informado deve estar no formato HH:MM.',
        ]);

        if (array_key_exists('data', $dados) && empty($dados['data'])) {
            $dados['data'] = null;
        }

        if (array_key_exists('periodo', $dados) && empty($dados['periodo'])) {
            $dados['periodo'] = null;
        }

        if (array_key_exists('horas', $dados) && empty($dados['horas'])) {
            $dados['horas'] = null;
        }

        $dados['realizada'] = (bool) ($dados['realizada'] ?? false);

        $retirada = Retirada::create($dados);

        return response()->json([
            'message' => 'Retirada cadastrada com sucesso!',
            'retirada' => $retirada,
        ], 201);
    }

    /**
     * Display the specified resource.
     *
     * @param Retirada $retirada
     * @return JsonResponse
     */
    public function show(Retirada $retirada): JsonResponse
    {
        $retirada->load([
            'pedido.cliente.vendedor',
            'pedido.produtos.tipoProduto',
            'pedido.produtos.sabor',
            'pedido.produtos.tamanho',
        ]);

        return response()->json($retirada);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param Retirada $retirada
     * @return JsonResponse
     */
    public function edit(Retirada $retirada): JsonResponse
    {
        return response()->json($retirada->load([
            'pedido.cliente',
        ]));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param Request $request
     * @param Retirada $retirada
     * @return JsonResponse
     */
    public function update(Request $request, Retirada $retirada): JsonResponse
    {
        $dados = $request->validate([
            'bairro' => 'required|string|in:Jacy,Tiradentes',
            'data' => 'nullable|date',
            'periodo' => 'nullable|string|in:Manhã,Tarde,Noite',
            'horas' => 'nullable|date_format:H:i',
            'realizada' => 'nullable|boolean',
        ], [
            'bairro.in' => 'O local da retirada deve ser Jacy ou Tiradentes.',
            'periodo.in' => 'O período deve ser Manhã, Tarde ou Noite.',
            'horas.date_format' => 'O horário informado deve estar no formato HH:MM.',
        ]);

        if (array_key_exists('data', $dados) && empty($dados['data'])) {
            $dados['data'] = null;
        }

        if (array_key_exists('periodo', $dados) && empty($dados['periodo'])) {
            $dados['periodo'] = null;
        }

        if (array_key_exists('horas', $dados) && empty($dados['horas'])) {
            $dados['horas'] = null;
        }

        if (!array_key_exists('realizada', $dados) || $dados['realizada'] === null) {
            $dados['realizada'] = (bool) $retirada->realizada;
        } else {
            $dados['realizada'] = (bool) $dados['realizada'];
        }

        $retirada->load('pedido.produtos');
        if ($retirada->pedido && !$retirada->pedido->ativo) {
            return response()->json([
                'message' => 'Não é possível editar a retirada de um pedido inativo. Ative o pedido primeiro.',
            ], 422);
        }

        if (!empty($dados['realizada']) && $retirada->pedido) {
            $pedido = $retirada->pedido;
            $todosItensProduzidos = $pedido->produtos->isNotEmpty()
                ? $pedido->produtos->every(fn ($produto): bool => (bool) ($produto->pivot->produzido ?? false))
                : (bool) $pedido->produzido;

            if (!$pedido->produzido || !$todosItensProduzidos) {
                return response()->json([
                    'message' => 'Não é possível marcar como retirada: todos os itens do pedido precisam estar produzidos primeiro.',
                ], 422);
            }
        }

        $retirada->update($dados);
        $retirada->load([
            'pedido.cliente.vendedor',
            'pedido.produtos.tipoProduto',
            'pedido.produtos.sabor',
            'pedido.produtos.tamanho',
        ]);

        return response()->json([
            'message' => 'Retirada atualizada com sucesso!',
            'retirada' => $retirada,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param Retirada $retirada
     * @return JsonResponse
     */
    public function destroy(Retirada $retirada): JsonResponse
    {
        if ($retirada->pedido()->exists()) {
            return response()->json([
                'message' => 'Não é possível excluir esta retirada porque existe um pedido vinculado a ela.',
            ], 422);
        }

        $retirada->delete();

        return response()->json([
            'message' => 'Retirada excluída com sucesso!',
        ]);
    }
}
