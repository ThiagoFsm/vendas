<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaborRequest;
use App\Models\Produto;
use App\Models\Sabor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaborController extends Controller
{
    /**
     * @param Request $request
     * @return View|JsonResponse
     */
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax() || $request->wantsJson()) {
            $sabores = Sabor::withCount('produtos')
                ->orderBy('id', 'desc')
                ->get();

            return response()->json($sabores);
        }

        return view('sabores.index');
    }

    /**
     * @param SaborRequest $request
     * @return JsonResponse
     */
    public function store(SaborRequest $request): JsonResponse
    {
        $dados = $request->validated();
        if (!isset($dados['ativo'])) {
            $dados['ativo'] = true;
        }

        $sabor = Sabor::create($dados);
        $sabor->loadCount('produtos');

        return response()->json([
            'message' => 'Sabor cadastrado com sucesso!',
            'sabor'   => $sabor,
        ], 201);
    }

    /**
     * @param Sabor $sabor
     * @return JsonResponse
     */
    public function show(Sabor $sabor): JsonResponse
    {
        return response()->json($sabor->loadCount('produtos'));
    }

    /**
     * @param SaborRequest $request
     * @param Sabor $sabor
     * @return JsonResponse
     */
    public function update(SaborRequest $request, Sabor $sabor): JsonResponse
    {
        $dados = $request->validated();
        $produtosInativados = 0;

        DB::transaction(function () use ($sabor, $dados, &$produtosInativados): void {
            $sabor->update($dados);

            if (!$sabor->ativo) {
                $produtosInativados = Produto::query()
                    ->where('sabor_id', $sabor->id)
                    ->where('ativo', true)
                    ->update(['ativo' => false]);
            }
        });

        $sabor->loadCount('produtos');

        $mensagem = $produtosInativados > 0
            ? "Sabor atualizado com sucesso! Também foram desativados {$produtosInativados} produto(s) vinculado(s)."
            : 'Sabor atualizado com sucesso!';

        return response()->json([
            'message' => $mensagem,
            'sabor'   => $sabor,
        ]);
    }

    /**
     * Alterna o status ativo/inativo do sabor (inativar desativa em cascata os produtos vinculados).
     *
     * @param Sabor $sabor
     * @return JsonResponse
     */
    public function toggleAtivo(Sabor $sabor): JsonResponse
    {
        $produtosInativados = 0;

        DB::transaction(function () use ($sabor, &$produtosInativados): void {
            $sabor->ativo = !$sabor->ativo;
            $sabor->save();

            if (!$sabor->ativo) {
                $produtosInativados = Produto::query()
                    ->where('sabor_id', $sabor->id)
                    ->where('ativo', true)
                    ->update(['ativo' => false]);
            }
        });

        $status = $sabor->ativo ? 'ativado' : 'desativado';
        $mensagem = $produtosInativados > 0
            ? "Sabor {$status} com sucesso! Também foram desativados {$produtosInativados} produto(s) vinculado(s)."
            : "Sabor {$status} com sucesso!";

        return response()->json([
            'message' => $mensagem,
            'ativo'   => $sabor->ativo,
        ]);
    }

    /**
     * Exclui o sabor ou o inativa (e seus produtos vinculados) caso já possua produtos cadastrados.
     *
     * @param Sabor $sabor
     * @return JsonResponse
     */
    public function destroy(Sabor $sabor): JsonResponse
    {
        if ($sabor->produtos()->exists()) {
            $produtosInativados = 0;

            DB::transaction(function () use ($sabor, &$produtosInativados): void {
                $sabor->ativo = false;
                $sabor->save();

                $produtosInativados = Produto::query()
                    ->where('sabor_id', $sabor->id)
                    ->where('ativo', true)
                    ->update(['ativo' => false]);
            });

            $mensagem = $produtosInativados > 0
                ? "O sabor possui produtos vinculados e foi desativado em vez de excluído ({$produtosInativados} produto(s) vinculado(s) também foram desativados; pedidos já criados permanecem inalterados)."
                : 'O sabor possui produtos vinculados e foi desativado em vez de excluído (pedidos já criados permanecem inalterados).';

            return response()->json([
                'message' => $mensagem,
                'action'  => 'deactivated',
            ]);
        }

        $sabor->delete();

        return response()->json([
            'message' => 'Sabor excluído com sucesso!',
            'action'  => 'deleted',
        ]);
    }
}
