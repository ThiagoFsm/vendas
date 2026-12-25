<div class="container-fluid py-3">
    <div class="page-header">
        <div>
            <h2 class="page-title">Pedidos</h2>
            <p class="page-subtitle">Gerencie as vendas e status de pagamento</p>
        </div>
        <a :href="rota_criar_cliente" class="btn-confirmar" @click.prevent="criarPedido">
            <i class="bi bi-plus-lg"></i> Novo Pedido
        </a>
    </div>
    <div class="card card-custom">
        <div class="vendas-filter-bar">
            <div class="vendas-filter-group">
                <!-- Barra de Pesquisa de Cliente -->
                <div class="position-relative" style="width: 360px; max-width: 100%; flex-shrink: 0;">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input
                        type="text"
                        class="form-control vendas-input ps-5 pe-5"
                        placeholder="Buscar pelo nome do cliente..."
                        v-model="termoPesquisa"
                    >
                    <button
                        v-if="termoPesquisa"
                        type="button"
                        class="btn btn-sm btn-link position-absolute top-50 end-0 translate-middle-y text-muted text-decoration-none me-2"
                        @click="termoPesquisa = ''"
                        title="Limpar busca"
                    >
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <!-- Filtro Vendedor -->
                <div style="width: 260px; max-width: 100%; flex-shrink: 0;">
                    <select class="form-select vendas-select" v-model="filtroVendedor">
                        <option value="">Todos os Vendedores</option>
                        <option v-for="vendedor in vendedores" :key="vendedor.id" :value="vendedor.id">
                            @{{ vendedor.nome }}
                        </option>
                    </select>
                </div>

                <!-- Filtro Status -->
                <div style="width: 190px; max-width: 100%; flex-shrink: 0;">
                    <select class="form-select vendas-select" v-model="filtroStatus">
                        <option value="ativo">Ativos</option>
                        <option value="inativo">Inativos</option>
                        <option value="todos">Todos</option>
                    </select>
                </div>

                <!-- Filtro Produção -->
                <div style="width: 230px; max-width: 100%; flex-shrink: 0;">
                    <select class="form-select vendas-select" v-model="filtroProducao">
                        <option value="">Toda Produção</option>
                        <option value="a_fazer">À fazer</option>
                        <option value="feito">Feito</option>
                        <option value="pronta_entrega">Com Pronta Entrega</option>
                    </select>
                </div>

                <!-- Botão Limpar Filtros -->
                <button
                    v-if="hasFiltrosAtivos"
                    type="button"
                    class="vendas-btn-limpar"
                    @click="limparFiltros"
                    title="Limpar todos os filtros"
                >
                    <i class="bi bi-x-circle"></i>
                    <span>Limpar</span>
                </button>
            </div>

            <div class="text-muted small">
                <span>Total: <strong>@{{ pedidosFiltrados.length }}</strong> de <strong>@{{ pedidos.length }}</strong> pedido(s)</span>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="pedidos-listagem-scroll">
                <table class="table table-hover align-middle table-sticky table-bordered-custom vendas-table-fixed pedidos-table-fixed mb-0">
                    <thead>
                    <tr class="text-center">
                        <th style="width: 10%;">Nº Pedido</th>
                        <th class="text-start" style="width: 15%;">Cliente</th>
                        <th style="width: 10%;">Vendedor</th>
                        <th style="width: 5%;">Qtd</th>
                        <th style="width: 9%;">Valor Total</th>
                        <th style="width: 13%;">Pagamento</th>
                        <th style="width: 8%;">Produção</th>
                        <th style="width: 12%;">Entrega/Retirada</th>
                        <th style="width: 23%;">Ações</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr v-if="carregando">
                        <td colspan="9" class="text-center py-4 text-muted">
                            <span>Carregando pedidos...</span>
                        </td>
                    </tr>
                    <tr v-else-if="!pedidos || pedidos.length === 0">
                        <td colspan="9" class="text-center py-4 text-muted">
                            <span>Nenhum pedido encontrado.</span>
                        </td>
                    </tr>
                    <tr v-else-if="pedidosFiltrados.length === 0">
                        <td colspan="9" class="text-center py-4 text-muted">
                            <span v-if="termoPesquisa">Nenhum pedido encontrado para o cliente "<strong>@{{ termoPesquisa }}</strong>".</span>
                            <span v-else>Nenhum pedido encontrado com os filtros selecionados.</span>
                        </td>
                    </tr>
                    <template v-else>
                        <tr v-for="pedido in pedidosFiltrados" :key="pedido.id" class="text-center" :class="{ 'pedido-row-inativo': !pedido.ativo }">
                            <td class="fw-bold text-dark">
                                <div>#@{{ pedido.id }}</div>
                                <div v-if="!pedido.ativo" class="mt-1">
                                    <span class="badge-vendas badge-vendas-neutral badge-vendas-sm" title="Pedido inativo">
                                        <i class="bi bi-slash-circle"></i> Inativo
                                    </span>
                                </div>
                                <span v-else-if="temProntaEntrega(pedido)" class="badge-vendas badge-vendas-primary badge-vendas-sm mt-1" title="Este pedido possui itens à pronta entrega">
                                    <i class="bi bi-lightning-charge-fill"></i> Pronta entrega
                                </span>
                            </td>
                            <td class="text-start">@{{ pedido.cliente ? pedido.cliente.nome : '-' }}</td>
                            <td class="text-muted">@{{ pedido.cliente && pedido.cliente.vendedor ? pedido.cliente.vendedor.nome : '-' }}</td>
                            <td class="fw-bold">@{{ pedido.quantidade_itens }}</td>
                            <td class="fw-bold text-success">@{{ formatarValor(pedido.valor_total) }}</td>
                            <td>
                                <span
                                    class="badge-vendas"
                                    :class="pedido.pago ? 'badge-vendas-success' : 'badge-vendas-warning'">
                                    @{{ pedido.pago ? 'Pago' : 'Pendente' }}
                                </span>
                                <div v-if="aguardandoConfirmacao(pedido)" class="mt-1">
                                    <span class="badge-vendas badge-vendas-info badge-vendas-sm" title="Pedido sem valor antecipado">
                                        <i class="bi bi-clock"></i> Aguardando confirmação
                                    </span>
                                </div>
                                <div v-if="calcularTroco(pedido.valor_total, pedido.valor_antecipado) > 0" class="mt-1">
                                    <span class="badge-vendas badge-vendas-primary badge-vendas-sm">
                                        Troco: @{{ formatarValor(calcularTroco(pedido.valor_total, pedido.valor_antecipado)) }}
                                    </span>
                                </div>
                            </td>
                            <td v-if="!pedido.ativo">
                                <span class="text-muted">-</span>
                            </td>
                            <td v-else-if="pedido.produzido">
                                <div class="d-flex align-items-center justify-content-center">
                                    <div class="d-flex align-items-center justify-content-center gap-1">
                                        <a class="btn-marcar-feito">
                                            <i class="bi bi-check-all" style="font-size: 30px"></i>
                                        </a>
                                    </div>
                                </div>
                            </td>
                            <td v-else>
                                <div class="d-flex align-items-center justify-content-center">
                                    <div class="d-flex align-items-center justify-content-center gap-2">
                                        <h6 class="m-0">À fazer</h6>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span v-if="!pedido.ativo" class="text-muted">-</span>
                                <div v-else-if="pedido.entrega_retirada && pedido.entrega_retirada.realizada" class="d-flex align-items-center justify-content-center">
                                    <a class="btn-marcar-feito"
                                       :title="pedido.entrega_retirada_type && pedido.entrega_retirada_type.includes('Retirada') ? 'Retirado' : 'Entregue'">
                                        <i class="bi bi-check-all" style="font-size: 30px"></i>
                                    </a>
                                </div>
                                <div v-else-if="pedido.entrega_retirada" class="d-flex align-items-center justify-content-center">
                                    <h6 class="m-0">
                                        @{{ labelEntregaRetirada(pedido) }}
                                    </h6>
                                </div>
                                <span v-else class="text-muted">-</span>
                            </td>
                            <td>
                                <div class="d-flex justify-content-center gap-2">
                                    <button type="button" class="btn-action btn-action-details"
                                            @click.prevent="detalhesPedido(pedido.id)"
                                            title="Ver detalhes do pedido">
                                        <i class="bi bi-eye"></i> Detalhes
                                    </button>
                                    <button type="button" class="btn-action btn-action-edit"
                                            :disabled="!pedido.ativo || pedidoRealizado(pedido)"
                                            @click.prevent="editarPedido(pedido.id)"
                                            :title="!pedido.ativo ? 'Ative o pedido primeiro para editar' : (pedidoRealizado(pedido) ? 'Pedidos já entregues ou retirados não podem ser editados' : 'Editar pedido')">
                                        <i class="bi bi-pencil-square"></i> Editar
                                    </button>
                                    <button type="button" class="btn-action btn-action-delete"
                                            :disabled="pedidoRealizado(pedido)"
                                            @click.prevent="excluirPedido(pedido)"
                                            :title="pedidoRealizado(pedido) ? 'Pedidos já entregues ou retirados não podem ser excluídos' : 'Excluir pedido'">
                                        <i class="bi bi-trash3"></i> Excluir
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>
        </div>
        <div
            v-if="!carregando && pedidosFiltrados.length > 0"
            class="card-footer bg-light border-top px-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-3"
        >
            <div class="text-dark">
                <strong>Total:</strong>
                @{{ resumoPedidosFiltrados.total_pedidos }} @{{ resumoPedidosFiltrados.total_pedidos === 1 ? 'pedido' : 'pedidos' }}
                &bull;
                <strong>@{{ resumoPedidosFiltrados.total_qtd }}</strong> @{{ resumoPedidosFiltrados.total_qtd === 1 ? 'unidade' : 'unidades' }}
            </div>
            <div class="d-flex flex-wrap align-items-center gap-4">
                <div>
                    <span class="text-muted me-1">Pago:</span>
                    <strong class="text-dark">@{{ formatarValor(resumoPedidosFiltrados.total_pago) }}</strong>
                </div>
                <div>
                    <span class="text-muted me-1">Restante:</span>
                    <strong :class="resumoPedidosFiltrados.total_restante > 0 ? 'text-danger' : 'text-dark'">
                        @{{ formatarValor(resumoPedidosFiltrados.total_restante) }}
                    </strong>
                </div>
                <div>
                    <span class="text-muted me-1">Valor Total:</span>
                    <strong class="text-success fs-5">@{{ formatarValor(resumoPedidosFiltrados.total_valor) }}</strong>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end mt-3">
        <button
            type="button"
            class="btn-fechar"
            :disabled="exportandoPdf || carregando || pedidosFiltrados.length === 0"
            @click.prevent="exportarPdf"
            title="Exportar os pedidos exibidos em PDF"
        >
            <span v-if="exportandoPdf" class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
            <i v-else class="bi bi-file-earmark-pdf"></i>
            <span>@{{ exportandoPdf ? 'Gerando PDF...' : 'Exportar PDF' }}</span>
        </button>
    </div>

    @include('pedidos.partials.modalDetalhesPedido')
</div>
