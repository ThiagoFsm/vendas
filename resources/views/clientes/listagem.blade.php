<div class="container-fluid py-3">
    <div class="page-header">
        <div>
            <h2 class="page-title">Clientes</h2>
            <p class="page-subtitle">Visualize os clientes vinculados aos pedidos ativos</p>
        </div>
    </div>

    <div class="card card-custom">
        <div class="vendas-filter-bar">
            <div class="vendas-filter-group">
                <div class="position-relative" style="width: 360px; max-width: 100%; flex-shrink: 0;">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input
                        type="text"
                        class="form-control vendas-input ps-5 pe-5"
                        placeholder="Buscar por cliente, vendedor ou nº pedido..."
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
                <span>Total: <strong>@{{ registrosFiltrados.length }}</strong> de <strong>@{{ registros.length }}</strong> registro(s)</span>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle table-bordered-custom mb-0">
                    <thead>
                    <tr class="text-center">
                        <th style="width: 140px;">Nº Pedido</th>
                        <th class="text-start">Cliente</th>
                        <th class="text-start">Vendedor</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr v-if="carregando">
                        <td colspan="3" class="text-center py-5 text-muted">
                            <span class="spinner-border spinner-border-sm me-2" role="status"></span>
                            <span>Carregando clientes...</span>
                        </td>
                    </tr>
                    <tr v-else-if="registros.length === 0">
                        <td colspan="3" class="text-center py-5 text-muted">
                            <span>Nenhum cliente encontrado.</span>
                        </td>
                    </tr>
                    <tr v-else-if="registrosFiltrados.length === 0">
                        <td colspan="3" class="text-center py-5 text-muted">
                            <span v-if="termoPesquisa">Nenhum registro encontrado para "<strong>@{{ termoPesquisa }}</strong>".</span>
                            <span v-else>Nenhum registro encontrado com os filtros selecionados.</span>
                        </td>
                    </tr>
                    <tr v-else v-for="item in registrosFiltrados" :key="item.pedido_id" class="text-center">
                        <td class="fw-bold text-dark">#@{{ item.pedido_id }}</td>
                        <td class="text-start fw-semibold text-dark">@{{ item.cliente || '-' }}</td>
                        <td class="text-start text-muted">@{{ item.vendedor || '-' }}</td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
