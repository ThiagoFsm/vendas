<?php

namespace App\Http\Controllers;

use App\Http\Requests\PedidosRequest;
use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Retirada;
use App\Models\Vendedor;
use App\Services\PedidoService;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
                    $produtos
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
     * @param PedidosRequest $request
     * @param Pedido|null $pedido
     * @return JsonResponse
     * @throws Throwable
     */
    public function update(PedidosRequest $request, ?Pedido $pedido = null): JsonResponse
    {
        $id = $pedido ? $pedido->id : $request->input('pedidoId');
        return $this->store($request, $id);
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
        if (!$pedido->ativo) {
            return response()->json([
                'message' => 'Não é possível marcar como pago um pedido inativo. Ative o pedido primeiro.'
            ], 422);
        }

        $pedidoPago = $this->pedidoService->marcarPedidoComoPago($pedido);

        return response()->json([
            'message' => $pedidoPago ? 'Pedido pago com sucesso!' : 'O pedido já está pago.'
        ]);
    }

    public function produzir(Pedido $pedido): JsonResponse
    {
        if (!$pedido->ativo) {
            return response()->json([
                'message' => 'Não é possível marcar como feito um pedido inativo. Ative o pedido primeiro.'
            ], 422);
        }

        $pedidoProduzido = $this->pedidoService->marcarPedidoComoProduzido($pedido);

        return response()->json([
            'message' => $pedidoProduzido ? 'Pedido marcado como feito com sucesso!' : 'O pedido já está concluído.'
        ]);
    }

    public function entregarRetirar(Pedido $pedido): JsonResponse
    {
        if (!$pedido->ativo) {
            return response()->json([
                'message' => 'Não é possível concluir entrega ou retirada de um pedido inativo. Ative o pedido primeiro.'
            ], 422);
        }

        $pedido->load(['entrega_retirada', 'produtos']);

        if (!$pedido->entrega_retirada) {
            return response()->json([
                'message' => 'Este pedido não possui entrega ou retirada vinculada.'
            ], 422);
        }

        $isRetirada = $pedido->entrega_retirada instanceof Retirada;
        $todosItensProduzidos = $pedido->produtos->isNotEmpty()
            ? $pedido->produtos->every(fn ($produto): bool => (bool) ($produto->pivot->produzido ?? false))
            : (bool) $pedido->produzido;

        if (!$pedido->produzido || !$todosItensProduzidos) {
            $acao = $isRetirada ? 'marcar como retirado' : 'marcar como entregue';

            return response()->json([
                'message' => "Não é possível {$acao}: todos os itens do pedido precisam estar produzidos primeiro."
            ], 422);
        }

        $realizado = $this->pedidoService->marcarEntregaRetiradaComoRealizada($pedido);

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
