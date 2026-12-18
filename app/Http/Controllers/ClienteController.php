<?php

namespace App\Http\Controllers;

use App\Models\Vendedor;
use App\Services\ClienteService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ClienteController extends Controller
{
    public function __construct(
        private readonly ClienteService $clienteService
    ) {
    }

    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json($this->clienteService->listarClientesPedidos());
        }

        $vendedores = Vendedor::orderBy('nome')->get(['id', 'nome']);

        return view('clientes.index', compact('vendedores'));
    }

    public function create(): View
    {
        session()->forget('cliente_pendente_pedido');
        $dependencias = $this->clienteService->gerenciarDependencias();

        return view('clientes.create', compact('dependencias'));
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'nome' => 'required|string|max:255',
            'vendedor_id' => 'required|integer|exists:vendedores,id',
        ], [
            'nome.required' => 'Informe o nome do cliente.',
            'nome.max' => 'O nome do cliente não pode ultrapassar 255 caracteres.',
            'vendedor_id.required' => 'Selecione o vendedor responsável.',
            'vendedor_id.exists' => 'O vendedor selecionado não foi encontrado.',
        ]);

        $vendedor = Vendedor::findOrFail($dados['vendedor_id']);

        session()->put('cliente_pendente_pedido', [
            'id' => null,
            'nome' => trim($dados['nome']),
            'vendedor_id' => (int) $vendedor->id,
            'vendedor' => [
                'id' => (int) $vendedor->id,
                'nome' => $vendedor->nome,
            ],
        ]);

        return redirect()->route('vendas.pedidos.create');
    }
}
