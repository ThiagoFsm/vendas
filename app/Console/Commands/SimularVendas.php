<?php

namespace App\Console\Commands;

use App\Models\Bairro;
use App\Models\Cliente;
use App\Models\Produto;
use App\Models\Vendedor;
use App\Services\PedidoService;
use Faker\Factory as FakerFactory;
use Faker\Generator as FakerGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SimularVendas extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'simular:vendas {--quantidade=50 : Quantidade de clientes e pedidos a gerar}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cria clientes e pedidos aleatórios (entregas, retiradas e uber) usando apenas produtos ativos';

    /**
     * Execute the console command.
     */
    public function handle(PedidoService $pedidoService): int
    {
        $quantidade = (int) $this->option('quantidade');
        if ($quantidade < 1) {
            $this->error('A quantidade deve ser um número inteiro maior ou igual a 1.');

            return self::FAILURE;
        }

        if (!Schema::hasColumn('entregas', 'origem')) {
            $this->error("A coluna 'origem' ainda não existe na tabela 'entregas'. Execute 'php artisan migrate' antes de simular vendas.");

            return self::FAILURE;
        }

        $produtosAtivos = Produto::query()
            ->with(['tipoProduto', 'sabor', 'tamanho'])
            ->where('ativo', true)
            ->whereHas('tipoProduto', static fn ($query) => $query->where('ativo', true))
            ->whereHas('sabor', static fn ($query) => $query->where('ativo', true))
            ->whereHas('tamanho', static fn ($query) => $query->where('ativo', true))
            ->get();

        if ($produtosAtivos->isEmpty()) {
            $this->error('Nenhum produto ativo encontrado no sistema.');

            return self::FAILURE;
        }

        $vendedorIds = Vendedor::query()->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        if (empty($vendedorIds)) {
            $this->error('Nenhum vendedor cadastrado no sistema.');

            return self::FAILURE;
        }

        $bairroIds = Bairro::query()->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        if (empty($bairroIds)) {
            $this->error('Nenhum bairro cadastrado no sistema.');

            return self::FAILURE;
        }

        $faker = FakerFactory::create('pt_BR');
        $nomesUsados = Cliente::query()
            ->pluck('nome')
            ->map(static fn (string $nome): string => mb_strtolower(trim($nome)))
            ->flip()
            ->all();

        $modalidades = $this->gerarListaModalidades($quantidade);

        $resumo = [
            'clientes' => 0,
            'pedidos' => 0,
            'entrega' => 0,
            'retirada' => 0,
            'uber' => 0,
            'origem_jacy' => 0,
            'origem_tiradentes' => 0,
            'pago_exato' => 0,
            'pago_com_troco' => 0,
            'parcial' => 0,
            'aguardando_confirmacao' => 0,
            'total_itens' => 0,
            'valor_total' => 0.0,
        ];

        $this->info("Gerando {$quantidade} clientes e {$quantidade} pedidos simulados...");

        try {
            DB::transaction(function () use (
                $quantidade,
                $modalidades,
                $produtosAtivos,
                $vendedorIds,
                $bairroIds,
                $faker,
                &$nomesUsados,
                &$resumo,
                $pedidoService
            ): void {
                for ($i = 0; $i < $quantidade; $i++) {
                    $nomeCliente = $this->gerarNomeClienteUnico($faker, $nomesUsados);
                    $vendedorId = $vendedorIds[array_rand($vendedorIds)];
                    $modalidade = $modalidades[$i];

                    $itensRaw = $this->sortearItensPedido($produtosAtivos);
                    $produtosPreparados = $pedidoService->prepararProdutosSalvar($itensRaw);

                    $dadosEntregaRetirada = $this->montarDadosEntregaRetirada(
                        $modalidade,
                        $vendedorIds,
                        $bairroIds,
                        $faker,
                    );

                    $valorProdutosPrevisto = 0.0;
                    foreach ($produtosPreparados as $item) {
                        $valorProdutosPrevisto += $item['valor_unitario'] * $item['quantidade'];
                    }

                    $valorUber = $modalidade === 'uber' && isset($dadosEntregaRetirada['valor_uber'])
                        ? (float) $dadosEntregaRetirada['valor_uber']
                        : 0.0;

                    $valorTotalPrevisto = round($valorProdutosPrevisto + $valorUber, 2);
                    $valorAntecipado = $this->sortearValorAntecipado($valorTotalPrevisto);

                    $dadosCliente = [
                        'nome' => $nomeCliente,
                        'vendedor_id' => $vendedorId,
                    ];

                    $payloadPedido = [
                        'cliente' => $dadosCliente,
                        'tipo_entrega_retirada' => $modalidade,
                        'entrega_retirada' => $dadosEntregaRetirada,
                        'valor_antecipado' => $valorAntecipado,
                    ];

                    $pedidoPreparado = $pedidoService->prepararPedidoSalvar($payloadPedido, $produtosPreparados);
                    if ($pedidoPreparado === null) {
                        continue;
                    }

                    $pedido = $pedidoService->salvarPedido(
                        $pedidoPreparado,
                        $dadosEntregaRetirada,
                        $modalidade,
                        $produtosPreparados,
                        $dadosCliente,
                    );

                    $resumo['clientes']++;
                    $resumo['pedidos']++;
                    $resumo[$modalidade]++;
                    if ($modalidade === 'entrega' || $modalidade === 'uber') {
                        if (($dadosEntregaRetirada['origem'] ?? null) === 'Jacy') {
                            $resumo['origem_jacy']++;
                        } elseif (($dadosEntregaRetirada['origem'] ?? null) === 'Tiradentes') {
                            $resumo['origem_tiradentes']++;
                        }
                    }
                    $resumo['total_itens'] += (int) $pedido->quantidade_itens;
                    $resumo['valor_total'] = round($resumo['valor_total'] + (float) $pedido->valor_total, 2);

                    if ($pedido->pago && (float) $pedido->troco > 0.0) {
                        $resumo['pago_com_troco']++;
                    } elseif ($pedido->pago) {
                        $resumo['pago_exato']++;
                    } elseif ((float) $pedido->valor_antecipado > 0.0) {
                        $resumo['parcial']++;
                    } else {
                        $resumo['aguardando_confirmacao']++;
                    }
                }
            });
        } catch (Throwable $e) {
            $this->error('Erro ao simular vendas: '.$e->getMessage());

            return self::FAILURE;
        }

        $tiposUsados = $produtosAtivos
            ->pluck('tipoProduto.descricao')
            ->filter()
            ->unique()
            ->implode(', ');

        $this->newLine();
        $this->info('Simulação concluída com sucesso!');
        $this->table(
            ['Indicador', 'Quantidade / Valor'],
            [
                ['Clientes criados', (string) $resumo['clientes']],
                ['Pedidos criados', (string) $resumo['pedidos']],
                ['Tipos de produtos utilizados', $tiposUsados !== '' ? $tiposUsados : '-'],
                ['Entregas (entregador)', (string) $resumo['entrega']],
                ['Retiradas (Jacy / Tiradentes)', (string) $resumo['retirada']],
                ['Entregas via Uber', (string) $resumo['uber']],
                ['Saídas de Jacy (Entrega + Uber)', (string) $resumo['origem_jacy']],
                ['Saídas de Tiradentes (Entrega + Uber)', (string) $resumo['origem_tiradentes']],
                ['Pagos integralmente', (string) $resumo['pago_exato']],
                ['Pagos com troco', (string) $resumo['pago_com_troco']],
                ['Pagamento parcial (sinal)', (string) $resumo['parcial']],
                ['Aguardando confirmação (sem sinal)', (string) $resumo['aguardando_confirmacao']],
                ['Total de itens vendidos', (string) $resumo['total_itens']],
                ['Valor total simulado', 'R$ '.number_format($resumo['valor_total'], 2, ',', '.')],
            ],
        );

        return self::SUCCESS;
    }

    /**
     * @return list<'entrega'|'retirada'|'uber'>
     */
    private function gerarListaModalidades(int $quantidade): array
    {
        $base = ['entrega', 'retirada', 'uber'];
        $lista = [];

        for ($i = 0; $i < $quantidade; $i++) {
            $lista[] = $base[$i % 3];
        }

        shuffle($lista);

        return $lista;
    }

    /**
     * @param  array<string, int>  $nomesUsados
     */
    private function gerarNomeClienteUnico(FakerGenerator $faker, array &$nomesUsados): string
    {
        for ($tentativa = 0; $tentativa < 30; $tentativa++) {
            $primeiroNome = $faker->firstName();
            $sobrenome = $faker->lastName();

            if (random_int(1, 100) <= 35) {
                $segundoSobrenome = $faker->lastName();
                $nome = trim("{$primeiroNome} {$sobrenome} {$segundoSobrenome}");
            } else {
                $nome = trim("{$primeiroNome} {$sobrenome}");
            }

            $chave = mb_strtolower($nome);
            if (!array_key_exists($chave, $nomesUsados)) {
                $nomesUsados[$chave] = 1;

                return $nome;
            }
        }

        $fallback = trim($faker->firstName().' '.$faker->lastName()).' '.random_int(10, 99);
        $nomesUsados[mb_strtolower($fallback)] = 1;

        return $fallback;
    }

    /**
     * @param  Collection<int, Produto>  $produtosAtivos
     * @return list<array{produto_id: int, quantidade: int, pronta_entrega: bool}>
     */
    private function sortearItensPedido(Collection $produtosAtivos): array
    {
        $sorteioQtdItens = random_int(1, 100);
        if ($sorteioQtdItens <= 45) {
            $qtdItensDistintos = 1;
        } elseif ($sorteioQtdItens <= 80) {
            $qtdItensDistintos = 2;
        } elseif ($sorteioQtdItens <= 95) {
            $qtdItensDistintos = 3;
        } else {
            $qtdItensDistintos = 4;
        }

        $qtdItensDistintos = min($qtdItensDistintos, $produtosAtivos->count());
        $selecionados = $produtosAtivos->random($qtdItensDistintos);

        $itens = [];
        foreach ($selecionados as $produto) {
            $sorteioQtd = random_int(1, 100);
            if ($sorteioQtd <= 70) {
                $qtd = 1;
            } elseif ($sorteioQtd <= 95) {
                $qtd = 2;
            } else {
                $qtd = 3;
            }

            $itens[] = [
                'produto_id' => (int) $produto->id,
                'quantidade' => $qtd,
                'pronta_entrega' => false,
            ];
        }

        return $itens;
    }

    /**
     * @param  list<int>  $vendedorIds
     * @param  list<int>  $bairroIds
     * @return array<string, mixed>
     */
    private function montarDadosEntregaRetirada(
        string $modalidade,
        array $vendedorIds,
        array $bairroIds,
        FakerGenerator $faker,
    ): array {
        $periodos = ['Manhã', 'Tarde', 'Noite'];
        $periodo = $periodos[array_rand($periodos)];

        $horariosPorPeriodo = [
            'Manhã' => ['08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30'],
            'Tarde' => ['13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '17:30'],
            'Noite' => ['18:00', '18:30', '19:00', '19:30', '20:00', '20:30', '21:00'],
        ];

        $horasLista = $horariosPorPeriodo[$periodo];
        $horas = random_int(1, 100) <= 80 ? $horasLista[array_rand($horasLista)] : null;
        $data = now()->addDays(random_int(0, 5))->format('Y-m-d');

        $locais = ['Jacy', 'Tiradentes'];

        if ($modalidade === 'retirada') {
            return [
                'bairro' => $locais[array_rand($locais)],
                'data' => $data,
                'periodo' => $periodo,
                'horas' => $horas,
            ];
        }

        if ($modalidade === 'uber') {
            $valoresUber = [10.00, 12.00, 15.00, 18.00, 20.00, 22.00, 25.00, 30.00];
            $valorUber = random_int(1, 100) <= 85 ? $valoresUber[array_rand($valoresUber)] : null;

            return [
                'origem' => $locais[array_rand($locais)],
                'bairro_id' => $bairroIds[array_rand($bairroIds)],
                'rua' => $faker->streetName(),
                'numero' => (string) random_int(15, 2490),
                'valor_uber' => $valorUber,
                'data' => $data,
                'periodo' => $periodo,
                'horas' => $horas,
            ];
        }

        return [
            'origem' => $locais[array_rand($locais)],
            'entregador_id' => $vendedorIds[array_rand($vendedorIds)],
            'bairro_id' => $bairroIds[array_rand($bairroIds)],
            'rua' => $faker->streetName(),
            'numero' => (string) random_int(15, 2490),
            'data' => $data,
            'periodo' => $periodo,
            'horas' => $horas,
        ];
    }

    private function sortearValorAntecipado(float $valorTotal): float
    {
        if ($valorTotal <= 0.0) {
            return 0.0;
        }

        $sorteio = random_int(1, 100);

        // 25% sem sinal (Aguardando confirmação)
        if ($sorteio <= 25) {
            return 0.0;
        }

        // 35% pagamento parcial (sinal)
        if ($sorteio <= 60) {
            $metadeArredondada = round(($valorTotal * 0.5) / 5) * 5;
            $sinal = max(10.0, min($valorTotal - 5.0, $metadeArredondada));

            return $sinal < $valorTotal ? round($sinal, 2) : 0.0;
        }

        // 30% pago integralmente
        if ($sorteio <= 90) {
            return round($valorTotal, 2);
        }

        // 10% pago com troco
        $extras = [5.00, 10.00, 15.00, 20.00];
        $extra = $extras[array_rand($extras)];

        return round($valorTotal + $extra, 2);
    }
}
