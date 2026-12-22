<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
    <style>
        @page {
            margin: 18px 20px 22px 20px;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }

        .doc-header {
            background-color: #212529;
            color: #ffffff;
            padding: 10px 14px;
            border-radius: 6px;
            margin-bottom: 12px;
        }

        .doc-header-table {
            width: 100%;
            border-collapse: collapse;
        }

        .doc-title {
            font-size: 13px;
            font-weight: bold;
            letter-spacing: 0.3px;
            margin: 0;
        }

        .doc-subtitle {
            font-size: 8px;
            color: #cbd5e1;
            margin-top: 3px;
        }

        .doc-meta {
            text-align: right;
            font-size: 8px;
            color: #cbd5e1;
            vertical-align: top;
        }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #cbd5e1;
        }

        .report-table thead {
            display: table-header-group;
        }

        .report-table th {
            background-color: #f1f5f9;
            color: #334155;
            font-size: 8.2px;
            font-weight: bold;
            padding: 7px 6px;
            border-bottom: 1.5px solid #cbd5e1;
            border-right: 1px solid #e2e8f0;
            text-align: center;
            white-space: nowrap;
        }

        .report-table th:last-child,
        .report-table td:last-child {
            border-right: none;
        }

        .report-table td {
            padding: 6px;
            border-bottom: 1px solid #e2e8f0;
            border-right: 1px solid #f1f5f9;
            font-size: 8.6px;
            vertical-align: middle;
            text-align: center;
        }

        .report-table tbody tr {
            page-break-inside: avoid;
        }

        .report-table tbody tr:nth-child(even):not(.total-row) {
            background-color: #f8fafc;
        }

        .text-start {
            text-align: left !important;
        }

        .text-end {
            text-align: right !important;
            white-space: nowrap;
        }

        .text-muted {
            color: #64748b;
        }

        .text-dark {
            color: #0f172a;
        }

        .text-success {
            color: #15803d;
        }

        .fw-bold {
            font-weight: bold;
        }

        .badge {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 10px;
            font-size: 7.6px;
            font-weight: bold;
            border: 1px solid transparent;
        }

        .badge-success {
            background-color: #dcfce7;
            color: #166534;
            border-color: #86efac;
        }

        .badge-warning {
            background-color: #fef3c7;
            color: #92400e;
            border-color: #fcd34d;
        }

        .total-row td {
            background-color: #f1f5f9 !important;
            border-top: 1.5px solid #94a3b8;
            border-bottom: none;
            font-weight: bold;
            color: #0f172a;
            padding: 7px 6px;
        }

        .empty-row td {
            padding: 20px;
            color: #64748b;
            font-size: 9.5px;
        }
    </style>
