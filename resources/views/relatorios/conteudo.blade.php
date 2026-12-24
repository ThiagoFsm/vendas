<div class="container-fluid py-3">
    <div class="page-header">
        <div>
            <h2 class="page-title">Relatórios</h2>
            <p class="page-subtitle">Acompanhe os resumos gerenciais de pedidos ativos e sobremesas vendidas</p>
        </div>
    </div>

    <div class="config-shell relatorio-shell">
        <!-- Menu Lateral de Abas -->
        <div class="config-tabs" role="tablist" aria-label="Abas de relatórios">
            <button
                v-for="aba in abas"
                :key="aba.id"
                type="button"
                role="tab"
                class="config-tab"
                :class="{ active: abaAtiva === aba.id }"
                :aria-selected="abaAtiva === aba.id ? 'true' : 'false'"
                @click="selecionarAba(aba.id)"
            >
                @{{ aba.titulo }}
            </button>
        </div>

        <!-- Painel de Conteúdo da Aba -->
        <div class="config-panel">
            <div class="config-panel-header">
                <h4>@{{ abaAtual.titulo }}</h4>
                <p>@{{ abaAtual.descricao }}</p>
            </div>

            <!-- Estado de Carregamento -->
            <div v-if="carregando" class="text-center py-5 text-muted flex-grow-1 d-flex flex-column justify-content-center align-items-center">
                <span class="spinner-border spinner-border-sm mb-2" role="status"></span>
                <span>Carregando relatórios...</span>
            </div>

            <template v-else>
                <!-- ABA 1: Pedidos -->
                <template v-if="abaAtiva === 'pedidos'">
                    <div class="config-filter-bar justify-content-between">
                        <div class="vendas-filter-group">
                            <div class="position-relative" style="width: 340px; max-width: 100%; flex-shrink: 0;">
                                <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                                <input
                                    type="text"
                                    class="form-control vendas-input ps-5 pe-5"
                                    v-model="termoBuscaPedidos"
                                    placeholder="Buscar por cliente, vendedor ou nº pedido..."
                                >
                                <button
                                    v-if="termoBuscaPedidos"
                                    type="button"
                                    class="btn btn-sm btn-link position-absolute top-50 end-0 translate-middle-y text-muted text-decoration-none me-2"
                                    @click="termoBuscaPedidos = ''"
                                    title="Limpar busca"
                                >
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>

                            <!-- Filtro Vendedor -->
                            <div style="width: 240px; max-width: 100%; flex-shrink: 0;">
                                <select class="form-select vendas-select" v-model="filtroVendedor">
                                    <option value="">Todos os Vendedores</option>
                                    <option v-for="vendedor in vendedoresDisponiveis" :key="vendedor.id" :value="vendedor.id">
                                        @{{ vendedor.nome }}
                                    </option>
                                </select>
                            </div>

                            <!-- Filtro Pagamento -->
                            <div style="width: 200px; max-width: 100%; flex-shrink: 0;">
                                <select class="form-select vendas-select" v-model="filtroPagamento">
                                    <option value="">Todos Pagamentos</option>
                                    <option value="pago">Pago</option>
                                    <option value="pendente">Pendente</option>
                                </select>
                            </div>

                            <!-- Botão Limpar -->
                            <button
                                v-if="hasFiltrosPedidosAtivos"
                                type="button"
                                class="vendas-btn-limpar"
                                @click="limparFiltrosPedidos"
                                title="Limpar filtros"
                            >
                                <i class="bi bi-x-circle"></i>
                                <span>Limpar</span>
                            </button>
                        </div>

                        <div class="text-muted small">
                            <span>Exibindo <strong>@{{ pedidosFiltrados.length }}</strong> de <strong>@{{ pedidos.length }}</strong> pedido(s) ativo(s)</span>
                        </div>
                    </div>

                    <div class="relatorio-table-wrapper">
                        <table class="table table-hover align-middle table-sticky relatorio-table mb-0">
                            <thead>
                            <tr class="text-center">
                                <th>Nº Pedido</th>
                                <th class="text-start">Cliente</th>
                                <th class="text-start">Vendedor</th>
                                <th>Pagamento</th>
                                <th>Qtd</th>
                                <th class="text-end">Valor Produtos</th>
                                <th class="text-end">Valor Uber</th>
                                <th class="text-end">Valor Pago</th>
                                <th class="text-end">Valor Restante</th>
                                <th class="text-end">Troco</th>
                                <th class="text-end">Valor Total</th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr v-if="pedidos.length === 0">
                                <td colspan="11" class="text-center py-5 text-muted">
                                    Nenhum pedido ativo encontrado.
                                </td>
                            </tr>
                            <tr v-else-if="pedidosFiltrados.length === 0">
                                <td colspan="11" class="text-center py-5 text-muted">
                                    <span v-if="termoBuscaPedidos">Nenhum pedido encontrado para "<strong>@{{ termoBuscaPedidos }}</strong>".</span>
                                    <span v-else>Nenhum pedido encontrado com os filtros selecionados.</span>
                                </td>
                            </tr>
                            <tr v-else v-for="pedido in pedidosFiltrados" :key="pedido.id" class="text-center">
                                <td class="fw-bold text-dark">#@{{ pedido.id }}</td>
                                <td class="text-start relatorio-col-texto">@{{ textoOuTraco(pedido.cliente) }}</td>
                                <td class="text-start text-muted relatorio-col-texto">@{{ textoOuTraco(pedido.vendedor) }}</td>
                                <td>
                                    <span
                                        class="badge-vendas badge-vendas-sm"
                                        :class="pedido.pago ? 'badge-vendas-success' : 'badge-vendas-warning'"
                                    >
                                        @{{ pedido.pago ? 'Pago' : 'Pendente' }}
                                    </span>
                                </td>
                                <td class="fw-bold">@{{ numeroOuTraco(pedido.quantidade_itens) }}</td>
                                <td class="text-end">@{{ formatarMoedaOuTraco(pedido.valor_produtos, false) }}</td>
                                <td class="text-end">@{{ formatarMoedaOuTraco(pedido.valor_uber, true) }}</td>
                                <td class="text-end">@{{ formatarMoedaOuTraco(pedido.valor_antecipado, true) }}</td>
                                <td class="text-end">@{{ formatarMoedaOuTraco(pedido.valor_restante, true) }}</td>
                                <td class="text-end">@{{ formatarMoedaOuTraco(pedido.troco, true) }}</td>
                                <td class="text-end fw-bold text-success">@{{ formatarMoedaOuTraco(pedido.valor_total, false) }}</td>
                            </tr>
                            </tbody>
                            <tfoot>
                            <tr class="text-center fw-bold">
                                <td colspan="4" class="text-start">Total (@{{ pedidosFiltrados.length }} pedido(s))</td>
                                <td>@{{ totaisPedidos.quantidade_itens }}</td>
                                <td class="text-end">@{{ formatarMoeda(totaisPedidos.valor_produtos) }}</td>
                                <td class="text-end">@{{ formatarMoeda(totaisPedidos.valor_uber) }}</td>
                                <td class="text-end">@{{ formatarMoeda(totaisPedidos.valor_antecipado) }}</td>
                                <td class="text-end">@{{ formatarMoeda(totaisPedidos.valor_restante) }}</td>
                                <td class="text-end">@{{ formatarMoeda(totaisPedidos.troco) }}</td>
                                <td class="text-end">@{{ formatarMoeda(totaisPedidos.valor_total) }}</td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                </template>

                <!-- ABA 2: Sobremesas -->
                <template v-else-if="abaAtiva === 'sobremesas'">
                    <div class="config-filter-bar justify-content-between">
                        <div class="vendas-filter-group">
                            <div class="position-relative" style="width: 300px; max-width: 100%; flex-shrink: 0;">
                                <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                                <input
                                    type="text"
                                    class="form-control vendas-input ps-5 pe-5"
                                    v-model="termoBuscaSobremesas"
                                    placeholder="Buscar por sabor..."
                                >
                                <button
                                    v-if="termoBuscaSobremesas"
                                    type="button"
                                    class="btn btn-sm btn-link position-absolute top-50 end-0 translate-middle-y text-muted text-decoration-none me-2"
                                    @click="termoBuscaSobremesas = ''"
                                    title="Limpar busca"
                                >
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>

                            <!-- Filtro Sabor -->
                            <div style="width: 240px; max-width: 100%; flex-shrink: 0;">
                                <select class="form-select vendas-select" v-model="filtroSabor">
                                    <option value="">Todos os Sabores</option>
                                    <option v-for="sabor in saboresDisponiveis" :key="sabor" :value="sabor">
                                        @{{ sabor }}
                                    </option>
                                </select>
                            </div>

                            <!-- Filtro Tamanho -->
                            <div style="width: 200px; max-width: 100%; flex-shrink: 0;">
                                <select class="form-select vendas-select" v-model="filtroTamanho">
                                    <option value="">Todos os Tamanhos</option>
                                    <option v-for="tamanho in tamanhosDisponiveis" :key="tamanho" :value="tamanho">
                                        @{{ tamanho }}
                                    </option>
                                </select>
                            </div>

                            <!-- Botão Limpar -->
                            <button
                                v-if="hasFiltrosSobremesasAtivos"
                                type="button"
                                class="vendas-btn-limpar"
                                @click="limparFiltrosSobremesas"
                                title="Limpar filtros"
                            >
                                <i class="bi bi-x-circle"></i>
                                <span>Limpar</span>
                            </button>
                        </div>

                        <div class="text-muted small">
                            <span>Exibindo <strong>@{{ sobremesasFiltradas.length }}</strong> de <strong>@{{ sobremesas.length }}</strong> sobremesa(s)</span>
                        </div>
                    </div>

                    <div class="relatorio-table-wrapper">
                        <table class="table table-hover align-middle table-sticky relatorio-table mb-0">
                            <thead>
                            <tr class="text-center">
                                <th class="text-start">Tipo de Produto</th>
                                <th class="text-start">Sabor</th>
                                <th>Tamanho</th>
                                <th style="width: 140px;">Quantidade</th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr v-if="sobremesas.length === 0">
                                <td colspan="4" class="text-center py-5 text-muted">
                                    Nenhuma sobremesa vendida em pedidos ativos.
                                </td>
                            </tr>
                            <tr v-else-if="sobremesasFiltradas.length === 0">
                                <td colspan="4" class="text-center py-5 text-muted">
                                    <span v-if="termoBuscaSobremesas">Nenhuma sobremesa encontrada para o sabor "<strong>@{{ termoBuscaSobremesas }}</strong>".</span>
                                    <span v-else>Nenhuma sobremesa encontrada com os filtros selecionados.</span>
                                </td>
                            </tr>
                            <tr v-else v-for="item in sobremesasFiltradas" :key="item.produto_id" class="text-center">
                                <td class="text-start">@{{ textoOuTraco(item.tipo_produto) }}</td>
                                <td class="text-start fw-semibold text-dark">@{{ textoOuTraco(item.sabor) }}</td>
                                <td>@{{ textoOuTraco(item.tamanho) }}</td>
                                <td class="fw-bold">@{{ numeroOuTraco(item.quantidade) }}</td>
                            </tr>
                            </tbody>
                            <tfoot>
                            <tr class="text-center fw-bold">
                                <td colspan="3" class="text-start">Total</td>
                                <td>@{{ totalQuantidadeSobremesas }}</td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                </template>
            </template>
        </div>
    </div>

    <div class="d-flex justify-content-end mt-3">
        <button
            type="button"
            class="btn-fechar"
            :disabled="exportandoPdf || carregando || registrosAbaAtualVazios"
            @click.prevent="exportarPdf"
            title="Exportar o relatório exibido em PDF"
        >
            <span v-if="exportandoPdf" class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
            <i v-else class="bi bi-file-earmark-pdf"></i>
            <span>@{{ exportandoPdf ? 'Gerando PDF...' : 'Exportar PDF' }}</span>
        </button>
    </div>
</div>
