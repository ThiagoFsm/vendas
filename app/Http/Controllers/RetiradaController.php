<?php

namespace App\Http\Controllers;

use App\Models\Bairro;
use App\Models\Pedido;
use App\Models\Retirada;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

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

        try {
            $retiradaAtualizada = DB::transaction(function () use ($retirada, $dados): Retirada {
                /** @var Retirada $retiradaTravada */
                $retiradaTravada = Retirada::query()
                    ->whereKey($retirada->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($retiradaTravada->realizada) {
                    throw new InvalidArgumentException('Não é possível editar uma retirada que já foi realizada.');
                }

                /** @var Pedido|null $pedido */
                $pedido = $retiradaTravada->pedido()
                    ->with('produtos')
                    ->lockForUpdate()
                    ->first();

                if ($pedido && !$pedido->ativo) {
                    throw new InvalidArgumentException('Não é possível editar a retirada de um pedido inativo. Ative o pedido primeiro.');
                }

                if (!empty($dados['realizada']) && $pedido) {
                    $todosItensProduzidos = $pedido->produtos->isNotEmpty()
                        ? $pedido->produtos->every(fn ($produto): bool => (bool) ($produto->pivot->produzido ?? false))
                        : (bool) $pedido->produzido;

                    if (!$pedido->produzido || !$todosItensProduzidos) {
                        throw new InvalidArgumentException('Não é possível marcar como retirada: todos os itens do pedido precisam estar produzidos primeiro.');
                    }
                }

                $retiradaTravada->update($dados);

                return $retiradaTravada;
            });
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        $retiradaAtualizada->load([
            'pedido.cliente.vendedor',
            'pedido.produtos.tipoProduto',
            'pedido.produtos.sabor',
            'pedido.produtos.tamanho',
        ]);

        return response()->json([
            'message' => 'Retirada atualizada com sucesso!',
            'retirada' => $retiradaAtualizada,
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