</head>
<body>
    @php
        $formatarMoeda = static function (float $valor): string {
            return 'R$ ' . number_format($valor, 2, ',', '.');
        };

        $formatarMoedaOuTraco = static function (mixed $valor, bool $ocultarZero = false) use ($formatarMoeda): string {
            if ($valor === null || $valor === '') {
                return '-';
            }
            $num = (float) $valor;
            if ($ocultarZero && $num <= 0.0) {
                return '-';
            }
            return $formatarMoeda($num);
        };

        $textoOuTraco = static function (mixed $valor): string {
            if ($valor === null || trim((string) $valor) === '') {
                return '-';
            }
            return (string) $valor;
        };
    @endphp

    <div class="doc-header">
        <table class="doc-header-table">
            <tr>
                <td>
                    <div class="doc-title">{{ $titulo }}</div>
                    <div class="doc-subtitle">{{ $filtrosTexto }}</div>
                </td>
                <td class="doc-meta">
                    Gerado em {{ $geradoEm }}
                </td>
            </tr>
        </table>
    </div>

    @if ($aba === 'pedidos')
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 7%;">Nº Pedido</th>
                    <th class="text-start" style="width: 17%;">Cliente</th>
                    <th class="text-start" style="width: 13%;">Vendedor</th>
                    <th style="width: 8%;">Pagamento</th>
                    <th style="width: 5%;">Qtd</th>
                    <th class="text-end" style="width: 9%;">Valor Produtos</th>
                    <th class="text-end" style="width: 8%;">Valor Uber</th>
                    <th class="text-end" style="width: 8%;">Valor Pago</th>
                    <th class="text-end" style="width: 9%;">Valor Restante</th>
                    <th class="text-end" style="width: 7%;">Troco</th>
                    <th class="text-end" style="width: 9%;">Valor Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pedidos as $pedido)
                    <tr>
                        <td class="fw-bold text-dark">#{{ $pedido['id'] }}</td>
                        <td class="text-start">{{ $textoOuTraco($pedido['cliente'] ?? null) }}</td>
                        <td class="text-start text-muted">{{ $textoOuTraco($pedido['vendedor'] ?? null) }}</td>
                        <td>
                            <span class="badge {{ !empty($pedido['pago']) ? 'badge-success' : 'badge-warning' }}">
                                {{ !empty($pedido['pago']) ? 'Pago' : 'Pendente' }}
                            </span>
                        </td>
                        <td class="fw-bold">{{ $pedido['quantidade_itens'] ?? '-' }}</td>
                        <td class="text-end">{{ $formatarMoedaOuTraco($pedido['valor_produtos'] ?? 0, false) }}</td>
                        <td class="text-end">{{ $formatarMoedaOuTraco($pedido['valor_uber'] ?? null, true) }}</td>
                        <td class="text-end">{{ $formatarMoedaOuTraco($pedido['valor_antecipado'] ?? null, true) }}</td>
                        <td class="text-end">{{ $formatarMoedaOuTraco($pedido['valor_restante'] ?? null, true) }}</td>
                        <td class="text-end">{{ $formatarMoedaOuTraco($pedido['troco'] ?? null, true) }}</td>
                        <td class="text-end fw-bold text-success">{{ $formatarMoedaOuTraco($pedido['valor_total'] ?? 0, false) }}</td>
                    </tr>
                @empty
                    <tr class="empty-row">
                        <td colspan="11">Nenhum pedido encontrado com os filtros selecionados.</td>
                    </tr>
                @endforelse
                <tr class="total-row">
                    <td colspan="4" class="text-start">Total ({{ count($pedidos) }} pedido(s))</td>
                    <td>{{ $totaisPedidos['quantidade_itens'] }}</td>
                    <td class="text-end">{{ $formatarMoeda($totaisPedidos['valor_produtos']) }}</td>
                    <td class="text-end">{{ $formatarMoeda($totaisPedidos['valor_uber']) }}</td>
                    <td class="text-end">{{ $formatarMoeda($totaisPedidos['valor_antecipado']) }}</td>
                    <td class="text-end">{{ $formatarMoeda($totaisPedidos['valor_restante']) }}</td>
                    <td class="text-end">{{ $formatarMoeda($totaisPedidos['troco']) }}</td>
                    <td class="text-end">{{ $formatarMoeda($totaisPedidos['valor_total']) }}</td>
                </tr>
            </tbody>
        </table>
    @else
        <table class="report-table">
            <thead>
                <tr>
                    <th class="text-start" style="width: 28%;">Tipo de Produto</th>
                    <th class="text-start" style="width: 38%;">Sabor</th>
                    <th style="width: 18%;">Tamanho</th>
                    <th style="width: 16%;">Quantidade</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sobremesas as $item)
                    <tr>
                        <td class="text-start">{{ $textoOuTraco($item['tipo_produto'] ?? null) }}</td>
                        <td class="text-start fw-bold text-dark">{{ $textoOuTraco($item['sabor'] ?? null) }}</td>
                        <td>{{ $textoOuTraco($item['tamanho'] ?? null) }}</td>
                        <td class="fw-bold">{{ $item['quantidade'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr class="empty-row">
                        <td colspan="4">Nenhuma sobremesa encontrada com os filtros selecionados.</td>
                    </tr>
                @endforelse
                <tr class="total-row">
                    <td colspan="3" class="text-start">Total</td>
                    <td>{{ $totalQuantidadeSobremesas }}</td>
                </tr>
            </tbody>
        </table>
    @endif
</body>
</html>
