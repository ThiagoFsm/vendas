<?php

namespace App\Http\Controllers;

use App\Models\Vendedor;
use App\Services\RelatorioService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RelatorioController extends Controller
{
    public function __construct(
        private readonly RelatorioService $relatorioService
    ) {
    }

    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json($this->relatorioService->obterDados());
        }

        return view('relatorios.index');
    }

    /**
     * Exporta a tabela da aba ativa de Relatórios (Pedidos ou Sobremesas) em PDF,
     * respeitando os filtros aplicados na tela.
     */
    public function exportarPdf(Request $request): Response
    {
        $aba = $request->input('aba') === 'sobremesas' ? 'sobremesas' : 'pedidos';

        if ($aba === 'sobremesas') {
            $termo = trim((string) $request->input('termo', ''));
            $sabor = trim((string) $request->input('sabor', ''));
            $tamanho = trim((string) $request->input('tamanho', ''));
            $sobremesas = $this->relatorioService->relatorioSobremesasFiltradas([
                'termo' => $termo,
                'sabor' => $sabor,
                'tamanho' => $tamanho,
            ]);

            $totalQuantidade = array_reduce(
                $sobremesas,
                static fn (int $acc, array $item): int => $acc + (int) ($item['quantidade'] ?? 0),
                0
            );

            $filtrosAplicados = ['Pedidos ativos'];
            if ($sabor !== '') {
                $filtrosAplicados[] = "Sabor: {$sabor}";
            }
            if ($tamanho !== '') {
                $filtrosAplicados[] = "Tamanho: {$tamanho}";
            }
            if ($termo !== '') {
                $filtrosAplicados[] = 'Busca: "' . $termo . '"';
            }

            $pdf = Pdf::loadView('relatorios.pdf', [
                'aba' => 'sobremesas',
                'titulo' => 'RELATÓRIO DE SOBREMESAS',
                'filtrosTexto' => implode(' • ', $filtrosAplicados),
                'geradoEm' => now()->format('d/m/Y H:i'),
                'sobremesas' => $sobremesas,
                'totalQuantidadeSobremesas' => $totalQuantidade,
            ])->setPaper('a4', 'portrait');

            return $pdf->download('relatorio-sobremesas-' . now()->format('Y-m-d_H-i') . '.pdf');
        }

        $filtros = $request->only(['termo', 'vendedor_id', 'pagamento']);
        $pedidos = $this->relatorioService->relatorioPedidosFiltrados($filtros);

        $totais = [
            'quantidade_itens' => 0,
            'valor_produtos' => 0.0,
            'valor_uber' => 0.0,
            'valor_antecipado' => 0.0,
            'valor_restante' => 0.0,
            'troco' => 0.0,
            'valor_total' => 0.0,
        ];

        foreach ($pedidos as $pedido) {
            $totais['quantidade_itens'] += (int) ($pedido['quantidade_itens'] ?? 0);
            $totais['valor_produtos'] = round($totais['valor_produtos'] + (float) ($pedido['valor_produtos'] ?? 0), 2);
            $totais['valor_uber'] = round($totais['valor_uber'] + (float) ($pedido['valor_uber'] ?? 0), 2);
            $totais['valor_antecipado'] = round($totais['valor_antecipado'] + (float) ($pedido['valor_antecipado'] ?? 0), 2);
            $totais['valor_restante'] = round($totais['valor_restante'] + (float) ($pedido['valor_restante'] ?? 0), 2);
            $totais['troco'] = round($totais['troco'] + (float) ($pedido['troco'] ?? 0), 2);
            $totais['valor_total'] = round($totais['valor_total'] + (float) ($pedido['valor_total'] ?? 0), 2);
        }

        $filtrosAplicados = ['Pedidos ativos'];
        if (!empty($filtros['vendedor_id'])) {
            $vendedorFiltro = Vendedor::find((int) $filtros['vendedor_id']);
            if ($vendedorFiltro) {
                $filtrosAplicados[] = "Vendedor: {$vendedorFiltro->nome}";
            }
        }
        if (!empty($filtros['pagamento'])) {
            $filtrosAplicados[] = match ((string) $filtros['pagamento']) {
                'pago' => 'Pagamento: Pago',
                'pendente' => 'Pagamento: Pendente',
                default => '',
            };
        }
        if (!empty($filtros['termo'])) {
            $filtrosAplicados[] = 'Busca: "' . trim((string) $filtros['termo']) . '"';
        }

        $pdf = Pdf::loadView('relatorios.pdf', [
            'aba' => 'pedidos',
            'titulo' => 'RELATÓRIO DE PEDIDOS',
            'filtrosTexto' => implode(' • ', array_filter($filtrosAplicados)),
            'geradoEm' => now()->format('d/m/Y H:i'),
            'pedidos' => $pedidos,
            'totaisPedidos' => $totais,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('relatorio-pedidos-' . now()->format('Y-m-d_H-i') . '.pdf');
    }
}
