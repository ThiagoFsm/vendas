<div class="container-fluid py-3">
    <div class="page-header">
        <div>
            <h2 class="page-title">Produção</h2>
            <p class="page-subtitle">Gerencie a produção dos produtos por tipo, sabor e tamanho</p>
        </div>
    </div>

    <!-- Menu Horizontal de Tipos de Produtos -->
    <div v-if="tipos_produtos && tipos_produtos.length > 0" class="producao-tipos-bar" role="tablist" aria-label="Tipos de produtos para produção">
        <button
            v-for="tipo in tipos_produtos"
            :key="tipo.id"
            type="button"
            role="tab"
            class="producao-tipo-pill"
            :class="{ active: tipoAtual && tipoAtual.id === tipo.id, 'is-inativo': tipo.ativo === false }"
            :aria-selected="tipoAtual && tipoAtual.id === tipo.id ? 'true' : 'false'"
            :title="tipo.ativo === false ? 'Tipo inativo exibido por possuir itens pendentes de produção' : ''"
            @click="selecionarTipo(tipo.id)"
        >
            <span>@{{ tipo.descricao }}</span>
            <span v-if="tipo.ativo === false" class="producao-inativo-tag">Inativo</span>
        </button>
    </div>

    <div v-if="saboresTipoAtual && saboresTipoAtual.length > 0" class="producao-shell">
        <!-- Menu Lateral Vertical de Sabores do Tipo Selecionado -->
        <div class="producao-tabs" role="tablist" aria-label="Sabores para produção">
            <button
                v-for="sabor in saboresTipoAtual"
                :key="`${tipoAtual ? tipoAtual.id : 0}-${sabor.id}`"
                type="button"
                role="tab"
                class="producao-tab"
                :class="{ active: saborAtual && saborAtual.id === sabor.id, 'is-inativo': sabor.ativo === false }"
                :aria-selected="saborAtual && saborAtual.id === sabor.id ? 'true' : 'false'"
                @click="selecionarSabor(sabor.id)"
            >
                <span class="producao-tab-label">@{{ sabor.descricao }}</span>
                <span v-if="sabor.ativo === false" class="badge-vendas badge-vendas-neutral badge-vendas-sm">
                    Inativo
                </span>
            </button>
        </div>

        <!-- Painel de Conteúdo do Sabor Selecionado -->
        <div class="producao-panel">
            <div v-if="saborAtual" class="producao-panel-header">
                <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                    <span v-if="tipoAtual" class="badge-vendas badge-vendas-dark badge-vendas-sm">
                        @{{ tipoAtual.descricao }}
                    </span>
                    <h4 class="mb-0">@{{ saborAtual.descricao }}</h4>
                    <span v-if="saborAtual.ativo === false" class="badge-vendas badge-vendas-neutral badge-vendas-sm">
                        Inativo
                    </span>
                </div>
                <p>Selecione um tamanho para visualizar e gerenciar os detalhes de produção.</p>
            </div>

            <div v-if="tamanhosSaborAtual.length > 0" class="producao-tamanhos-list">
                <button
                    v-for="tamanho in tamanhosSaborAtual"
                    :key="tamanho.id"
                    type="button"
                    class="producao-tamanho-badge"
                    :class="{ 'is-inativo': tamanho.ativo === false }"
                    :disabled="carregandoTamanhoId !== null"
                    :title="tamanho.ativo === false ? 'Cadastro inativo exibido por possuir itens pendentes de produção' : ''"
                    @click.prevent="filtrarItens(tipoAtual.id, tipoAtual.descricao, saborAtual.id, saborAtual.descricao, tamanho.id, tamanho.descricao)"
                >
                    <span
                        v-if="carregandoTamanhoId === tamanho.id"
                        class="spinner-border spinner-border-sm"
                        role="status"
                        aria-hidden="true"
                    ></span>
                    <i v-else class="bi bi-box-seam"></i>
                    <span>@{{ tamanho.descricao }}</span>
                    <span v-if="tamanho.ativo === false" class="producao-inativo-tag">Inativo</span>
                </button>
            </div>

            <div v-else class="producao-empty-state">
                <i class="bi bi-inbox fs-3 mb-2"></i>
                <span>Nenhum tamanho disponível para este sabor.</span>
            </div>
        </div>
    </div>

    <div v-else class="producao-empty-card">
        <i class="bi bi-fire fs-2 mb-2"></i>
        <p class="mb-0">Nenhum produto disponível para produção.</p>
    </div>

    @include('producao.partials.modalDetalhesProducao')
</div>
