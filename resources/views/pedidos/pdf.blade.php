<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Conferência Geral de Pedidos</title>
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

        /* Cabeçalho do Documento */
        .doc-header {
            background-color: #212529;
            color: #ffffff;
            padding: 10px 14px;
            border-radius: 6px;
            margin-bottom: 10px;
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

        /* Faixa de Resumo Rápido */
        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 10px -6px;
        }

        .kpi-box {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            padding: 6px 8px;
            text-align: center;
        }

        .kpi-label {
            font-size: 7.2px;
            text-transform: uppercase;
            color: #64748b;
            font-weight: bold;
            display: block;
            margin-bottom: 2px;
        }

        .kpi-value {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
        }

        .kpi-value-success {
            color: #15803d;
        }

        /* Card de Pedido */
        .pedido-card {
            border: 1px solid #cbd5e1;
            border-left: 4px solid #2c3e50;
            border-radius: 6px;
            margin-bottom: 9px;
            page-break-inside: avoid;
            overflow: hidden;
        }

        .pedido-card.is-inativo {
            border-left-color: #94a3b8;
            opacity: 0.85;
        }

        .card-top {
            background-color: #f1f5f9;
            border-bottom: 1px solid #cbd5e1;
            padding: 6px 10px;
        }

        .card-top-table {
            width: 100%;
            border-collapse: collapse;
        }

        .pedido-num {
            display: inline-block;
            background-color: #2c3e50;
            color: #ffffff;
            font-weight: bold;
            font-size: 9px;
            padding: 2px 6px;
            border-radius: 4px;
            margin-right: 6px;
        }

        .cliente-nome {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
        }

        .vendedor-info {
            font-size: 8px;
            color: #475569;
            margin-left: 6px;
        }

        .pills-cell {
            text-align: right;
            vertical-align: middle;
            white-space: nowrap;
        }

        .pill {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 7.6px;
            font-weight: bold;
            margin-left: 3px;
            border: 1px solid transparent;
        }

        .pill-success {
            background-color: #dcfce7;
            color: #166534;
            border-color: #86efac;
        }

        .pill-warning {
            background-color: #fef3c7;
            color: #92400e;
            border-color: #fcd34d;
        }

        .pill-danger {
            background-color: #fee2e2;
            color: #b91c1c;
            border-color: #fca5a5;
        }

        .pill-primary {
            background-color: #dbeafe;
            color: #1d4ed8;
            border-color: #93c5fd;
        }

        .pill-info {
            background-color: #e0f2fe;
            color: #075985;
            border-color: #7dd3fc;
        }

        .pill-dark {
            background-color: #212529;
            color: #ffffff;
            border-color: #212529;
        }

        .pill-neutral {
            background-color: #e2e8f0;
            color: #334155;
            border-color: #cbd5e1;
        }

        /* Corpo em 2 colunas */
        .card-body-table {
            width: 100%;
            border-collapse: collapse;
        }

        .col-itens {
            width: 57%;
            padding: 7px 10px;
            vertical-align: top;
            background-color: #ffffff;
        }

        .col-logistica {
            width: 43%;
            padding: 7px 10px;
            vertical-align: top;
            background-color: #f8fafc;
            border-left: 1px solid #e2e8f0;
        }

        .secao-titulo {
            font-size: 7.4px;
            font-weight: bold;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.3px;
            margin-bottom: 4px;
        }

        .itens-table {
            width: 100%;
            border-collapse: collapse;
        }

        .itens-table td {
            padding: 2px 0;
            font-size: 8.6px;
            vertical-align: top;
            border-bottom: 1px dotted #e2e8f0;
        }

        .itens-table tr:last-child td {
            border-bottom: none;
        }

        .item-qtd {
            width: 24px;
            font-weight: bold;
            color: #0f172a;
        }

        .item-sub {
            width: 66px;
            text-align: right;
            font-weight: bold;
            color: #1e293b;
            white-space: nowrap;
        }

        .tag-pe {
            font-size: 7px;
            background-color: #dbeafe;
            color: #1d4ed8;
            padding: 1px 4px;
            border-radius: 3px;
            font-weight: bold;
            margin-left: 3px;
        }

        .fin-bar {
            margin-top: 6px;
            padding-top: 5px;
            border-top: 1px solid #cbd5e1;
            width: 100%;
            border-collapse: collapse;
        }

        .fin-bar td {
            font-size: 8.2px;
            color: #475569;
        }

        .fin-total {
            text-align: right;
            font-size: 9.5px !important;
            font-weight: bold;
            color: #0f172a !important;
        }

        .log-bloco {
            margin-bottom: 5px;
        }

        .log-bloco:last-child {
            margin-bottom: 0;
        }

        .log-label {
            font-size: 7.4px;
            text-transform: uppercase;
            color: #64748b;
            font-weight: bold;
            display: block;
        }

        .log-valor {
            font-size: 8.7px;
            color: #0f172a;
            font-weight: bold;
            line-height: 1.35;
        }

        .log-valor-normal {
            font-size: 8.5px;
            color: #1e293b;
            line-height: 1.35;
        }

        /* Rodapé Consolidado */
        .resumo-final {
            background-color: #212529;
            color: #ffffff;
            border-radius: 6px;
            padding: 8px 12px;
            margin-top: 10px;
            page-break-inside: avoid;
        }

        .resumo-final table {
            width: 100%;
            border-collapse: collapse;
        }

        .resumo-final td {
            font-size: 8.5px;
            color: #e2e8f0;
            vertical-align: middle;
        }

        .resumo-final strong {
            color: #ffffff;
        }

        .vazio-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 24px;
            text-align: center;
            color: #64748b;
            font-size: 10px;
        }
    </style>
