<?php

namespace App\Http\Controllers;

use App\Models\Bairro;
use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\Vendedor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EntregaController extends Controller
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
            $query = Entrega::with([
                'bairro',
                'entregador',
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

            if ($request->filled('entregador_id')) {
                $query->where('entregador_id', $request->input('entregador_id'));
            }

            if ($request->filled('tipo')) {
                $tipo = $request->input('tipo');
                if ($tipo === 'uber') {
                    $query->where(function ($q) {
                        $q->whereNotNull('valor_uber')
                            ->orWhere(function ($subQ) {
                                $subQ->whereNull('entregador_id')
                                    ->where(function ($enderecoQ) {
                                        $enderecoQ->whereNotNull('rua')
                                            ->orWhereNotNull('bairro_id');
                                    });
                            });
                    });
                } elseif ($tipo === 'entregador') {
                    $query->whereNotNull('entregador_id');
                }
            }

            $entregas = $query->orderBy('data', 'desc')
                ->orderBy('id', 'desc')
                ->get();

            return response()->json($entregas);
        }

        return view('entregas.index');
    }

    /**
     * Retorna dependências para filtros e formulários
     *
     * @return JsonResponse
     */
    public function dependencias(): JsonResponse
    {
        return response()->json([
            'entregadores' => Vendedor::orderBy('nome')->get(),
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
            'entregadores' => Vendedor::orderBy('nome')->get(),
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
        $dados = $this->validarENormalizarDados($request);

        $entrega = Entrega::create($dados);
        $entrega->load(['bairro', 'entregador']);

        return response()->json([
            'message' => 'Entrega cadastrada com sucesso!',
            'entrega' => $entrega,
        ], 201);
    }

    /**
     * Display the specified resource.
     *
     * @param Entrega $entrega
     * @return JsonResponse
     */
    public function show(Entrega $entrega): JsonResponse
    {
        $entrega->load([
            'bairro',
            'entregador',
            'pedido.cliente.vendedor',
            'pedido.produtos.tipoProduto',
            'pedido.produtos.sabor',
            'pedido.produtos.tamanho',
        ]);

        return response()->json($entrega);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param Entrega $entrega
     * @return JsonResponse
     */
    public function edit(Entrega $entrega): JsonResponse
    {
        return response()->json($entrega->load([
            'bairro',
            'entregador',
            'pedido.cliente',
        ]));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param Request $request
     * @param Entrega $entrega
     * @return JsonResponse
     */
    public function update(Request $request, Entrega $entrega): JsonResponse
    {
        $dados = $this->validarENormalizarDados($request, $entrega);

        try {
            $entregaAtualizada = DB::transaction(function () use ($entrega, $dados): Entrega {
                /** @var Entrega $entregaTravada */
                $entregaTravada = Entrega::query()
                    ->whereKey($entrega->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($entregaTravada->realizada) {
                    throw new InvalidArgumentException('Não é possível editar uma entrega que já foi realizada.');
                }

                /** @var Pedido|null $pedido */
                $pedido = $entregaTravada->pedido()
                    ->with('produtos')
                    ->lockForUpdate()
                    ->first();

                if ($pedido && !$pedido->ativo) {
                    throw new InvalidArgumentException('Não é possível editar a entrega de um pedido inativo. Ative o pedido primeiro.');
                }

                if (!empty($dados['realizada']) && $pedido) {
                    $todosItensProduzidos = $pedido->produtos->isNotEmpty()
                        ? $pedido->produtos->every(fn ($produto): bool => (bool) ($produto->pivot->produzido ?? false))
                        : (bool) $pedido->produzido;

                    if (!$pedido->produzido || !$todosItensProduzidos) {
                        throw new InvalidArgumentException('Não é possível marcar como entregue: todos os itens do pedido precisam estar produzidos primeiro.');
                    }
                }

                $valorUberAnterior = (float) ($entregaTravada->valor_uber ?? 0);
                $valorUberNovo = array_key_exists('valor_uber', $dados)
                    ? (float) ($dados['valor_uber'] ?? 0)
                    : $valorUberAnterior;

                $entregaTravada->update($dados);

                if ($pedido && abs($valorUberNovo - $valorUberAnterior) > 0.001) {
                    $diferencaUber = $valorUberNovo - $valorUberAnterior;

                    $novoTotal = max(0.0, round((float) $pedido->valor_total + $diferencaUber, 2));
                    $valorProdutos = max(0.0, round($novoTotal - $valorUberNovo, 2));
                    $valorAntecipado = (float) ($pedido->valor_antecipado ?? 0);
                    $novoRestante = max(0.0, round($novoTotal - $valorAntecipado, 2));
                    $novoTroco = max(0.0, round($valorAntecipado - $novoTotal, 2));

                    $pedido->valor_produtos = $valorProdutos;
                    $pedido->valor_total = $novoTotal;
                    $pedido->valor_restante = $novoRestante;
                    $pedido->troco = $novoTroco;
                    $pedido->pago = $novoRestante <= 0.0;
                    $pedido->save();
                }

                return $entregaTravada;
            });
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        $entregaAtualizada->load([
            'bairro',
            'entregador',
            'pedido.cliente.vendedor',
            'pedido.produtos.tipoProduto',
            'pedido.produtos.sabor',
            'pedido.produtos.tamanho',
        ]);

        return response()->json([
            'message' => 'Entrega atualizada com sucesso!',
            'entrega' => $entregaAtualizada,
        ]);
    }

    /**
     * Valida e normaliza os dados de entrega aplicando os campos obrigatórios de cada modalidade
     * (Entrega: entregador_id; Uber: bairro_id, rua, numero; valor_uber opcional).
     *
     * @return array<string, mixed>
     */
    private function validarENormalizarDados(Request $request, ?Entrega $entregaAtual = null): array
    {
        $modalidade = $request->input('modalidade');
        if ($modalidade === null || $modalidade === '') {
            if ($request->filled('entregador_id')) {
                $modalidade = 'entrega';
            } elseif ($request->filled('bairro_id') || $request->filled('rua') || $request->filled('numero') || $request->filled('valor_uber')) {
                $modalidade = 'uber';
            } elseif ($entregaAtual !== null) {
                $modalidade = $entregaAtual->entregador_id ? 'entrega' : 'uber';
            }
        }

        $merge = ['modalidade' => $modalidade];
        if ($request->has('valor_uber')) {
            $valorUberBruto = $request->input('valor_uber');
            if ($valorUberBruto === null || (is_string($valorUberBruto) && trim($valorUberBruto) === '')) {
                $merge['valor_uber'] = null;
            } else {
                $valorUberNormalizado = $this->normalizarValorUber($valorUberBruto);
                if ($valorUberNormalizado !== null) {
                    $merge['valor_uber'] = $valorUberNormalizado;
                }
            }
        }
        $request->merge($merge);

        $dados = $request->validate([
            'modalidade' => 'required|in:entrega,uber',
            'bairro_id' => 'required_if:modalidade,uber|nullable|integer|exists:bairros,id',
            'rua' => 'required_if:modalidade,uber|nullable|string|max:255',
            'numero' => 'required_if:modalidade,uber|nullable|string|max:50',
            'valor_uber' => 'nullable|numeric|min:0|max:999999.99',
            'entregador_id' => 'required_if:modalidade,entrega|nullable|integer|exists:vendedores,id',
            'data' => 'nullable|date',
            'periodo' => 'nullable|string|in:Manhã,Tarde,Noite',
            'horas' => 'nullable|date_format:H:i',
            'realizada' => 'nullable|boolean',
        ], [
            'modalidade.required' => 'Informe a modalidade da entrega (Entrega ou Uber).',
            'modalidade.in' => 'A modalidade informada é inválida.',
            'entregador_id.required_if' => 'Selecione o entregador responsável.',
            'bairro_id.required_if' => 'Selecione o bairro para a entrega por Uber.',
            'rua.required_if' => 'Informe a rua para a entrega por Uber.',
            'numero.required_if' => 'Informe o número para a entrega por Uber.',
            'valor_uber.numeric' => 'O valor do Uber deve ser numérico.',
            'valor_uber.min' => 'O valor do Uber não pode ser negativo.',
            'valor_uber.max' => 'O valor do Uber não pode ultrapassar R$ 999.999,99.',
            'periodo.in' => 'O período deve ser Manhã, Tarde ou Noite.',
            'horas.date_format' => 'O horário informado deve estar no formato HH:MM.',
        ]);

        $ehUber = $dados['modalidade'] === 'uber';

        $valorUberFinal = $ehUber && isset($dados['valor_uber']) && (float) $dados['valor_uber'] > 0
            ? round((float) $dados['valor_uber'], 2)
            : null;

        $realizadaFinal = array_key_exists('realizada', $dados) && $dados['realizada'] !== null
            ? (bool) $dados['realizada']
            : ($entregaAtual !== null ? (bool) $entregaAtual->realizada : false);

        return [
            'data' => !empty($dados['data']) ? $dados['data'] : null,
            'periodo' => !empty($dados['periodo']) ? $dados['periodo'] : null,
            'horas' => !empty($dados['horas']) ? $dados['horas'] : null,
            'realizada' => $realizadaFinal,
            'entregador_id' => !$ehUber && !empty($dados['entregador_id']) ? (int) $dados['entregador_id'] : null,
            'bairro_id' => $ehUber && !empty($dados['bairro_id']) ? (int) $dados['bairro_id'] : null,
            'rua' => $ehUber && !empty($dados['rua']) ? trim((string) $dados['rua']) : null,
            'numero' => $ehUber && !empty($dados['numero']) ? trim((string) $dados['numero']) : null,
            'valor_uber' => $valorUberFinal,
        ];
    }

    private function normalizarValorUber(mixed $valor): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }

        if (!is_string($valor)) {
            return null;
        }

        $limpo = trim(str_replace(['R$', ' '], '', $valor));
        if ($limpo === '') {
            return null;
        }

        if (str_contains($limpo, ',')) {
            $limpo = str_replace('.', '', $limpo);
            $limpo = str_replace(',', '.', $limpo);
        }

        return is_numeric($limpo) ? (float) $limpo : null;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param Entrega $entrega
     * @return JsonResponse
     */
    public function destroy(Entrega $entrega): JsonResponse
    {
        if ($entrega->pedido()->exists()) {
            return response()->json([
                'message' => 'Não é possível excluir esta entrega porque existe um pedido vinculado a ela.',
            ], 422);
        }

        $entrega->delete();

        return response()->json([
            'message' => 'Entrega excluída com sucesso!',
        ]);
    }
}
