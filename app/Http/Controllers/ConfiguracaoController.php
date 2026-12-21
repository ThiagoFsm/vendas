<?php

namespace App\Http\Controllers;

use App\Models\Bairro;
use App\Models\Produto;
use App\Models\Sabor;
use App\Models\Tamanho;
use App\Models\TipoProduto;
use App\Services\CatalogoDependenciaService;
use Database\Seeders\BairrosSeeder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ConfiguracaoController extends Controller
{
    public function __construct(
        private readonly CatalogoDependenciaService $catalogoDependenciaService
    ) {
    }
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json($this->carregarDadosCatalogo());
        }

        return view('configuracoes.index');
    }

    /**
     * Salva alterações em lote de status (ativo/inativo) e valores do catálogo.
     *
     * Regras:
     * - Ativar TipoProduto: ativa todos os produtos, sabores e tamanhos vinculados a ele
     *   (exceto quando marcado apenas como dependência de um produto específico).
     * - Desativar TipoProduto: desativa todos os produtos, sabores e tamanhos vinculados a ele,
     *   preservando sabores/tamanhos compartilhados com outro TipoProduto que continue ativo.
     * - Desativar Sabor ou Tamanho: desativa em cascata os produtos vinculados a eles
     *   (sem afetar pedidos já criados).
     * - Desativar Produto: sem cascata.
     * - Ativar Produto: verifica se tipo, sabor e tamanho estão ativos; se houver inativos,
     *   exige confirmação e ativa essas dependências em cascata.
     *
     * @throws Throwable
     */
    public function salvar(Request $request): JsonResponse
    {
        $produtosEntrada = $request->input('produtos');
        if (is_array($produtosEntrada)) {
            foreach ($produtosEntrada as $idx => $item) {
                if (is_array($item) && array_key_exists('valor_produto', $item) && $item['valor_produto'] !== null && $item['valor_produto'] !== '') {
                    $valorNormalizado = $this->normalizarValorMonetario($item['valor_produto']);
                    if ($valorNormalizado !== null) {
                        $produtosEntrada[$idx]['valor_produto'] = $valorNormalizado;
                    }
                }
            }
            $request->merge(['produtos' => $produtosEntrada]);
        }

        $dados = $request->validate([
            'tipoProdutos' => 'sometimes|array',
            'tipoProdutos.*.id' => 'required|integer|exists:tipo_produtos,id',
            'tipoProdutos.*.ativo' => 'required|boolean',

            'sabores' => 'sometimes|array',
            'sabores.*.id' => 'required|integer|exists:sabores,id',
            'sabores.*.ativo' => 'required|boolean',

            'tamanhos' => 'sometimes|array',
            'tamanhos.*.id' => 'required|integer|exists:tamanhos,id',
            'tamanhos.*.ativo' => 'required|boolean',

            'produtos' => 'sometimes|array',
            'produtos.*.id' => 'required|integer|exists:produtos,id',
            'produtos.*.ativo' => 'sometimes|boolean',
            'produtos.*.valor_produto' => 'sometimes|nullable|numeric|min:0|max:999999.99',

            'ativar_dependencias' => 'sometimes|boolean',
            'tipos_sem_cascata' => 'sometimes|array',
            'tipos_sem_cascata.*' => 'integer|exists:tipo_produtos,id',
        ], [
            'produtos.*.valor_produto.numeric' => 'Informe um valor numérico válido para o produto.',
            'produtos.*.valor_produto.min' => 'O valor do produto não pode ser negativo.',
            'produtos.*.valor_produto.max' => 'O valor do produto não pode ultrapassar R$ 999.999,99.',
        ]);

        $ativarDependencias = (bool) ($dados['ativar_dependencias'] ?? false);
        $tiposSemCascata = array_map('intval', $dados['tipos_sem_cascata'] ?? []);

        $tipoProdutoIdsEnviados = array_values(array_unique(array_map(
            static fn (array $item): int => (int) $item['id'],
            $dados['tipoProdutos'] ?? []
        )));
        $statusAtualTipos = $tipoProdutoIdsEnviados !== []
            ? TipoProduto::query()
                ->whereIn('id', $tipoProdutoIdsEnviados)
                ->pluck('ativo', 'id')
                ->map(static fn ($ativo): bool => (bool) $ativo)
                ->all()
            : [];

        $overrides = [
            'tipo_produto' => [],
            'sabor' => [],
            'tamanho' => [],
        ];

        $tiposComCascataAtivacao = [];
        foreach ($dados['tipoProdutos'] ?? [] as $item) {
            $tipoId = (int) $item['id'];
            $ativoNovo = (bool) $item['ativo'];
            $overrides['tipo_produto'][$tipoId] = $ativoNovo;

            $estavaAtivo = $statusAtualTipos[$tipoId] ?? false;
            if ($ativoNovo && !$estavaAtivo && !in_array($tipoId, $tiposSemCascata, true)) {
                $tiposComCascataAtivacao[] = $tipoId;
            }
        }
        foreach ($dados['sabores'] ?? [] as $item) {
            $overrides['sabor'][(int) $item['id']] = (bool) $item['ativo'];
        }
        foreach ($dados['tamanhos'] ?? [] as $item) {
            $overrides['tamanho'][(int) $item['id']] = (bool) $item['ativo'];
        }

        // Sabores e tamanhos que serão ativados pela cascata de TipoProduto já entram como ativos na checagem
        if ($tiposComCascataAtivacao !== []) {
            $produtosCascata = Produto::query()
                ->whereIn('tipo_produto_id', $tiposComCascataAtivacao)
                ->get(['sabor_id', 'tamanho_id']);

            foreach ($produtosCascata as $produtoCascata) {
                $saborId = (int) $produtoCascata->sabor_id;
                $tamanhoId = (int) $produtoCascata->tamanho_id;
                if ($saborId > 0 && !array_key_exists($saborId, $overrides['sabor'])) {
                    $overrides['sabor'][$saborId] = true;
                }
                if ($tamanhoId > 0 && !array_key_exists($tamanhoId, $overrides['tamanho'])) {
                    $overrides['tamanho'][$tamanhoId] = true;
                }
            }
        }

        $produtosAtivadosIds = [];
        foreach ($dados['produtos'] ?? [] as $item) {
            if (array_key_exists('ativo', $item) && (bool) $item['ativo']) {
                $produtosAtivadosIds[] = (int) $item['id'];
            }
        }

        $dependenciasInativasMapa = [];
        if ($produtosAtivadosIds !== []) {
            $produtosAtivados = Produto::query()
                ->whereIn('id', $produtosAtivadosIds)
                ->get(['id', 'tipo_produto_id', 'sabor_id', 'tamanho_id']);

            foreach ($produtosAtivados as $produto) {
                $inativas = $this->catalogoDependenciaService->listarDependenciasInativasPorIds(
                    (int) $produto->tipo_produto_id,
                    (int) $produto->sabor_id,
                    (int) $produto->tamanho_id,
                    $overrides
                );

                foreach ($inativas as $dep) {
                    $dependenciasInativasMapa["{$dep['chave']}:{$dep['id']}"] = $dep;
                }
            }
        }

        $dependenciasInativas = array_values($dependenciasInativasMapa);

        if ($dependenciasInativas !== [] && !$ativarDependencias) {
            return response()->json([
                'message' => 'Existem produtos sendo ativados com dependências inativas. Deseja ativá-las também?',
                'requer_ativacao_dependencias' => true,
                'dependencias_inativas' => $dependenciasInativas,
            ], 422);
        }

        $tiposProtegidos = [];
        $saboresProtegidos = [];
        $tamanhosProtegidos = [];
        foreach ($dependenciasInativas as $dep) {
            $depId = (int) $dep['id'];
            if ($dep['chave'] === 'tipo_produto') {
                $tiposProtegidos[] = $depId;
            } elseif ($dep['chave'] === 'sabor') {
                $saboresProtegidos[] = $depId;
            } elseif ($dep['chave'] === 'tamanho') {
                $tamanhosProtegidos[] = $depId;
            }
        }

        $resumoCascata = DB::transaction(function () use (
            $dados,
            $statusAtualTipos,
            $tiposSemCascata,
            $dependenciasInativas,
            $produtosAtivadosIds,
            $tiposProtegidos,
            $saboresProtegidos,
            $tamanhosProtegidos
        ): array {
            $produtosInativadosIds = [];
            foreach ($dados['produtos'] ?? [] as $item) {
                $atualizacao = [];

                if (array_key_exists('ativo', $item)) {
                    $ativoProduto = (bool) $item['ativo'];
                    $atualizacao['ativo'] = $ativoProduto;
                    if (!$ativoProduto) {
                        $produtosInativadosIds[] = (int) $item['id'];
                    }
                }

                if (array_key_exists('valor_produto', $item) && $item['valor_produto'] !== null && $item['valor_produto'] !== '') {
                    $valor = $this->normalizarValorMonetario($item['valor_produto']);
                    if ($valor !== null && $valor >= 0) {
                        $atualizacao['valor_produto'] = $valor;
                    }
                }

                if ($atualizacao !== []) {
                    Produto::query()
                        ->where('id', $item['id'])
                        ->update($atualizacao);
                }
            }

            $saboresInativadosIds = [];
            $saboresAtivadosIds = [];
            foreach ($dados['sabores'] ?? [] as $item) {
                $saborId = (int) $item['id'];
                $ativo = (bool) $item['ativo'];

                if (!$ativo && in_array($saborId, $saboresProtegidos, true)) {
                    continue;
                }

                Sabor::query()
                    ->where('id', $saborId)
                    ->update(['ativo' => $ativo]);

                if ($ativo) {
                    $saboresAtivadosIds[] = $saborId;
                } else {
                    $saboresInativadosIds[] = $saborId;
                }
            }

            $tamanhosInativadosIds = [];
            $tamanhosAtivadosIds = [];
            foreach ($dados['tamanhos'] ?? [] as $item) {
                $tamanhoId = (int) $item['id'];
                $ativo = (bool) $item['ativo'];

                if (!$ativo && in_array($tamanhoId, $tamanhosProtegidos, true)) {
                    continue;
                }

                Tamanho::query()
                    ->where('id', $tamanhoId)
                    ->update(['ativo' => $ativo]);

                if ($ativo) {
                    $tamanhosAtivadosIds[] = $tamanhoId;
                } else {
                    $tamanhosInativadosIds[] = $tamanhoId;
                }
            }

            $tiposInativadosIds = [];
            $tiposAtivadosIds = [];
            foreach ($dados['tipoProdutos'] ?? [] as $item) {
                $tipoId = (int) $item['id'];
                $ativo = (bool) $item['ativo'];

                if (!$ativo && in_array($tipoId, $tiposProtegidos, true)) {
                    continue;
                }

                $estavaAtivo = $statusAtualTipos[$tipoId] ?? false;

                TipoProduto::query()
                    ->where('id', $tipoId)
                    ->update(['ativo' => $ativo]);

                if ($ativo && !$estavaAtivo) {
                    if (!in_array($tipoId, $tiposSemCascata, true)) {
                        $tiposAtivadosIds[] = $tipoId;
                    }
                } elseif (!$ativo && $estavaAtivo) {
                    $tiposInativadosIds[] = $tipoId;
                }
            }

            $dependenciasAtivadas = ['tipo_produtos' => 0, 'sabores' => 0, 'tamanhos' => 0];
            if ($dependenciasInativas !== []) {
                $dependenciasAtivadas = $this->catalogoDependenciaService->ativarDependencias($dependenciasInativas);
            }

            $inativadosPorTipos = $this->inativarVinculosTiposProdutos(
                $tiposInativadosIds,
                $produtosAtivadosIds,
                array_values(array_unique(array_merge($saboresProtegidos, $saboresAtivadosIds))),
                array_values(array_unique(array_merge($tamanhosProtegidos, $tamanhosAtivadosIds)))
            );

            $produtosInativadosPorSabores = 0;
            if ($saboresInativadosIds !== []) {
                $queryProdutosSabor = Produto::query()
                    ->whereIn('sabor_id', $saboresInativadosIds)
                    ->where('ativo', true);
                if ($produtosAtivadosIds !== []) {
                    $queryProdutosSabor->whereNotIn('id', $produtosAtivadosIds);
                }
                $produtosInativadosPorSabores = $queryProdutosSabor->update(['ativo' => false]);
            }

            $produtosInativadosPorTamanhos = 0;
            if ($tamanhosInativadosIds !== []) {
                $queryProdutosTamanho = Produto::query()
                    ->whereIn('tamanho_id', $tamanhosInativadosIds)
                    ->where('ativo', true);
                if ($produtosAtivadosIds !== []) {
                    $queryProdutosTamanho->whereNotIn('id', $produtosAtivadosIds);
                }
                $produtosInativadosPorTamanhos = $queryProdutosTamanho->update(['ativo' => false]);
            }

            $ativadosPorTipos = $this->ativarVinculosPorTiposProdutos(
                $tiposAtivadosIds,
                $produtosInativadosIds,
                $saboresInativadosIds,
                $tamanhosInativadosIds
            );

            if ($produtosAtivadosIds !== []) {
                Produto::query()
                    ->whereIn('id', $produtosAtivadosIds)
                    ->where('ativo', false)
                    ->update(['ativo' => true]);
            }

            return [
                'produtos_inativados' => $inativadosPorTipos['produtos'] + $produtosInativadosPorSabores + $produtosInativadosPorTamanhos,
                'sabores_inativados' => $inativadosPorTipos['sabores'],
                'tamanhos_inativados' => $inativadosPorTipos['tamanhos'],
                'produtos_ativados' => $ativadosPorTipos['produtos'],
                'sabores_ativados' => $ativadosPorTipos['sabores'],
                'tamanhos_ativados' => $ativadosPorTipos['tamanhos'],
                'dependencias_ativadas' => $dependenciasAtivadas,
            ];
        });

        $mensagensExtras = [];

        $partesInativadas = [];
        if ($resumoCascata['produtos_inativados'] > 0) {
            $partesInativadas[] = "{$resumoCascata['produtos_inativados']} produto(s)";
        }
        if ($resumoCascata['sabores_inativados'] > 0) {
            $partesInativadas[] = "{$resumoCascata['sabores_inativados']} sabor(es)";
        }
        if ($resumoCascata['tamanhos_inativados'] > 0) {
            $partesInativadas[] = "{$resumoCascata['tamanhos_inativados']} tamanho(s)";
        }
        if ($partesInativadas !== []) {
            $mensagensExtras[] = 'inativados ' . implode(', ', $partesInativadas) . ' vinculados';
        }

        $partesAtivadas = [];
        if ($resumoCascata['produtos_ativados'] > 0) {
            $partesAtivadas[] = "{$resumoCascata['produtos_ativados']} produto(s)";
        }
        if ($resumoCascata['sabores_ativados'] > 0) {
            $partesAtivadas[] = "{$resumoCascata['sabores_ativados']} sabor(es)";
        }
        if ($resumoCascata['tamanhos_ativados'] > 0) {
            $partesAtivadas[] = "{$resumoCascata['tamanhos_ativados']} tamanho(s)";
        }
        if ($partesAtivadas !== []) {
            $mensagensExtras[] = 'ativados ' . implode(', ', $partesAtivadas) . ' vinculados';
        }

        $resumoDependencias = $this->catalogoDependenciaService->formatarResumoAtivacao($resumoCascata['dependencias_ativadas']);
        if ($resumoDependencias !== '') {
            $mensagensExtras[] = "ativadas as dependências ({$resumoDependencias})";
        }

        $mensagem = $mensagensExtras !== []
            ? 'Alterações salvas! Também foram ' . implode(' e ', $mensagensExtras) . '.'
            : 'Alterações salvas com sucesso!';

        return response()->json([
            'message' => $mensagem,
            'cascata' => $resumoCascata,
            'dados' => $this->carregarDadosCatalogo(),
        ]);
    }

    /**
     * Cria um novo item no catálogo (Tipo de Produto, Produto, Sabor, Tamanho ou Bairro).
     */
    public function storeItem(Request $request): JsonResponse
    {
        $tipo = (string) $request->input('tipo_item');

        if (!in_array($tipo, ['tipo_produto', 'produto', 'sabor', 'tamanho', 'bairro'], true)) {
            return response()->json([
                'message' => 'Tipo de item inválido.',
            ], 422);
        }

        if ($tipo === 'produto') {
            $valorNormalizado = $this->normalizarValorMonetario($request->input('valor_produto'));
            if ($valorNormalizado !== null) {
                $request->merge(['valor_produto' => $valorNormalizado]);
            }

            $validado = $request->validate([
                'tipo_produto_id' => 'required|integer|exists:tipo_produtos,id',
                'sabor_id' => 'required|integer|exists:sabores,id',
                'tamanho_id' => 'required|integer|exists:tamanhos,id',
                'valor_produto' => 'required|numeric|min:0|max:999999.99',
                'ativo' => 'sometimes|boolean',
            ], [
                'tipo_produto_id.required' => 'Selecione o tipo de produto.',
                'sabor_id.required' => 'Selecione o sabor.',
                'tamanho_id.required' => 'Selecione o tamanho.',
                'valor_produto.required' => 'Informe o valor do produto.',
                'valor_produto.numeric' => 'Informe um valor numérico válido.',
                'valor_produto.min' => 'O valor não pode ser negativo.',
                'valor_produto.max' => 'O valor do produto não pode ultrapassar R$ 999.999,99.',
            ]);

            $validado['ativo'] = (bool) ($validado['ativo'] ?? true);

            $produtoDuplicado = Produto::query()
                ->where('tipo_produto_id', (int) $validado['tipo_produto_id'])
                ->where('sabor_id', (int) $validado['sabor_id'])
                ->where('tamanho_id', (int) $validado['tamanho_id'])
                ->exists();

            if ($produtoDuplicado) {
                return response()->json([
                    'message' => 'Já existe um produto cadastrado com esta combinação de tipo, sabor e tamanho.',
                ], 422);
            }

            $dependenciasInativas = $this->catalogoDependenciaService->listarDependenciasInativasPorIds(
                (int) $validado['tipo_produto_id'],
                (int) $validado['sabor_id'],
                (int) $validado['tamanho_id']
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

            $produto = Produto::create($validado);
            $produto->load(['tipoProduto', 'sabor', 'tamanho']);

            return response()->json([
                'message' => 'Produto cadastrado com sucesso!',
                'item' => $produto,
                'dados' => $this->carregarDadosCatalogo(),
            ], 201);
        }

        if (is_string($request->input('descricao'))) {
            $request->merge(['descricao' => trim($request->input('descricao'))]);
        }

        $validado = $request->validate([
            'descricao' => 'required|string|max:120',
            'ativo' => 'sometimes|boolean',
        ], [
            'descricao.required' => 'A descrição é obrigatória.',
            'descricao.max' => 'A descrição não pode ultrapassar 120 caracteres.',
        ]);

        $validado['ativo'] = $validado['ativo'] ?? true;

        $descricaoNormalizada = mb_strtolower($validado['descricao']);
        $duplicado = match ($tipo) {
            'tipo_produto' => TipoProduto::query()->whereRaw('LOWER(TRIM(descricao)) = ?', [$descricaoNormalizada])->exists(),
            'sabor' => Sabor::query()->whereRaw('LOWER(TRIM(descricao)) = ?', [$descricaoNormalizada])->exists(),
            'tamanho' => Tamanho::query()->whereRaw('LOWER(TRIM(descricao)) = ?', [$descricaoNormalizada])->exists(),
            'bairro' => Bairro::query()->whereRaw('LOWER(TRIM(descricao)) = ?', [$descricaoNormalizada])->exists(),
        };

        $rotulo = match ($tipo) {
            'tipo_produto' => 'Tipo de produto',
            'sabor' => 'Sabor',
            'tamanho' => 'Tamanho',
            'bairro' => 'Bairro',
        };

        if ($duplicado) {
            return response()->json([
                'message' => "Já existe um(a) {$rotulo} cadastrado(a) com esta descrição.",
            ], 422);
        }

        $item = match ($tipo) {
            'tipo_produto' => TipoProduto::create($validado),
            'sabor' => Sabor::create($validado),
            'tamanho' => Tamanho::create($validado),
            'bairro' => Bairro::create(['descricao' => $validado['descricao']]),
        };

        if ($tipo === 'bairro') {
            $this->sincronizarBairroNoSeeder($validado['descricao']);
        }

        return response()->json([
            'message' => "{$rotulo} cadastrado com sucesso!",
            'item' => $item,
            'dados' => $this->carregarDadosCatalogo(),
        ], 201);
    }

    /**
     * Inativa todos os produtos, sabores e tamanhos vinculados aos tipos de produto inativados,
     * preservando sabores/tamanhos compartilhados com outro tipo de produto ativo.
     *
     * @param array<int, int> $tipoIds
     * @param array<int, int> $produtosExcluidosIds
     * @param array<int, int> $saboresExcluidosIds
     * @param array<int, int> $tamanhosExcluidosIds
     * @return array{produtos: int, sabores: int, tamanhos: int}
     */
    private function inativarVinculosTiposProdutos(
        array $tipoIds,
        array $produtosExcluidosIds = [],
        array $saboresExcluidosIds = [],
        array $tamanhosExcluidosIds = []
    ): array {
        if ($tipoIds === []) {
            return [
                'produtos' => 0,
                'sabores' => 0,
                'tamanhos' => 0,
            ];
        }

        $produtosRelacionados = Produto::query()
            ->whereIn('tipo_produto_id', $tipoIds)
            ->get(['id', 'sabor_id', 'tamanho_id']);

        if ($produtosRelacionados->isEmpty()) {
            return [
                'produtos' => 0,
                'sabores' => 0,
                'tamanhos' => 0,
            ];
        }

        $produtoIds = $produtosRelacionados->pluck('id')->unique()->values();
        $saborIds = $produtosRelacionados->pluck('sabor_id')->filter()->unique()->values();
        $tamanhoIds = $produtosRelacionados->pluck('tamanho_id')->filter()->unique()->values();

        $queryProdutos = Produto::query()
            ->whereIn('id', $produtoIds)
            ->where('ativo', true);
        if ($produtosExcluidosIds !== []) {
            $queryProdutos->whereNotIn('id', $produtosExcluidosIds);
        }
        $produtosInativados = $queryProdutos->update(['ativo' => false]);

        $saboresEmTipoAtivo = $saborIds->isNotEmpty()
            ? Produto::query()
                ->whereIn('sabor_id', $saborIds)
                ->whereHas('tipoProduto', fn ($query) => $query->where('ativo', true))
                ->pluck('sabor_id')
                ->unique()
            : collect();

        $saboresParaInativar = $saborIds->diff($saboresEmTipoAtivo)->diff($saboresExcluidosIds)->values();

        $saboresInativados = $saboresParaInativar->isNotEmpty()
            ? Sabor::query()
                ->whereIn('id', $saboresParaInativar)
                ->where('ativo', true)
                ->update(['ativo' => false])
            : 0;

        $tamanhosEmTipoAtivo = $tamanhoIds->isNotEmpty()
            ? Produto::query()
                ->whereIn('tamanho_id', $tamanhoIds)
                ->whereHas('tipoProduto', fn ($query) => $query->where('ativo', true))
                ->pluck('tamanho_id')
                ->unique()
            : collect();

        $tamanhosParaInativar = $tamanhoIds->diff($tamanhosEmTipoAtivo)->diff($tamanhosExcluidosIds)->values();

        $tamanhosInativados = $tamanhosParaInativar->isNotEmpty()
            ? Tamanho::query()
                ->whereIn('id', $tamanhosParaInativar)
                ->where('ativo', true)
                ->update(['ativo' => false])
            : 0;

        return [
            'produtos' => $produtosInativados,
            'sabores' => $saboresInativados,
            'tamanhos' => $tamanhosInativados,
        ];
    }

    /**
     * Ativa todos os produtos, sabores e tamanhos vinculados aos tipos de produto ativados,
     * respeitando eventuais itens explicitamente inativados no mesmo lote.
     *
     * @param array<int, int> $tipoIds
     * @param array<int, int> $produtosExcluidosIds
     * @param array<int, int> $saboresExcluidosIds
     * @param array<int, int> $tamanhosExcluidosIds
     * @return array{produtos: int, sabores: int, tamanhos: int}
     */
    private function ativarVinculosPorTiposProdutos(
        array $tipoIds,
        array $produtosExcluidosIds = [],
        array $saboresExcluidosIds = [],
        array $tamanhosExcluidosIds = []
    ): array {
        if ($tipoIds === []) {
            return [
                'produtos' => 0,
                'sabores' => 0,
                'tamanhos' => 0,
            ];
        }

        $produtosRelacionados = Produto::query()
            ->whereIn('tipo_produto_id', $tipoIds)
            ->get(['id', 'sabor_id', 'tamanho_id']);

        if ($produtosRelacionados->isEmpty()) {
            return [
                'produtos' => 0,
                'sabores' => 0,
                'tamanhos' => 0,
            ];
        }

        $produtoIds = $produtosRelacionados->pluck('id')->unique()->values();
        $saborIds = $produtosRelacionados->pluck('sabor_id')->filter()->unique()->values();
        $tamanhoIds = $produtosRelacionados->pluck('tamanho_id')->filter()->unique()->values();

        $produtosAtivados = 0;
        if ($produtoIds->isNotEmpty()) {
            $queryProdutos = Produto::query()
                ->whereIn('id', $produtoIds)
                ->where('ativo', false);

            if ($produtosExcluidosIds !== []) {
                $queryProdutos->whereNotIn('id', $produtosExcluidosIds);
            }
            if ($saboresExcluidosIds !== []) {
                $queryProdutos->whereNotIn('sabor_id', $saboresExcluidosIds);
            }
            if ($tamanhosExcluidosIds !== []) {
                $queryProdutos->whereNotIn('tamanho_id', $tamanhosExcluidosIds);
            }

            $produtosAtivados = $queryProdutos->update(['ativo' => true]);
        }

        $saboresAtivados = 0;
        if ($saborIds->isNotEmpty()) {
            $querySabores = Sabor::query()
                ->whereIn('id', $saborIds)
                ->where('ativo', false);

            if ($saboresExcluidosIds !== []) {
                $querySabores->whereNotIn('id', $saboresExcluidosIds);
            }

            $saboresAtivados = $querySabores->update(['ativo' => true]);
        }

        $tamanhosAtivados = 0;
        if ($tamanhoIds->isNotEmpty()) {
            $queryTamanhos = Tamanho::query()
                ->whereIn('id', $tamanhoIds)
                ->where('ativo', false);

            if ($tamanhosExcluidosIds !== []) {
                $queryTamanhos->whereNotIn('id', $tamanhosExcluidosIds);
            }

            $tamanhosAtivados = $queryTamanhos->update(['ativo' => true]);
        }

        return [
            'produtos' => $produtosAtivados,
            'sabores' => $saboresAtivados,
            'tamanhos' => $tamanhosAtivados,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function carregarDadosCatalogo(): array
    {
        return [
            'tipoProdutos' => TipoProduto::withCount('produtos')
                ->orderByDesc('ativo')
                ->orderBy('descricao')
                ->get(),
            'produtos' => Produto::query()
                ->select('produtos.*')
                ->leftJoin('sabores', 'sabores.id', '=', 'produtos.sabor_id')
                ->leftJoin('tamanhos', 'tamanhos.id', '=', 'produtos.tamanho_id')
                ->leftJoin('tipo_produtos', 'tipo_produtos.id', '=', 'produtos.tipo_produto_id')
                ->with(['tipoProduto', 'sabor', 'tamanho'])
                ->orderByDesc('produtos.ativo')
                ->orderBy('sabores.descricao')
                ->orderBy('tamanhos.descricao')
                ->orderBy('tipo_produtos.descricao')
                ->get(),
            'sabores' => Sabor::withCount('produtos')
                ->orderByDesc('ativo')
                ->orderBy('descricao')
                ->get(),
            'tamanhos' => Tamanho::withCount('produtos')
                ->orderByDesc('ativo')
                ->orderBy('descricao')
                ->get(),
            'bairros' => Bairro::withCount('entregas')
                ->orderBy('descricao')
                ->get(),
        ];
    }

    private function normalizarValorMonetario(mixed $valor): ?float
    {
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }

        if (!is_string($valor)) {
            return null;
        }

        $limpo = trim(str_replace(['R$', ' ', "\xC2\xA0"], '', $valor));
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
     * Adiciona o novo bairro ao arquivo JSON lido pelo BairrosSeeder (sem duplicar e ordenado).
     */
    private function sincronizarBairroNoSeeder(string $descricao): void
    {
        try {
            $caminho = database_path(BairrosSeeder::ARQUIVO_DADOS);
            $diretorio = dirname($caminho);

            if (!is_dir($diretorio) && !mkdir($diretorio, 0775, true) && !is_dir($diretorio)) {
                return;
            }

            if (file_exists($caminho) && !is_writable($caminho)) {
                return;
            }

            if (!file_exists($caminho) && !is_writable($diretorio)) {
                return;
            }

            $bairros = [];
            if (file_exists($caminho)) {
                $conteudo = file_get_contents($caminho);
                if ($conteudo !== false) {
                    $decodificado = json_decode($conteudo, true);
                    if (is_array($decodificado)) {
                        $bairros = array_values(array_filter(
                            array_map(static fn ($item): string => is_string($item) ? trim($item) : '', $decodificado),
                            static fn (string $item): bool => $item !== ''
                        ));
                    }
                }
            }

            $descricaoLimpa = trim($descricao);
            $descricaoNormalizada = mb_strtolower($descricaoLimpa);

            $jaExiste = false;
            foreach ($bairros as $bairro) {
                if (mb_strtolower($bairro) === $descricaoNormalizada) {
                    $jaExiste = true;
                    break;
                }
            }

            if ($jaExiste) {
                return;
            }

            $bairros[] = $descricaoLimpa;
            usort($bairros, static fn (string $a, string $b): int => strnatcasecmp($a, $b));

            $json = json_encode($bairros, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if ($json !== false) {
                file_put_contents($caminho, $json . PHP_EOL, LOCK_EX);
            }
        } catch (Throwable $e) {
            Log::warning('Não foi possível sincronizar o bairro no seeder.', [
                'bairro' => $descricao,
                'erro' => $e->getMessage(),
            ]);
        }
    }
}