</head>
<body>
    <!-- Cabeçalho -->
    <div class="doc-header">
        <table class="doc-header-table">
            <tr>
                <td>
                    <div class="doc-title">CONFERÊNCIA GERAL DE PEDIDOS</div>
                    <div class="doc-subtitle">{{ $filtrosTexto }}</div>
                </td>
                <td class="doc-meta">
                    Gerado em {{ $geradoEm }}
                </td>
            </tr>
        </table>
    </div>

    <!-- Resumo Rápido -->
    <table class="kpi-table">
        <tr>
            <td style="width: 18%;">
                <div class="kpi-box">
                    <span class="kpi-label">Pedidos</span>
                    <span class="kpi-value">{{ $resumo['total_pedidos'] }}</span>
                </div>
            </td>
            <td style="width: 16%;">
                <div class="kpi-box">
                    <span class="kpi-label">Unidades</span>
                    <span class="kpi-value">{{ $resumo['total_qtd'] }}</span>
                </div>
            </td>
            <td style="width: 24%;">
                <div class="kpi-box">
                    <span class="kpi-label">Valor Total</span>
                    <span class="kpi-value kpi-value-success">R$ {{ number_format($resumo['total_valor'], 2, ',', '.') }}</span>
                </div>
            </td>
            <td style="width: 22%;">
                <div class="kpi-box">
                    <span class="kpi-label">Produção</span>
                    <span class="kpi-value" style="font-size: 8.5px;">
                        {{ $resumo['prontos'] }} Prontos &bull; {{ $resumo['em_preparo'] }} Prep &bull; {{ $resumo['pendentes'] }} Pend
                    </span>
                </div>
            </td>
            <td style="width: 20%;">
                <div class="kpi-box">
                    <span class="kpi-label">Envios</span>
                    <span class="kpi-value" style="font-size: 8.5px;">
                        {{ $resumo['entregas'] }} Entregas &bull; {{ $resumo['retiradas'] }} Retiradas
                    </span>
                </div>
            </td>
        </tr>
    </table>

    <!-- Lista de Fichas / Cards de Pedidos -->
    @if (empty($linhas))
        <div class="vazio-box">
            Nenhum pedido encontrado para os filtros selecionados.
        </div>
    @else
        @foreach ($linhas as $linha)
            <div class="pedido-card {{ !$linha['ativo'] ? 'is-inativo' : '' }}">
                <div class="card-top">
                    <table class="card-top-table">
                        <tr>
                            <td>
                                <span class="pedido-num">#{{ $linha['id'] }}</span>
                                <span class="cliente-nome">{{ $linha['cliente'] }}</span>
                                <span class="vendedor-info">Vendedor: {{ $linha['vendedor'] }}</span>
                                @if (!$linha['ativo'])
                                    <span class="pill pill-neutral">Inativo</span>
                                @endif
                            </td>
                            <td class="pills-cell">
                                <span class="pill {{ $linha['pagamento_classe'] }}">{{ $linha['pagamento'] }}</span>
                                <span class="pill {{ $linha['producao_classe'] }}">{{ $linha['producao'] }}</span>
                            </td>
                        </tr>
                    </table>
                </div>

                <table class="card-body-table">
                    <tr>
                        <!-- Coluna Esquerda: Produtos + Resumo Financeiro -->
                        <td class="col-itens">
                            <div class="secao-titulo">Produtos ({{ $linha['quantidade_itens'] }} {{ $linha['quantidade_itens'] === 1 ? 'unidade' : 'unidades' }})</div>
                            <table class="itens-table">
                                @forelse ($linha['itens'] as $item)
                                    <tr>
                                        <td class="item-qtd">{{ $item['qtd'] }}</td>
                                        <td>
                                            {{ $item['descricao'] }}
                                            @if ($item['pronta_entrega'])
                                                <span class="tag-pe">Pronta entrega</span>
                                            @endif
                                        </td>
                                        <td class="item-sub">{{ $item['subtotal'] }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" style="color: #64748b;">Nenhum item vinculado.</td>
                                    </tr>
                                @endforelse
                            </table>

                            <table class="fin-bar">
                                <tr>
                                    <td>
                                        Pago: <strong>{{ $linha['valor_pago'] }}</strong>
                                        @if ($linha['valor_restante'])
                                            &nbsp;|&nbsp; Resta: <strong style="color: #b91c1c;">{{ $linha['valor_restante'] }}</strong>
                                        @elseif ($linha['troco'])
                                            &nbsp;|&nbsp; Troco: <strong style="color: #1d4ed8;">{{ $linha['troco'] }}</strong>
                                        @endif
                                    </td>
                                    <td class="fin-total">
                                        Total: {{ $linha['valor_total'] }}
                                    </td>
                                </tr>
                            </table>
                        </td>

                        <!-- Coluna Direita: Logística / Origem / Endereço -->
                        <td class="col-logistica">
                            <div class="log-bloco">
                                <span class="pill {{ $linha['modalidade_classe'] }}" style="margin-left: 0;">{{ $linha['modalidade'] }}</span>
                                @if ($linha['realizada_texto'])
                                    <span class="pill pill-success">{{ $linha['realizada_texto'] }}</span>
                                @endif
                            </div>

                            @if (!empty($linha['agendamento']))
                                <div class="log-bloco">
                                    <span class="log-label">Data / Período / Horário</span>
                                    <span class="log-valor">{{ $linha['agendamento'] }}</span>
                                </div>
                            @endif

                            <div class="log-bloco">
                                <span class="log-label">{{ $linha['label_origem'] }}</span>
                                <span class="log-valor">{{ $linha['saindo_de'] }}</span>
                            </div>

                            @if (!empty($linha['endereco']))
                                <div class="log-bloco">
                                    <span class="log-label">Endereço de Destino</span>
                                    <span class="log-valor-normal">{{ $linha['endereco'] }}</span>
                                </div>
                            @endif
                        </td>
                    </tr>
                </table>
            </div>
        @endforeach
    @endif

    <!-- Rodapé Consolidado -->
    <div class="resumo-final">
        <table>
            <tr>
                <td>
                    <strong>Total:</strong> {{ $resumo['total_pedidos'] }} {{ $resumo['total_pedidos'] === 1 ? 'pedido' : 'pedidos' }}
                    &bull; {{ $resumo['total_qtd'] }} {{ $resumo['total_qtd'] === 1 ? 'unidade' : 'unidades' }}
                </td>
                <td style="text-align: center;">
                    Pago: <strong>R$ {{ number_format($resumo['total_pago'], 2, ',', '.') }}</strong>
                    &bull; Restante: <strong>R$ {{ number_format($resumo['total_restante'], 2, ',', '.') }}</strong>
                </td>
                <td style="text-align: right;">
                    Valor Total: <strong style="font-size: 10px;">R$ {{ number_format($resumo['total_valor'], 2, ',', '.') }}</strong>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
