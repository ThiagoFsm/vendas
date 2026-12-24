<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProdutoRequest;
use App\Models\Produto;
use App\Models\Sabor;
use App\Models\Tamanho;
use App\Models\TipoProduto;
use App\Services\CatalogoDependenciaService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProdutoController extends Controller
{
    public function __construct(
        private readonly CatalogoDependenciaService $catalogoDependenciaService
    ) {
    }
    /**
     * @param Request $request
     * @return View|JsonResponse
     */
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax() || $request->wantsJson()) {
            $produtos = Produto::with(['tipoProduto', 'sabor', 'tamanho'])
                ->withCount(['pedidos', 'prontaEntregas'])
                ->orderBy('id', 'desc')
                ->get();

            return response()->json($produtos);
        }

        return view('produtos.index');
    }

    /**
     * Retorna dependências para o formulário de cadastro/edição (tipos, sabores, tamanhos)
     *
     * @return JsonResponse
     */
    public function dependencias(): JsonResponse
    {
        return response()->json([
            'tipoProdutos' => TipoProduto::orderByDesc('ativo')->orderBy('descricao')->get(),
            'sabores' => Sabor::orderByDesc('ativo')->orderBy('descricao')->get(),
            'tamanhos' => Tamanho::orderByDesc('ativo')->orderBy('id')->get(),
        ]);
    }

    /**
     * @param ProdutoRequest $request
     * @return JsonResponse
     *
     * @throws Throwable
     */
    public function store(ProdutoRequest $request): JsonResponse
    {
        $dados = $request->validated();
        $todosTamanhos = (bool) ($dados['todos_tamanhos'] ?? false);
        unset($dados['ativar_dependencias'], $dados['todos_tamanhos']);

        if (!isset($dados['ativo'])) {
            $dados['ativo'] = true;
        }

        if ($todosTamanhos) {
            return $this->storeTodosTamanhos($dados);
        }

        $dependenciasInativas = $this->catalogoDependenciaService->listarDependenciasInativasPorIds(
            (int) $dados['tipo_produto_id'],
            (int) $dados['sabor_id'],
            (int) $dados['tamanho_id']
        );

        if ($dependenciasInativas !== []) {
            $lista = implode(', ', array_map(
                static fn (array $dep): string => "{$dep['rotulo']} ({$dep['descricao']})",
                $dependenciasInativas
            ));

            return response()->json([
                'message' => "Não é possível cadastrar o produto porque existem dependências inativas: {$lista}.",
            ], 422);
        }

        $produto = Produto::create($dados);
        $produto->load(['tipoProduto', 'sabor', 'tamanho']);

        return response()->json([
            'message' => 'Produto cadastrado com sucesso!',
            'produto' => $produto,
        ], 201);
    }

    /**
     * Cadastra o produto para todos os tamanhos ativos ainda não existentes para o tipo e sabor informados.
     *
     * @param array<string, mixed> $dados
     * @return JsonResponse
     *
     * @throws Throwable
     */
    private function storeTodosTamanhos(array $dados): JsonResponse
    {
        $tipoProdutoId = (int) $dados['tipo_produto_id'];
        $saborId = (int) $dados['sabor_id'];
        $ativo = (bool) ($dados['ativo'] ?? true);
        /** @var array<int|string, float|int|string> $valoresPorTamanho */
        $valoresPorTamanho = is_array($dados['valores_por_tamanho'] ?? null)
            ? $dados['valores_por_tamanho']
            : [];

        $tamanhosAtivos = Tamanho::where('ativo', true)->orderBy('id')->get();
        if ($tamanhosAtivos->isEmpty()) {
            return response()->json([
                'message' => 'Não há tamanhos ativos cadastrados para criar os produtos.',
            ], 422);
        }

        /** @var Tamanho $primeiroTamanho */
        $primeiroTamanho = $tamanhosAtivos->first();
        $dependenciasInativas = $this->catalogoDependenciaService->listarDependenciasInativasPorIds(
            $tipoProdutoId,
            $saborId,
            (int) $primeiroTamanho->id
        );

        if ($dependenciasInativas !== []) {
            $lista = implode(', ', array_map(
                static fn (array $dep): string => "{$dep['rotulo']} ({$dep['descricao']})",
                $dependenciasInativas
            ));

            return response()->json([
                'message' => "Não é possível cadastrar os produtos porque existem dependências inativas: {$lista}.",
            ], 422);
        }

        $tamanhosExistentesIds = Produto::query()
            ->where('tipo_produto_id', $tipoProdutoId)
            ->where('sabor_id', $saborId)
            ->pluck('tamanho_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $tamanhosParaCriar = $tamanhosAtivos->filter(
            static fn (Tamanho $tamanho): bool => !in_array((int) $tamanho->id, $tamanhosExistentesIds, true)
        )->values();

        if ($tamanhosParaCriar->isEmpty()) {
            return response()->json([
                'message' => 'Já existem produtos cadastrados para todos os tamanhos ativos com este tipo e sabor.',
            ], 422);
        }

        foreach ($tamanhosParaCriar as $tamanho) {
            if (!array_key_exists($tamanho->id, $valoresPorTamanho) && !array_key_exists((string) $tamanho->id, $valoresPorTamanho)) {
                return response()->json([
                    'message' => "Informe o valor para o tamanho {$tamanho->descricao}.",
                ], 422);
            }
        }

        $produtosCriados = DB::transaction(function () use ($tamanhosParaCriar, $tipoProdutoId, $saborId, $ativo, $valoresPorTamanho): array {
            $criados = [];
            foreach ($tamanhosParaCriar as $tamanho) {
                $valor = $valoresPorTamanho[$tamanho->id] ?? $valoresPorTamanho[(string) $tamanho->id];
                $produto = Produto::create([
                    'tipo_produto_id' => $tipoProdutoId,
                    'sabor_id' => $saborId,
                    'tamanho_id' => (int) $tamanho->id,
                    'valor_produto' => round((float) $valor, 2),
                    'ativo' => $ativo,
                ]);
                $produto->load(['tipoProduto', 'sabor', 'tamanho']);
                $criados[] = $produto;
            }

            return $criados;
        });

        $tamanhosIgnorados = $tamanhosAtivos
            ->filter(static fn (Tamanho $tamanho): bool => in_array((int) $tamanho->id, $tamanhosExistentesIds, true))
            ->pluck('descricao')
            ->all();

        $qtdCriados = count($produtosCriados);
        $mensagem = $qtdCriados === 1
            ? '1 produto cadastrado com sucesso!'
            : "{$qtdCriados} produtos cadastrados com sucesso!";

        if ($tamanhosIgnorados !== []) {
            $mensagem .= ' (Tamanhos já cadastrados ignorados: ' . implode(', ', $tamanhosIgnorados) . ').';
        }

        return response()->json([
            'message' => $mensagem,
            'produtos' => $produtosCriados,
        ], 201);
    }

    /**
     * @param Produto $produto
     * @return JsonResponse
     */
    public function show(Produto $produto): JsonResponse
    {
        return response()->json($produto->load(['tipoProduto', 'sabor', 'tamanho']));
    }

    /**
     * @param ProdutoRequest $request
     * @param Produto $produto
     * @return JsonResponse
     *
     * @throws Throwable
     */
    public function update(ProdutoRequest $request, Produto $produto): JsonResponse
    {
        $dados = $request->validated();
        $ativarDependencias = (bool) ($dados['ativar_dependencias'] ?? false);
        unset($dados['ativar_dependencias']);

        $alterouComposicao = (int) $dados['tipo_produto_id'] !== (int) $produto->tipo_produto_id
            || (int) $dados['sabor_id'] !== (int) $produto->sabor_id
            || (int) $dados['tamanho_id'] !== (int) $produto->tamanho_id;

        if ($alterouComposicao && ($produto->pedidos()->exists() || $produto->prontaEntregas()->exists())) {
            return response()->json([
                'message' => 'Não é possível alterar o tipo de produto, sabor ou tamanho porque este produto já possui pedidos ou itens à pronta entrega vinculados. Você ainda pode alterar o valor ou o status.',
            ], 422);
        }

        // Bloqueia trocar para uma nova dependência que esteja inativa.
        $dependenciasAlteradasInativas = [];

        if ((int) $dados['tipo_produto_id'] !== (int) $produto->tipo_produto_id) {
            $tipo = TipoProduto::find((int) $dados['tipo_produto_id']);
            if ($tipo && !$tipo->ativo) {
                $dependenciasAlteradasInativas[] = "Tipo de Produto ({$tipo->descricao})";
            }
        }

        if ((int) $dados['sabor_id'] !== (int) $produto->sabor_id) {
            $sabor = Sabor::find((int) $dados['sabor_id']);
            if ($sabor && !$sabor->ativo) {
                $dependenciasAlteradasInativas[] = "Sabor ({$sabor->descricao})";
            }
        }

        if ((int) $dados['tamanho_id'] !== (int) $produto->tamanho_id) {
            $tamanho = Tamanho::find((int) $dados['tamanho_id']);
            if ($tamanho && !$tamanho->ativo) {
                $dependenciasAlteradasInativas[] = "Tamanho ({$tamanho->descricao})";
            }
        }

        if ($dependenciasAlteradasInativas !== []) {
            $lista = implode(', ', $dependenciasAlteradasInativas);

            return response()->json([
                'message' => "Não é possível vincular dependências inativas ao produto: {$lista}.",
            ], 422);
        }

        $ativoFinal = array_key_exists('ativo', $dados) ? (bool) $dados['ativo'] : (bool) $produto->ativo;

        $dependenciasInativas = [];
        if ($ativoFinal) {
            $dependenciasInativas = $this->catalogoDependenciaService->listarDependenciasInativasPorIds(
                (int) $dados['tipo_produto_id'],
                (int) $dados['sabor_id'],
                (int) $dados['tamanho_id']
            );

            if ($dependenciasInativas !== [] && !$ativarDependencias) {
                return response()->json([
                    'message' => 'Este produto possui dependências inativas. Deseja ativá-las também?',
                    'requer_ativacao_dependencias' => true,
                    'dependencias_inativas' => $dependenciasInativas,
                ], 422);
            }
        }

        $dependenciasAtivadas = ['tipo_produtos' => 0, 'sabores' => 0, 'tamanhos' => 0];

        DB::transaction(function () use ($produto, $dados, $dependenciasInativas, &$dependenciasAtivadas): void {
            if ($dependenciasInativas !== []) {
                $dependenciasAtivadas = $this->catalogoDependenciaService->ativarDependencias($dependenciasInativas);
            }

            $produto->update($dados);
        });

        $produto->load(['tipoProduto', 'sabor', 'tamanho'])->loadCount(['pedidos', 'prontaEntregas']);

        $resumoDependencias = $this->catalogoDependenciaService->formatarResumoAtivacao($dependenciasAtivadas);
        $mensagem = $resumoDependencias !== ''
            ? "Produto atualizado com sucesso! Também foram ativados: {$resumoDependencias}."
            : 'Produto atualizado com sucesso!';

        return response()->json([
            'message' => $mensagem,
            'produto' => $produto,
            'dependencias_ativadas' => $dependenciasAtivadas,
        ]);
    }

    /**
     * Alterna o status ativo/inativo do produto.
     * - Desativar: sem cascata.
     * - Ativar: verifica se tipo, sabor e tamanho estão ativos e exige confirmação para ativá-los.
     *
     * @param Request $request
     * @param Produto $produto
     * @return JsonResponse
     *
     * @throws Throwable
     */
    public function toggleAtivo(Request $request, Produto $produto): JsonResponse
    {
        $ativando = !$produto->ativo;
        $ativarDependencias = $request->boolean('ativar_dependencias');
        $dependenciasInativas = [];

        if ($ativando) {
            $dependenciasInativas = $this->catalogoDependenciaService->listarDependenciasInativasPorIds(
                (int) $produto->tipo_produto_id,
                (int) $produto->sabor_id,
                (int) $produto->tamanho_id
            );

            if ($dependenciasInativas !== [] && !$ativarDependencias) {
                return response()->json([
                    'message' => 'Este produto possui dependências inativas. Deseja ativá-las também?',
                    'requer_ativacao_dependencias' => true,
                    'dependencias_inativas' => $dependenciasInativas,
                ], 422);
            }
        }

        $dependenciasAtivadas = ['tipo_produtos' => 0, 'sabores' => 0, 'tamanhos' => 0];

        DB::transaction(function () use ($produto, $ativando, $dependenciasInativas, &$dependenciasAtivadas): void {
            if ($ativando && $dependenciasInativas !== []) {
                $dependenciasAtivadas = $this->catalogoDependenciaService->ativarDependencias($dependenciasInativas);
            }

            $produto->ativo = $ativando;
            $produto->save();
        });

        $produto->load(['tipoProduto', 'sabor', 'tamanho']);

        $status = $produto->ativo ? 'ativado' : 'desativado';
        $resumoDependencias = $this->catalogoDependenciaService->formatarResumoAtivacao($dependenciasAtivadas);
        $mensagem = $resumoDependencias !== ''
            ? "Produto {$status} com sucesso! Também foram ativados: {$resumoDependencias}."
            : "Produto {$status} com sucesso!";

        return response()->json([
            'message' => $mensagem,
            'ativo'   => $produto->ativo,
            'produto' => $produto,
            'dependencias_ativadas' => $dependenciasAtivadas,
        ]);
    }

    /**
     * Exclui o produto ou o inativa caso já esteja vinculado a pedidos ou itens à pronta entrega
     *
     * @param Produto $produto
     * @return JsonResponse
     */
    public function destroy(Produto $produto): JsonResponse
    {
        $possuiPedidos = $produto->pedidos()->exists();
        $possuiProntaEntrega = $produto->prontaEntregas()->exists();

        // Se possui vínculos em pedidos ou pronta entrega, desativa para manter integridade referencial
        if ($possuiPedidos || $possuiProntaEntrega) {
            $produto->ativo = false;
            $produto->save();

            $mensagem = match (true) {
                $possuiPedidos && $possuiProntaEntrega => 'O produto possui pedidos e itens à pronta entrega vinculados e foi desativado em vez de excluído.',
                $possuiPedidos => 'O produto possui pedidos vinculados e foi desativado em vez de excluído.',
                default => 'O produto possui itens à pronta entrega vinculados e foi desativado em vez de excluído.',
            };

            return response()->json([
                'message' => $mensagem,
                'action'  => 'deactivated',
            ]);
        }

        $produto->delete();

        return response()->json([
            'message' => 'Produto excluído com sucesso!',
            'action'  => 'deleted',
        ]);
    }
}
