<?php

namespace App\Services;

use App\Models\Bairro;
use App\Models\Cliente;
use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\Produto;
use App\Models\ProntaEntrega;
use App\Models\Retirada;
use App\Models\Vendedor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class PedidoService
{
    public function __construct(
        private readonly ProntaEntregaService $prontaEntregaService
    ) {
    }
    /**
     * @return Collection<int, Pedido>
     */
    public function gerenciarDadosListagem(): Collection
    {
        $pedidos = Pedido::with([
            'cliente.vendedor',
            'entrega_retirada',
            'produtos',
        ])
            ->get();

        foreach ($pedidos as $pedido) {
            if ($pedido->ativo && !$pedido->produzido && $pedido->produtos->isNotEmpty()) {
                $todosProduzidos = $pedido->produtos->every(function ($produto) {
                    return (bool) ($produto->pivot->produzido ?? false);
                });

                if ($todosProduzidos) {
                    $pedido->produzido = true;
                    $pedido->save();
                }
            }
        }

        return $pedidos;
    }

    /**
     * @param Pedido $pedido
     * @return Pedido
     */
    public function gerenciarModalListagem(Pedido $pedido): Pedido
    {
        $pedido->load([
            'cliente',
            'entrega_retirada' => function ($morphTo) {
                $morphTo->morphWith([
                    Entrega::class => ['entregador', 'bairro'],
                ]);
            },
            'produtos.tipoProduto',
            'produtos.sabor',
            'produtos.tamanho',
        ]);

        if ($pedido->ativo && !$pedido->produzido && $pedido->produtos->isNotEmpty()) {
            $todosProduzidos = $pedido->produtos->every(function ($produto) {
                return (bool) ($produto->pivot->produzido ?? false);
            });

            if ($todosProduzidos) {
                $pedido->produzido = true;
                $pedido->save();
            }
        }

        return $pedido;
    }

    /**
     * @param int|string|null $idCliente
     * @return array<string, mixed>
     */
    public function gerenciarDependencias($idCliente = null): array
    {
        $produtosAtivos = Produto::with(['tipoProduto', 'sabor', 'tamanho'])
            ->where('ativo', true)
            ->get();

        $dependencias = [];
        $dependencias['cliente'] = !is_null($idCliente)
            ? Cliente::with('vendedor')->find($idCliente)
            : session('cliente_pendente_pedido');
        $dependencias['produtos'] = $produtosAtivos;
        $dependencias['tipoProdutos'] = $produtosAtivos
            ->pluck('tipoProduto')
            ->filter()
            ->unique('id')
            ->sortBy('id')
            ->values();
        $dependencias['sabores'] = $produtosAtivos
            ->pluck('sabor')
            ->filter()
            ->unique('id')
            ->sortBy('descricao', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
        $dependencias['tamanhos'] = $produtosAtivos
            ->pluck('tamanho')
            ->filter()
            ->unique('id')
            ->sortBy('id')
            ->values();
        $dependencias['vendedores'] = Vendedor::all();
        $dependencias['bairros'] = Bairro::orderBy('descricao')->get();
        $dependencias['prontaEntregaDisponivel'] = $this->prontaEntregaService->mapaDisponivelPorProduto();

        return $dependencias;
    }

    /**
     * @param array<string, mixed>|null $dados
     */
    public function gerenciarEntregaRetirada(?array $dados, ?string $tipo = null, bool $realizada = false): Entrega|Retirada|null
    {
        if (empty($dados)) {
            return null;
        }

        $modalidade = $this->resolverModalidadeEntregaRetirada($dados, $tipo);
        if ($modalidade === null) {
            return null;
        }

        $atributos = $this->montarAtributosEntregaRetirada($dados, $modalidade, $realizada);

        if ($modalidade === 'retirada') {
            return Retirada::create($atributos);
        }

        return Entrega::create($atributos);
    }

    /**
     * @param array<string, mixed>|null $dados
     * @param array<int, array{pivot_id: int|null, produto_id: int, quantidade: int, valor_unitario: float, produzido: bool|null, pronta_entrega: bool}>|null $produtosPreparados
     * @return array<string, mixed>|null
     */
    public function prepararPedidoSalvar($dados, ?array $produtosPreparados = null): ?array
    {
        if (is_null($dados)) {
            return null;
        }

        $itens = $produtosPreparados ?? (is_array($dados['pedido'] ?? null) ? $dados['pedido'] : []);
        $dadosEntregaRetirada = is_array($dados['entrega_retirada'] ?? null) ? $dados['entrega_retirada'] : [];
        $tipoEntregaRetirada = is_string($dados['tipo_entrega_retirada'] ?? null) ? $dados['tipo_entrega_retirada'] : null;

        $modalidade = $this->resolverModalidadeEntregaRetirada($dadosEntregaRetirada, $tipoEntregaRetirada);
        $valorUber = $modalidade === 'uber'
            ? round($this->normalizarValorMonetario($dadosEntregaRetirada['valor_uber'] ?? 0), 2)
            : 0.0;

        $valorTotal = $this->calcularValorTotalPedido($itens, $dadosEntregaRetirada, $tipoEntregaRetirada);
        $valorProdutos = max(0.0, round($valorTotal - $valorUber, 2));

        $pedido = [];
        $pedido['cliente_id'] = $dados['cliente']['id'] ?? $dados['cliente_id'] ?? null;
        $pedido['quantidade_itens'] = array_sum(array_column($itens, 'quantidade'));
        $pedido['valor_produtos'] = $valorProdutos;
        $pedido['valor_total'] = $valorTotal;
        $pedido['valor_antecipado'] = round($this->normalizarValorMonetario($dados['valor_antecipado'] ?? 0), 2);
        $diferenca = round((float) $pedido['valor_total'] - (float) $pedido['valor_antecipado'], 2);

        if ($diferenca <= 0.00) {
            $pedido['pago'] = true;
            $pedido['valor_restante'] = 0.00;
            $pedido['estorno'] = round(abs($diferenca), 2);
        } else {
            $pedido['pago'] = false;
            $pedido['valor_restante'] = $diferenca;
            $pedido['estorno'] = 0.00;
        }

        return $pedido;
    }

    /**
     * Calcula o valor total do pedido no backend: soma dos produtos (valor_unitario * quantidade)
     * acrescida do valor do Uber apenas quando a modalidade for "uber".
     *
     * @param array<int, array<string, mixed>> $itens
     * @param array<string, mixed> $dadosEntregaRetirada
     */
    private function calcularValorTotalPedido(array $itens, array $dadosEntregaRetirada, ?string $tipoEntregaRetirada): float
    {
        $produtoIdsSemValor = array_values(array_unique(array_filter(
            array_map(
                static fn (array $item): int => array_key_exists('valor_unitario', $item) && $item['valor_unitario'] !== null
                    ? 0
                    : (int) ($item['produto_id'] ?? 0),
                $itens
            ),
            static fn (int $id): bool => $id > 0
        )));

        $valoresProdutos = empty($produtoIdsSemValor)
            ? collect()
            : Produto::whereIn('id', $produtoIdsSemValor)->pluck('valor_produto', 'id');

        $totalProdutos = 0.0;
        foreach ($itens as $item) {
            $produtoId = (int) ($item['produto_id'] ?? 0);
            $quantidade = (int) ($item['quantidade'] ?? 0);
            $valorUnitario = array_key_exists('valor_unitario', $item) && $item['valor_unitario'] !== null
                ? (float) $item['valor_unitario']
                : (float) ($valoresProdutos->get($produtoId) ?? 0.0);

            $totalProdutos += $valorUnitario * $quantidade;
        }

        $modalidade = $this->resolverModalidadeEntregaRetirada($dadosEntregaRetirada, $tipoEntregaRetirada);
        $valorUber = $modalidade === 'uber'
            ? $this->normalizarValorMonetario($dadosEntregaRetirada['valor_uber'] ?? 0)
            : 0.0;

        return round($totalProdutos + $valorUber, 2);
    }

    /**
     * @param array<string, mixed> $pedidoPreparado
     * @param array<string, mixed>|null $dadosEntregaRetirada
     * @param string|null $tipoEntregaRetirada
     * @param array<int, array{pivot_id: int|null, produto_id: int, quantidade: int, valor_unitario: float, produzido: bool|null, pronta_entrega: bool}> $produtos
     * @param array<string, mixed>|null $dadosCliente
     * @return Pedido
     * @throws Throwable
     */
    public function salvarPedido(
        array $pedidoPreparado,
        ?array $dadosEntregaRetirada,
        ?string $tipoEntregaRetirada,
        array $produtos,
        ?array $dadosCliente = null
    ): Pedido {
        return DB::transaction(function () use ($pedidoPreparado, $dadosEntregaRetirada, $tipoEntregaRetirada, $produtos, $dadosCliente) {
            if (empty($pedidoPreparado['cliente_id']) && !empty($dadosCliente)) {
                $nome = trim((string) ($dadosCliente['nome'] ?? ''));
                $vendedorId = (int) ($dadosCliente['vendedor_id'] ?? 0);

                if ($nome === '' || $vendedorId <= 0) {
                    throw new InvalidArgumentException('É obrigatório informar um cliente válido para criar o pedido.');
                }

                $cliente = Cliente::create([
                    'nome' => $nome,
                    'vendedor_id' => $vendedorId,
                ]);
                $pedidoPreparado['cliente_id'] = $cliente->id;
            }

            if (empty($pedidoPreparado['cliente_id'])) {
                throw new InvalidArgumentException('É obrigatório informar um cliente válido para criar o pedido.');
            }

            $entregaRetirada = $this->gerenciarEntregaRetirada($dadosEntregaRetirada, $tipoEntregaRetirada, false);
            if (!$entregaRetirada) {
                throw new InvalidArgumentException('Informe os dados de entrega ou retirada.');
            }

            $pedido = new Pedido($pedidoPreparado);
            $pedido->entrega_retirada()->associate($entregaRetirada);
            $pedido->save();

            if (!empty($produtos)) {
                $consumoProntaEntrega = [];
                $itensPersistir = [];

                foreach ($produtos as $item) {
                    $ehProntaEntrega = $item['pronta_entrega'];
                    $produzido = $ehProntaEntrega ? true : (bool) ($item['produzido'] ?? false);

                    if ($ehProntaEntrega) {
                        $pid = $item['produto_id'];
                        $consumoProntaEntrega[$pid] = ($consumoProntaEntrega[$pid] ?? 0) + $item['quantidade'];
                    }

                    $itensPersistir[] = [
                        'pedido_id' => $pedido->id,
                        'produto_id' => $item['produto_id'],
                        'quantidade' => $item['quantidade'],
                        'valor_unitario' => $item['valor_unitario'],
                        'produzido' => $produzido,
                        'pronta_entrega' => $ehProntaEntrega,
                    ];
                }

                foreach ($consumoProntaEntrega as $produtoId => $qtdConsumir) {
                    $this->prontaEntregaService->consumir($produtoId, $qtdConsumir);
                }

                foreach ($itensPersistir as $linha) {
                    PedidoProduto::create($linha);
                }

                $todosProduzidos = collect($itensPersistir)->every(static fn (array $p): bool => $p['produzido']);
                if ($todosProduzidos) {
                    $pedido->produzido = true;
                    $pedido->save();
                }
            }

            return $pedido;
        });
    }

    /**
     * Prepara os itens do pedido resolvendo o valor_unitario autoritativo no backend:
     * - Itens existentes na edição (pivot_id válido daquele pedido e mesmo produto) preservam seu valor_unitario histórico.
     * - Itens novos recebem o valor_produto vigente no catálogo.
     *
     * @param array<int, array<string, mixed>>|null $dadosPedido
     * @param int|string|null $pedidoId
     * @return array<int, array{pivot_id: int|null, produto_id: int, quantidade: int, valor_unitario: float, produzido: bool|null, pronta_entrega: bool}>
     */
    public function prepararProdutosSalvar($dadosPedido, $pedidoId = null): array
    {
        if (is_null($dadosPedido) || empty($dadosPedido)) {
            return [];
        }

        $produtoIds = array_values(array_unique(array_filter(
            array_map(static fn (array $item): int => (int) ($item['produto_id'] ?? 0), $dadosPedido),
            static fn (int $id): bool => $id > 0
        )));

        $valoresCatalogo = empty($produtoIds)
            ? collect()
            : Produto::whereIn('id', $produtoIds)->pluck('valor_produto', 'id');

        $pivotsExistentes = !is_null($pedidoId)
            ? PedidoProduto::where('pedido_id', $pedidoId)->get()->keyBy('id')
            : collect();

        $itens = [];
        foreach ($dadosPedido as $produto) {
            $produtoId = (int) $produto['produto_id'];
            $pivotId = !empty($produto['pivot_id']) ? (int) $produto['pivot_id'] : null;
            $ehProntaEntrega = !empty($produto['pronta_entrega']);
            $produzido = $ehProntaEntrega
                ? true
                : (array_key_exists('produzido', $produto) ? !empty($produto['produzido']) : null);

            $pivotExistente = $pivotId !== null ? $pivotsExistentes->get($pivotId) : null;
            if ($pivotExistente instanceof PedidoProduto && (int) $pivotExistente->produto_id === $produtoId) {
                $valorUnitario = round((float) $pivotExistente->valor_unitario, 2);
            } else {
                $valorUnitario = round((float) ($valoresCatalogo->get($produtoId) ?? 0.0), 2);
            }

            $itens[] = [
                'pivot_id' => $pivotId,
                'produto_id' => $produtoId,
                'quantidade' => (int) $produto['quantidade'],
                'valor_unitario' => $valorUnitario,
                'produzido' => $produzido,
                'pronta_entrega' => $ehProntaEntrega,
            ];
        }

        return $itens;
    }

    /**
     * @param int|string|null $pedidoId
     * @return Pedido|null
     */
    public function atualizarPagamentoPedido($pedidoId): ?Pedido
    {
        if (is_null($pedidoId)) {
            return null;
        }

        $pedido = Pedido::find($pedidoId);
        if (!$pedido) {
            return null;
        }

        $pedido->valor_restante = 0.0;
        $pedido->estorno = max(0.0, round((float) ($pedido->valor_antecipado ?? 0) - (float) $pedido->valor_total, 2));
        $pedido->pago = true;
        $pedido->save();

        return $pedido;
    }

    /**
     * @param int|string $pedidoId
     * @param array<string, mixed> $pedidoPreparado
     * @param array<string, mixed>|null $dadosEntregaRetirada
     * @param string|null $tipoEntregaRetirada
     * @param array<int, array{pivot_id: int|null, produto_id: int, quantidade: int, valor_unitario: float, produzido: bool|null, pronta_entrega: bool}> $produtos
     * @return Pedido
     * @throws Throwable
     */
    public function atualizarPedido(
        $pedidoId,
        array $pedidoPreparado,
        ?array $dadosEntregaRetirada,
        ?string $tipoEntregaRetirada,
        array $produtos
    ): Pedido {
        return DB::transaction(function () use ($pedidoId, $pedidoPreparado, $dadosEntregaRetirada, $tipoEntregaRetirada, $produtos) {
            $pedido = Pedido::with('entrega_retirada')->findOrFail($pedidoId);

            if (empty($pedido->cliente_id)) {
                throw new InvalidArgumentException('Não é possível editar um pedido sem cliente vinculado.');
            }

            // Não permite alterar o cliente do pedido na edição
            unset($pedidoPreparado['cliente_id']);

            $itensAtuais = PedidoProduto::where('pedido_id', $pedido->id)->get();

            $oldProntaEntrega = [];
            $oldProduzidoNormal = [];
            $temProduzidoNormalAtual = [];

            foreach ($itensAtuais as $atual) {
                $pid = (int) $atual->produto_id;
                $qtd = (int) $atual->quantidade;

                if ($atual->pronta_entrega) {
                    $oldProntaEntrega[$pid] = ($oldProntaEntrega[$pid] ?? 0) + $qtd;
                } elseif ($atual->produzido) {
                    $oldProduzidoNormal[$pid] = ($oldProduzidoNormal[$pid] ?? 0) + $qtd;
                    $temProduzidoNormalAtual[$pid] = true;
                }
            }

            $itensPersistir = [];
            $newProntaEntrega = [];
            $newProduzidoNormal = [];

            foreach ($produtos as $item) {
                $pid = $item['produto_id'];
                $qtd = $item['quantidade'];
                $ehProntaEntrega = $pedido->ativo ? $item['pronta_entrega'] : false;

                if (!$pedido->ativo) {
                    $produzido = false;
                } elseif ($ehProntaEntrega) {
                    $produzido = true;
                    $newProntaEntrega[$pid] = ($newProntaEntrega[$pid] ?? 0) + $qtd;
                } else {
                    $produzido = $item['produzido'] !== null
                        ? $item['produzido']
                        : ($temProduzidoNormalAtual[$pid] ?? false);

                    if ($produzido) {
                        $newProduzidoNormal[$pid] = ($newProduzidoNormal[$pid] ?? 0) + $qtd;
                    }
                }

                $itensPersistir[] = [
                    'pedido_id' => $pedido->id,
                    'produto_id' => $pid,
                    'quantidade' => $qtd,
                    'valor_unitario' => $item['valor_unitario'],
                    'produzido' => $produzido,
                    'pronta_entrega' => $ehProntaEntrega,
                ];
            }

            if ($pedido->ativo) {
                $todosProdutoIds = array_unique(array_merge(
                    array_keys($oldProntaEntrega),
                    array_keys($newProntaEntrega),
                    array_keys($oldProduzidoNormal),
                    array_keys($newProduzidoNormal)
                ));

                foreach ($todosProdutoIds as $pid) {
                    $qtdAntigaPE = $oldProntaEntrega[$pid] ?? 0;
                    $qtdNovaPE = $newProntaEntrega[$pid] ?? 0;

                    if ($qtdNovaPE > $qtdAntigaPE) {
                        $this->prontaEntregaService->consumir($pid, $qtdNovaPE - $qtdAntigaPE);
                    } elseif ($qtdAntigaPE > $qtdNovaPE) {
                        $this->prontaEntregaService->adicionar($pid, $qtdAntigaPE - $qtdNovaPE, $pedido->id);
                    }

                    $qtdAntigaProd = $oldProduzidoNormal[$pid] ?? 0;
                    $qtdNovaProd = $newProduzidoNormal[$pid] ?? 0;

                    if ($qtdAntigaProd > $qtdNovaProd) {
                        $this->prontaEntregaService->adicionar($pid, $qtdAntigaProd - $qtdNovaProd, $pedido->id);
                    }
                }
            }

            $pedido->update($pedidoPreparado);

            PedidoProduto::where('pedido_id', $pedido->id)->delete();
            foreach ($itensPersistir as $linha) {
                PedidoProduto::create($linha);
            }

            if (!empty($itensPersistir)) {
                $todosProduzidos = $pedido->ativo && collect($itensPersistir)->every(static fn (array $p): bool => $p['produzido']);
                $pedido->produzido = $todosProduzidos;
                $pedido->save();
            }

            if (!empty($dadosEntregaRetirada)) {
                $this->atualizarEntregaRetiradaExistente($pedido, $dadosEntregaRetirada, $tipoEntregaRetirada);
            }

            return $pedido;
        });
    }

    public function pedidoEntregaRetiradaRealizada(Pedido $pedido): bool
    {
        $pedido->loadMissing('entrega_retirada');
        $entregaRetirada = $pedido->entrega_retirada;

        return ($entregaRetirada instanceof Entrega || $entregaRetirada instanceof Retirada)
            && (bool) $entregaRetirada->realizada;
    }

    /**
     * Exclui o pedido ou o inativa caso esteja ativo e já possua itens produzidos
     * (preservando o pedido_origem_id dos itens enviados para Pronta Entrega).
     *
     * @return 'excluido'|'inativado'
     */
    public function excluirPedido(Pedido $pedido): string
    {
        return DB::transaction(function () use ($pedido): string {
            if ($this->pedidoEntregaRetiradaRealizada($pedido)) {
                $acao = $pedido->entrega_retirada instanceof Retirada ? 'retirado' : 'entregue';
                throw new InvalidArgumentException("Não é possível excluir um pedido que já foi {$acao}.");
            }

            if ($pedido->ativo) {
                $possuiItensProduzidos = $pedido->produzido
                    || PedidoProduto::where('pedido_id', $pedido->id)
                        ->where('produzido', true)
                        ->exists();

                if ($possuiItensProduzidos) {
                    $this->inativarPedido($pedido);

                    return 'inativado';
                }
            }

            ProntaEntrega::where('pedido_origem_id', $pedido->id)->update([
                'pedido_origem_id' => null,
            ]);

            $pedido->entrega_retirada?->delete();
            $pedido->produtos()->detach();
            $pedido->delete();

            return 'excluido';
        });
    }

    public function inativarPedido(Pedido $pedido): bool
    {
        return DB::transaction(function () use ($pedido) {
            if ($this->pedidoEntregaRetiradaRealizada($pedido)) {
                $acao = $pedido->entrega_retirada instanceof Retirada ? 'retirado' : 'entregue';
                throw new InvalidArgumentException("Não é possível inativar um pedido que já foi {$acao}.");
            }

            if (!$pedido->ativo) {
                return false;
            }

            $this->prontaEntregaService->enviarItensProduzidosDoPedido($pedido);

            PedidoProduto::where('pedido_id', $pedido->id)->update([
                'produzido' => false,
                'pronta_entrega' => false,
            ]);

            $pedido->produzido = false;
            $pedido->ativo = false;

            return $pedido->save();
        });
    }

    public function ativarPedido(Pedido $pedido): bool
    {
        return DB::transaction(function () use ($pedido) {
            if ($pedido->ativo) {
                return false;
            }

            PedidoProduto::where('pedido_id', $pedido->id)->update([
                'produzido' => false,
                'pronta_entrega' => false,
            ]);

            $pedido->produzido = false;
            $pedido->ativo = true;

            return $pedido->save();
        });
    }

    public function marcarPedidoComoPago(Pedido $pedidoAtualizar): bool
    {
        if ($pedidoAtualizar->pago) {
            return false;
        }

        $pedidoAtualizar->valor_antecipado = round(
            (float) ($pedidoAtualizar->valor_antecipado ?? 0) + (float) ($pedidoAtualizar->valor_restante ?? 0),
            2
        );
        $pedidoAtualizar->valor_restante = 0.0;
        $pedidoAtualizar->estorno = max(
            0.0,
            round((float) $pedidoAtualizar->valor_antecipado - (float) $pedidoAtualizar->valor_total, 2)
        );
        $pedidoAtualizar->pago = true;

        return $pedidoAtualizar->save();
    }

    public function marcarPedidoComoProduzido(Pedido $pedido): bool
    {
        if ($pedido->produzido) {
            return false;
        }

        $pedido->produzido = true;
        $salvo = $pedido->save();

        $pedido->load('produtos');
        if ($pedido->produtos->isNotEmpty()) {
            $pedido->produtos()->updateExistingPivot($pedido->produtos->pluck('id'), [
                'produzido' => true,
            ]);
        }

        return $salvo;
    }

    public function marcarEntregaRetiradaComoRealizada(Pedido $pedido): bool
    {
        $entregaRetirada = $pedido->entrega_retirada;

        if (!($entregaRetirada instanceof Entrega || $entregaRetirada instanceof Retirada)) {
            return false;
        }

        if ($entregaRetirada->realizada) {
            return false;
        }

        $entregaRetirada->realizada = true;

        return $entregaRetirada->save();
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function atualizarEntregaRetiradaExistente(Pedido $pedido, array $dados, ?string $tipo = null): void
    {
        $modalidade = $this->resolverModalidadeEntregaRetirada($dados, $tipo);
        if ($modalidade === null) {
            return;
        }

        $atual = $pedido->entrega_retirada;
        $realizadaAtual = ($atual instanceof Entrega || $atual instanceof Retirada)
            ? (bool) $atual->realizada
            : false;

        $atributos = $this->montarAtributosEntregaRetirada($dados, $modalidade, $realizadaAtual);

        if ($modalidade === 'retirada' && $atual instanceof Retirada) {
            $atual->update($atributos);

            return;
        }

        if (($modalidade === 'uber' || $modalidade === 'entrega') && $atual instanceof Entrega) {
            $atual->update($atributos);

            return;
        }

        $novoRegistro = $modalidade === 'retirada'
            ? Retirada::create($atributos)
            : Entrega::create($atributos);

        $pedido->entrega_retirada()->associate($novoRegistro);
        $pedido->save();

        $atual?->delete();
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function resolverModalidadeEntregaRetirada(array $dados, ?string $tipo = null): ?string
    {
        if (in_array($tipo, ['uber', 'entrega', 'retirada'], true)) {
            return $tipo;
        }

        if (!empty($dados['entregador_id'])) {
            return 'entrega';
        }

        if (!empty($dados['bairro_id']) || !empty($dados['rua']) || (isset($dados['valor_uber']) && $dados['valor_uber'] !== '')) {
            return 'uber';
        }

        if (!empty($dados['bairro'])) {
            return 'retirada';
        }

        return null;
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function montarAtributosEntregaRetirada(array $dados, string $modalidade, bool $realizada): array
    {
        $data = !empty($dados['data']) ? $dados['data'] : null;
        $periodo = !empty($dados['periodo']) ? $dados['periodo'] : null;
        $horas = !empty($dados['horas']) ? $dados['horas'] : null;

        if ($modalidade === 'retirada') {
            return [
                'bairro' => trim((string) ($dados['bairro'] ?? '')),
                'data' => $data,
                'periodo' => $periodo,
                'horas' => $horas,
                'realizada' => $realizada,
            ];
        }

        if ($modalidade === 'uber') {
            $valorUber = isset($dados['valor_uber']) && $dados['valor_uber'] !== ''
                ? round($this->normalizarValorMonetario($dados['valor_uber']), 2)
                : null;
            if ($valorUber !== null && $valorUber <= 0.0) {
                $valorUber = null;
            }

            return [
                'bairro_id' => !empty($dados['bairro_id']) ? (int) $dados['bairro_id'] : null,
                'rua' => !empty($dados['rua']) ? trim((string) $dados['rua']) : null,
                'numero' => !empty($dados['numero']) ? trim((string) $dados['numero']) : null,
                'valor_uber' => $valorUber,
                'entregador_id' => null,
                'data' => $data,
                'periodo' => $periodo,
                'horas' => $horas,
                'realizada' => $realizada,
            ];
        }

        return [
            'entregador_id' => !empty($dados['entregador_id']) ? (int) $dados['entregador_id'] : null,
            'bairro_id' => null,
            'rua' => null,
            'numero' => null,
            'valor_uber' => null,
            'data' => $data,
            'periodo' => $periodo,
            'horas' => $horas,
            'realizada' => $realizada,
        ];
    }

    private function normalizarValorMonetario(mixed $valor): float
    {
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }

        if (!is_string($valor)) {
            return 0.0;
        }

        $limpo = trim(str_replace(['R$', ' '], '', $valor));
        if ($limpo === '') {
            return 0.0;
        }

        if (str_contains($limpo, ',')) {
            $limpo = str_replace('.', '', $limpo);
            $limpo = str_replace(',', '.', $limpo);
        }

        return is_numeric($limpo) ? (float) $limpo : 0.0;
    }
}
