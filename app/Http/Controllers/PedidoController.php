<?php

namespace App\Http\Controllers;

use App\Http\Requests\PedidosRequest;
use App\Models\Cliente;
use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\Retirada;
use App\Models\Vendedor;
use App\Services\PedidoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class PedidoController extends Controller
{
    protected PedidoService $pedidoService;
    public function __construct(PedidoService $pedidoService)
    {
        $this->pedidoService = $pedidoService;
    }

    /**
     * @param Request $request
     * @return Factory|\Illuminate\Contracts\View\View|View|JsonResponse
     */
    public function index(Request $request)
    {
        if ($request->ajax() || $request->wantsJson()) {
            $pedidos = $this->pedidoService->gerenciarDadosListagem();

            return response()->json($pedidos);
        }

        $vendedores = Vendedor::orderBy('nome')->get(['id', 'nome']);

        return view('pedidos.index', compact('vendedores'));
    }

    /**
     * Exporta os pedidos (respeitando os filtros da tela) em PDF para conferência geral.
     */
    public function exportarPdf(Request $request): Response
    {
        $filtros = $request->only(['termo', 'vendedor_id', 'status', 'producao']);
        $pedidos = $this->pedidoService->gerenciarDadosExportacaoPdf($filtros);

        $filtrosAplicados = [];
        $statusFiltro = (string) ($filtros['status'] ?? 'ativo');
        $filtrosAplicados[] = match ($statusFiltro) {
            'inativo' => 'Status: Inativos',
            'todos' => 'Status: Todos',
            default => 'Status: Ativos',
        };
        if (!empty($filtros['vendedor_id'])) {
            $vendedorFiltro = Vendedor::find((int) $filtros['vendedor_id']);
            if ($vendedorFiltro) {
                $filtrosAplicados[] = "Vendedor: {$vendedorFiltro->nome}";
            }
        }
        if (!empty($filtros['producao'])) {
            $filtrosAplicados[] = match ((string) $filtros['producao']) {
                'feito' => 'Produção: Feito',
                'a_fazer' => 'Produção: À fazer',
                'pronta_entrega' => 'Produção: Com Pronta Entrega',
                default => '',
            };
        }
        if (!empty($filtros['termo'])) {
            $filtrosAplicados[] = 'Busca: "' . trim((string) $filtros['termo']) . '"';
        }
        $filtrosTexto = implode(' • ', array_filter($filtrosAplicados));

        $linhas = [];
        $resumo = [
            'total_pedidos' => $pedidos->count(),
            'total_qtd' => 0,
            'total_valor' => 0.0,
            'total_pago' => 0.0,
            'total_restante' => 0.0,
            'prontos' => 0,
            'em_preparo' => 0,
            'pendentes' => 0,
            'entregas' => 0,
            'retiradas' => 0,
        ];

        foreach ($pedidos as $pedido) {
            $valorTotal = round((float) $pedido->valor_total, 2);
            $valorAntecipado = round((float) ($pedido->valor_antecipado ?? 0), 2);
            $valorRestante = round((float) ($pedido->valor_restante ?? 0), 2);
            $troco = max(0.0, round($valorAntecipado - $valorTotal, 2));

            $resumo['total_qtd'] += (int) $pedido->quantidade_itens;
            $resumo['total_valor'] = round($resumo['total_valor'] + $valorTotal, 2);
            $resumo['total_pago'] = round($resumo['total_pago'] + $valorAntecipado, 2);
            $resumo['total_restante'] = round($resumo['total_restante'] + $valorRestante, 2);

            $entregaRetirada = $pedido->entrega_retirada;
            $isRetirada = $entregaRetirada instanceof Retirada;
            $isEntrega = $entregaRetirada instanceof Entrega;
            $isEntregador = $isEntrega && !empty($entregaRetirada->entregador_id);
            $isUber = $isEntrega && !$isEntregador;

            if ($isRetirada) {
                $resumo['retiradas']++;
            } elseif ($isEntrega) {
                $resumo['entregas']++;
            }

            // Status de produção
            $qtdItensTotal = $pedido->produtos->count();
            $qtdItensProduzidos = $pedido->produtos->filter(
                static fn ($p): bool => (bool) ($p->pivot->produzido ?? false)
            )->count();

            if (!$pedido->ativo) {
                $statusProducao = 'Inativo';
                $producaoClasse = 'pill-neutral';
            } elseif ($pedido->produzido || ($qtdItensTotal > 0 && $qtdItensProduzidos === $qtdItensTotal)) {
                $statusProducao = '✓ Pronto';
                $producaoClasse = 'pill-success';
                $resumo['prontos']++;
            } elseif ($qtdItensProduzidos > 0) {
                $statusProducao = '• Em Preparo';
                $producaoClasse = 'pill-warning';
                $resumo['em_preparo']++;
            } else {
                $statusProducao = '! Pendente';
                $producaoClasse = 'pill-danger';
                $resumo['pendentes']++;
            }

            // Status de pagamento
            if ($pedido->pago && $troco > 0) {
                $textoPagamento = 'Pago (Troco: R$ ' . number_format($troco, 2, ',', '.') . ')';
                $pagamentoClasse = 'pill-success';
            } elseif ($pedido->pago) {
                $textoPagamento = 'Pago';
                $pagamentoClasse = 'pill-success';
            } elseif ($valorAntecipado > 0) {
                $textoPagamento = 'Parcial (Resta: R$ ' . number_format($valorRestante, 2, ',', '.') . ')';
                $pagamentoClasse = 'pill-warning';
            } else {
                $textoPagamento = 'Pendente (Sem sinal)';
                $pagamentoClasse = 'pill-danger';
            }

            // Lista estruturada de itens do pedido (+ taxa do Uber quando houver)
            $itensLista = [];
            foreach ($pedido->produtos as $produto) {
                $pivot = $produto->getAttribute('pivot');
                $qtd = (int) ($pivot->quantidade ?? 1);
                $valorUnitario = isset($pivot->valor_unitario)
                    ? (float) $pivot->valor_unitario
                    : (float) ($produto->valor_produto ?? 0);
                $subtotal = round($qtd * $valorUnitario, 2);

                $partesNome = array_filter([
                    $produto->tipoProduto->descricao ?? null,
                    $produto->sabor->descricao ?? null,
                    $produto->tamanho->descricao ?? null,
                ]);
                $nomeProduto = $partesNome !== [] ? implode(' - ', $partesNome) : 'Produto';

                $itensLista[] = [
                    'qtd' => "{$qtd}x",
                    'descricao' => $nomeProduto,
                    'pronta_entrega' => !empty($pivot->pronta_entrega),
                    'produzido' => !empty($pivot->produzido),
                    'subtotal' => 'R$ ' . number_format($subtotal, 2, ',', '.'),
                ];
            }

            if ($entregaRetirada instanceof Entrega && $isUber && $entregaRetirada->valor_uber !== null && (float) $entregaRetirada->valor_uber > 0) {
                $itensLista[] = [
                    'qtd' => '1x',
                    'descricao' => 'Taxa de Entrega (Uber)',
                    'pronta_entrega' => false,
                    'produzido' => false,
                    'subtotal' => 'R$ ' . number_format((float) $entregaRetirada->valor_uber, 2, ',', '.'),
                ];
            }

            // Modalidade, endereço e origem
            $modalidadeTexto = 'Não informado';
            $modalidadeClasse = 'pill-neutral';
            $realizadaTexto = null;
            $labelOrigem = 'Saindo de';
            $saindoDe = 'Não informado';
            $enderecoTexto = null;

            if ($entregaRetirada instanceof Retirada) {
                $modalidadeTexto = 'Retirada no Local';
                $modalidadeClasse = 'pill-info';
                $realizadaTexto = $entregaRetirada->realizada ? '✓ Retirado' : null;
                $labelOrigem = 'Local de Retirada';
                $saindoDe = $entregaRetirada->bairro ?: 'Não informado';
            } elseif ($entregaRetirada instanceof Entrega && $isUber) {
                $modalidadeTexto = 'Entrega (Uber)';
                $modalidadeClasse = 'pill-dark';
                $realizadaTexto = $entregaRetirada->realizada ? '✓ Entregue' : null;
                $saindoDe = $entregaRetirada->origem ?: 'Não informado';
                $partesEnd = [];
                if ($entregaRetirada->rua) {
                    $partesEnd[] = $entregaRetirada->rua . ($entregaRetirada->numero ? ', ' . $entregaRetirada->numero : '');
                }
                if ($entregaRetirada->bairro) {
                    $partesEnd[] = $entregaRetirada->bairro->descricao;
                }
                $enderecoTexto = $partesEnd !== [] ? implode(' - ', $partesEnd) : 'Não informado';
            } elseif ($entregaRetirada instanceof Entrega && $isEntregador) {
                $nomeEntregador = $entregaRetirada->entregador?->nome;
                $modalidadeTexto = 'Entrega (' . ($nomeEntregador ?: 'Entregador') . ')';
                $modalidadeClasse = 'pill-primary';
                $realizadaTexto = $entregaRetirada->realizada ? '✓ Entregue' : null;
                $saindoDe = $entregaRetirada->origem ?: 'Não informado';
                $partesEnd = [];
                if ($entregaRetirada->rua) {
                    $partesEnd[] = $entregaRetirada->rua . ($entregaRetirada->numero ? ', ' . $entregaRetirada->numero : '');
                }
                if ($entregaRetirada->bairro) {
                    $partesEnd[] = $entregaRetirada->bairro->descricao;
                }
                $enderecoTexto = $partesEnd !== [] ? implode(' - ', $partesEnd) : 'Não informado';
            }

            // Data / Período / Hora
            $agendamentoPartes = [];
            if ($entregaRetirada instanceof Entrega || $entregaRetirada instanceof Retirada) {
                if (!empty($entregaRetirada->data)) {
                    $partesData = explode('-', explode('T', (string) $entregaRetirada->data)[0]);
                    if (count($partesData) === 3) {
                        $agendamentoPartes[] = "{$partesData[2]}/{$partesData[1]}/{$partesData[0]}";
                    }
                }
                if (!empty($entregaRetirada->periodo)) {
                    $agendamentoPartes[] = $entregaRetirada->periodo;
                }
                if (!empty($entregaRetirada->horas)) {
                    $agendamentoPartes[] = substr((string) $entregaRetirada->horas, 0, 5);
                }
            }

            $clienteRel = $pedido->getRelationValue('cliente');
            $vendedorRel = $clienteRel instanceof Cliente ? $clienteRel->getRelationValue('vendedor') : null;

            $linhas[] = [
                'id' => $pedido->id,
                'ativo' => (bool) $pedido->ativo,
                'cliente' => $clienteRel instanceof Cliente ? $clienteRel->nome : '-',
                'vendedor' => $vendedorRel instanceof Vendedor ? $vendedorRel->nome : '-',
                'quantidade_itens' => (int) $pedido->quantidade_itens,
                'valor_total' => 'R$ ' . number_format($valorTotal, 2, ',', '.'),
                'valor_pago' => 'R$ ' . number_format($valorAntecipado, 2, ',', '.'),
                'valor_restante' => $valorRestante > 0 ? 'R$ ' . number_format($valorRestante, 2, ',', '.') : null,
                'troco' => $troco > 0 ? 'R$ ' . number_format($troco, 2, ',', '.') : null,
                'pagamento' => $textoPagamento,
                'pagamento_classe' => $pagamentoClasse,
                'producao' => $statusProducao,
                'producao_classe' => $producaoClasse,
                'modalidade' => $modalidadeTexto,
                'modalidade_classe' => $modalidadeClasse,
                'realizada_texto' => $realizadaTexto,
                'itens' => $itensLista,
                'label_origem' => $labelOrigem,
                'saindo_de' => $saindoDe,
                'endereco' => $enderecoTexto,
                'agendamento' => implode(' • ', $agendamentoPartes),
            ];
        }

        $pdf = Pdf::loadView('pedidos.pdf', [
            'linhas' => $linhas,
            'resumo' => $resumo,
            'filtrosTexto' => $filtrosTexto,
            'geradoEm' => now()->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait');

        $nomeArquivo = 'pedidos-' . now()->format('Y-m-d_H-i') . '.pdf';

        return $pdf->download($nomeArquivo);
    }

    /**
     * @param Pedido $pedido
     * @return JsonResponse
     */
    public function show(Pedido $pedido): JsonResponse
    {
        $pedidoFormatado = $this->pedidoService->gerenciarModalListagem($pedido);

        return response()->json($pedidoFormatado);
    }

    /**
     * @param $cliente_id
     * @return JsonResponse
     */
    public function dependencias($cliente_id = null): JsonResponse
    {
        $dependencias = $this->pedidoService->gerenciarDependencias($cliente_id);

        return response()->json($dependencias);
    }

    /**
     * @param int|string|null $cliente_id
     * @return Factory|\Illuminate\Contracts\View\View|View|RedirectResponse
     */
    public function create($cliente_id = null)
    {
        $clienteValido = false;

        if (!is_null($cliente_id)) {
            $clienteValido = Cliente::where('id', $cliente_id)->exists();
        } else {
            $clientePendente = session('cliente_pendente_pedido');
            $clienteValido = is_array($clientePendente)
                && !empty($clientePendente['nome'])
                && !empty($clientePendente['vendedor_id']);
        }

        if (!$clienteValido) {
            return redirect()
                ->route('vendas.clientes.create')
                ->withErrors(['cliente' => 'Cadastre um cliente antes de criar um pedido.']);
        }

        return view('pedidos.create', [
            'clienteId' => $cliente_id,
            'pedidoId' => null,
        ]);
    }

    /**
     * @param int|string $pedidoId
     * @return Factory|\Illuminate\Contracts\View\View|View|RedirectResponse
     */
    public function edit($pedidoId)
    {
        $pedido = Pedido::with('entrega_retirada')->findOrFail($pedidoId);

        if (empty($pedido->cliente_id)) {
            return redirect()
                ->route('vendas.pedidos.index')
                ->withErrors(['cliente' => 'Este pedido não possui cliente vinculado e não pode ser editado.']);
        }

        if (!$pedido->ativo) {
            return redirect()
                ->route('vendas.pedidos.index')
                ->withErrors(['pedido' => 'Não é possível editar um pedido inativo. Ative o pedido primeiro.']);
        }

        if ($this->pedidoService->pedidoEntregaRetiradaRealizada($pedido)) {
            $acao = $pedido->entrega_retirada instanceof Retirada ? 'retirado' : 'entregue';

            return redirect()
                ->route('vendas.pedidos.index')
                ->withErrors(['pedido' => "Não é possível editar um pedido que já foi {$acao}."]);
        }

        return view('pedidos.create', [
            'pedidoId' => $pedido->id,
            'clienteId' => $pedido->cliente_id,
        ]);
    }

    /**
     * @param PedidosRequest $request
     * @param int|string|null $pedidoId
     * @return JsonResponse
     * @throws Throwable
     */
    public function store(PedidosRequest $request, $pedidoId = null): JsonResponse
    {
        $dados = $request->validated();
        $pedidoId = $pedidoId ?? ($dados['pedidoId'] ?? null);
        $isUpdate = (bool) $pedidoId;

        $tipoEntregaRetirada = $dados['tipo_entrega_retirada'] ?? null;
        $dadosEntregaRetirada = $dados['entrega_retirada'] ?? null;

        try {
            $produtos = $this->pedidoService->prepararProdutosSalvar($dados['pedido'] ?? [], $isUpdate ? $pedidoId : null);
            $pedidoPreparado = $this->pedidoService->prepararPedidoSalvar($dados, $produtos) ?? [];

            if ($isUpdate) {
                $pedido = $this->pedidoService->atualizarPedido(
                    $pedidoId,
                    $pedidoPreparado,
                    $dadosEntregaRetirada,
                    $tipoEntregaRetirada,
                    $produtos,
                    is_array($dados['cliente'] ?? null) ? $dados['cliente'] : null
                );
            } else {
                $dadosCliente = $dados['cliente'] ?? session('cliente_pendente_pedido');
                $pedido = $this->pedidoService->salvarPedido(
                    $pedidoPreparado,
                    $dadosEntregaRetirada,
                    $tipoEntregaRetirada,
                    $produtos,
                    is_array($dadosCliente) ? $dadosCliente : null
                );
                session()->forget('cliente_pendente_pedido');
            }
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        $mensagem = $isUpdate
            ? 'Pedido atualizado com sucesso!'
            : 'Pedido criado com sucesso!';

        session()->flash('success', $mensagem);

        return response()->json([
            'message' => $mensagem,
            'pedido' => $pedido,
            'redirect' => route('vendas.pedidos.index'),
        ]);
    }

    /**
     * @param Request $request
     * @param Pedido|null $pedido
     * @return JsonResponse
     */
    public function destroy(Request $request, ?Pedido $pedido = null): JsonResponse
    {
        $pedidoModel = ($pedido && $pedido->exists)
            ? $pedido
            : Pedido::findOrFail($request->input('pedidoId') ?? $request->route('pedido') ?? $request->route('pedido_id'));

        try {
            $resultado = $this->pedidoService->excluirPedido($pedidoModel);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        if ($resultado === 'inativado') {
            return response()->json([
                'action' => 'deactivated',
                'message' => 'O pedido possuía itens já produzidos e foi inativado em vez de excluído. Os itens produzidos foram enviados para a Pronta Entrega.',
            ]);
        }

        return response()->json([
            'action' => 'deleted',
            'message' => 'Pedido excluído com sucesso!'
        ]);
    }

    public function pagar(Pedido $pedido): JsonResponse
    {
        try {
            $pedidoPago = $this->pedidoService->marcarPedidoComoPago($pedido);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 422);
        }

        return response()->json([
            'message' => $pedidoPago ? 'Pedido pago com sucesso!' : 'O pedido já está pago.'
        ]);
    }

    public function produzir(Pedido $pedido): JsonResponse
    {
        try {
            $pedidoProduzido = $this->pedidoService->marcarPedidoComoProduzido($pedido);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 422);
        }

        return response()->json([
            'message' => $pedidoProduzido ? 'Pedido marcado como feito com sucesso!' : 'O pedido já está concluído.'
        ]);
    }

    public function entregarRetirar(Pedido $pedido): JsonResponse
    {
        try {
            $realizado = $this->pedidoService->marcarEntregaRetiradaComoRealizada($pedido);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 422);
        }

        $pedido->loadMissing('entrega_retirada');
        $isRetirada = $pedido->entrega_retirada instanceof Retirada;

        $mensagem = $realizado
            ? ($isRetirada ? 'Pedido marcado como retirado com sucesso!' : 'Pedido marcado como entregue com sucesso!')
            : ($isRetirada ? 'O pedido já foi retirado.' : 'O pedido já foi entregue.');

        return response()->json([
            'message' => $mensagem
        ]);
    }

    public function inativar(Pedido $pedido): JsonResponse
    {
        try {
            $inativado = $this->pedidoService->inativarPedido($pedido);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'message' => $inativado ? 'Pedido inativado com sucesso!' : 'O pedido já está inativo.',
            'redirect' => route('vendas.pedidos.index'),
        ]);
    }

    public function ativar(Pedido $pedido): JsonResponse
    {
        $ativado = $this->pedidoService->ativarPedido($pedido);

        return response()->json([
            'message' => $ativado ? 'Pedido ativado com sucesso!' : 'O pedido já está ativo.',
        ]);
    }

    public function cancelarCriacao(): JsonResponse
    {
        session()->forget('cliente_pendente_pedido');

        return response()->json([
            'message' => 'Cadastro de pedido cancelado.',
            'redirect' => route('vendas.pedidos.index'),
        ]);
    }
}
