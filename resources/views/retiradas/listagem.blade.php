<div class="container-fluid py-3">
    <div class="page-header">
        <div>
            <h2 class="page-title">Retiradas</h2>
            <p class="page-subtitle">Acompanhe e gerencie as retiradas de pedidos no local</p>
        </div>
        <div class="d-flex gap-2">
            <span class="badge-vendas badge-vendas-neutral shadow-sm">
                <i class="bi bi-shop text-primary"></i>
                Total: <strong>@{{ retiradas.length }}</strong>
            </span>
        </div>
    </div>

    <div class="card card-custom">
        <!-- Barra de Filtros e Busca -->
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <!-- Barra de Pesquisa -->
                <div class="position-relative" style="width: 360px; max-width: 100%; flex-shrink: 0;">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input
                        type="text"
                        class="form-control ps-5 pe-5"
                        placeholder="Buscar por cliente, local ou pedido..."
                        v-model="termoPesquisa"
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; min-height: 48px;"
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

                <!-- Filtro Bairro / Local -->
                <div style="width: 225px; max-width: 100%; flex-shrink: 0;">
                    <select
                        class="form-select"
                        v-model="filtroBairro"
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; min-height: 48px;"
                    >
                        <option value="">Todos os Locais</option>
                        <option v-for="bairro in bairrosUnicos" :key="bairro" :value="bairro">
                            @{{ bairro }}
                        </option>
                    </select>
                </div>

                <!-- Filtro Período -->
                <div style="width: 215px; max-width: 100%; flex-shrink: 0;">
                    <select
                        class="form-select"
                        v-model="filtroPeriodo"
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; min-height: 48px;"
                    >
                        <option value="">Todos Períodos</option>
                        <option value="Manhã">Manhã</option>
                        <option value="Tarde">Tarde</option>
                        <option value="Noite">Noite</option>
                    </select>
                </div>

                <!-- Filtro Data -->
                <div style="width: 215px; max-width: 100%; flex-shrink: 0;">
                    <input
                        type="date"
                        class="form-control"
                        v-model="filtroData"
                        title="Filtrar por data"
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; min-height: 48px;"
                    >
                </div>

                <!-- Filtro Status Pedido -->
                <div style="width: 230px; max-width: 100%; flex-shrink: 0;">
                    <select
                        class="form-select"
                        v-model="filtroStatusPedido"
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; min-height: 48px;"
                    >
                        <option value="">Status Pedido</option>
                        <option value="pago">Pago</option>
                        <option value="pendente">Pagamento Pendente</option>
                        <option value="produzido">Produzido</option>
                        <option value="a_fazer">Produção À Fazer</option>
                    </select>
                </div>

                <!-- Botão Limpar Filtros -->
                <button
                    v-if="hasFiltrosAtivos"
                    type="button"
                    class="btn btn-outline-secondary d-flex align-items-center gap-1 text-nowrap"
                    style="border-radius: 8px; border: 1.5px solid #d1d5db; min-height: 48px; flex-shrink: 0;"
                    @click="limparFiltros"
                    title="Limpar todos os filtros"
                >
                    <i class="bi bi-x-circle"></i>
                    <span>Limpar</span>
                </button>
            </div>

            <div class="text-muted small">
                <span>Total: <strong>@{{ retiradasFiltradas.length }}</strong> de <strong>@{{ retiradas.length }}</strong> retirada(s)</span>
            </div>
        </div>

        <!-- Tabela de Retiradas -->
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle table-bordered-custom vendas-table-fixed retiradas-table-fixed mb-0">
                    <thead>
                    <tr class="text-center">
                        <th style="width: 6%;">ID</th>
                        <th class="text-start" style="width: 17%;">Cliente</th>
                        <th class="text-start" style="width: 13%;">Local / Bairro</th>
                        <th style="width: 14%;">Data / Período / Hora</th>
                        <th style="width: 10%;">Valor Pedido</th>
                        <th style="width: 10%;">Status Pedido</th>
                        <th style="width: 11%;">Realizada</th>
                        <th style="width: 19%;">Ações</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr v-if="carregando">
                        <td colspan="8" class="text-center py-5 text-muted">
                            <span class="spinner-border spinner-border-sm me-2" role="status"></span>
                            <span>Carregando retiradas...</span>
                        </td>
                    </tr>
                    <tr v-else-if="!retiradas || retiradas.length === 0">
                        <td colspan="8" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-2 d-block mb-2 text-muted"></i>
                            <span>Nenhuma retirada registrada.</span>
                        </td>
                    </tr>
                    <tr v-else-if="retiradasFiltradas.length === 0">
                        <td colspan="8" class="text-center py-5 text-muted">
                            <span v-if="termoPesquisa">Nenhuma retirada encontrada para "<strong>@{{ termoPesquisa }}</strong>".</span>
                            <span v-else>Nenhuma retirada encontrada com os filtros selecionados.</span>
                        </td>
                    </tr>
                    <template v-else>
                        <tr v-for="retirada in retiradasFiltradas" :key="retirada.id" class="text-center">
                            <td>@{{ retirada.id }}</td>
                            <td class="text-start">
                                <span class="text-dark d-block">
                                    @{{ retirada.pedido && retirada.pedido.cliente ? retirada.pedido.cliente.nome : '-' }}
                                </span>
                                <span class="text-muted small" v-if="retirada.pedido && retirada.pedido.cliente && retirada.pedido.cliente.telefone">
                                    <i class="bi bi-telephone me-1"></i>@{{ retirada.pedido.cliente.telefone }}
                                </span>
                            </td>
                            <td class="text-start">
                                <span>@{{ retirada.bairro || 'Local não informado' }}</span>
                            </td>
                            <td>
                                <span class="d-block">@{{ formatarData(retirada.data) }}</span>
                                <span class="badge bg-light text-dark border" style="font-size: 1.0625rem;">
                                    @{{ retirada.periodo || '-' }}
                                </span>
                                <small v-if="retirada.horas" class="text-muted d-block mt-1" style="font-size: 1.0625rem;">
                                    <i class="bi bi-clock me-1"></i>@{{ formatarHora(retirada.horas) }}
                                </small>
                            </td>
                            <td>
                                <span class="text-dark">
                                    @{{ formatarValor(retirada.pedido ? retirada.pedido.valor_total : 0) }}
                                </span>
                            </td>
                            <td>
                                <div class="d-flex flex-column gap-1 align-items-center" v-if="retirada.pedido">
                                    <span
                                        class="badge-vendas badge-vendas-sm"
                                        :class="retirada.pedido.pago ? 'badge-vendas-success' : 'badge-vendas-warning'">
                                        @{{ retirada.pedido.pago ? 'Pago' : 'Pendente' }}
                                    </span>
                                    <span
                                        class="badge-vendas badge-vendas-sm"
                                        :class="retirada.pedido.produzido ? 'badge-vendas-success' : 'badge-vendas-neutral'">
                                        @{{ retirada.pedido.produzido ? 'Produzido' : 'À fazer' }}
                                    </span>
                                </div>
                                <span v-else class="text-muted">-</span>
                            </td>
                            <td>
                                <span
                                    class="badge-vendas"
                                    :class="retirada.realizada ? 'badge-vendas-success' : 'badge-vendas-neutral'">
                                    <i class="bi" :class="retirada.realizada ? 'bi-check2-circle' : 'bi-clock'"></i>
                                    @{{ retirada.realizada ? 'Realizada' : 'Pendente' }}
                                </span>
                            </td>
                            <td>
                                <div class="d-flex justify-content-center gap-2">
                                    <button
                                        type="button"
                                        class="btn-action btn-action-details"
                                        @click.prevent="abrirModalDetalhes(retirada)"
                                        title="Ver detalhes da retirada"
                                    >
                                        <i class="bi bi-eye"></i> Detalhes
                                    </button>
                                    <button
                                        type="button"
                                        class="btn-action btn-action-edit"
                                        :disabled="!podeEditar(retirada)"
                                        @click.prevent="abrirModalEditar(retirada)"
                                        :title="motivoBloqueioEdicao(retirada) || 'Editar agendamento e local da retirada'"
                                    >
                                        <i class="bi bi-pencil-square"></i> Editar
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @include('retiradas.partials.modalDetalhesRetirada')
    @include('retiradas.partials.modalEditarRetirada')
</div>
