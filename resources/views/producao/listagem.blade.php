<div class="container-fluid py-0">
    <div class="producao-header">
        <div>
            <h2 class="producao-title">PRODUÇÃO</h2>
            <p class="producao-subtitle">Gerencie a produção dos produtos por sabor e tamanho</p>
        </div>
    </div>

    <div v-if="sabores && sabores.length > 0" class="producao-shell">
        <!-- Menu Lateral Vertical de Sabores Ativos -->
        <div class="producao-tabs" role="tablist" aria-label="Sabores ativos para produção">
            <button
                v-for="sabor in sabores"
                :key="sabor.id"
                type="button"
                role="tab"
                class="producao-tab"
                :class="{ active: saborAtual && saborAtual.id === sabor.id }"
                :aria-selected="saborAtual && saborAtual.id === sabor.id ? 'true' : 'false'"
                @click="selecionarSabor(sabor.id)"
            >
                @{{ sabor.descricao }}
            </button>
        </div>

        <!-- Painel de Conteúdo do Sabor Selecionado -->
        <div class="producao-panel">
            <div v-if="saborAtual" class="producao-panel-header">
                <h4>@{{ saborAtual.descricao }}</h4>
                <p>Selecione um tamanho ativo para visualizar e gerenciar os detalhes de produção.</p>
            </div>

            <div v-if="tamanhosSaborAtual.length > 0" class="producao-tamanhos-list">
                <button
                    v-for="tamanho in tamanhosSaborAtual"
                    :key="tamanho.id"
                    type="button"
                    class="producao-tamanho-badge"
                    :disabled="carregandoTamanhoId !== null"
                    @click.prevent="filtrarItens(saborAtual.id, saborAtual.descricao, tamanho.id, tamanho.descricao)"
                >
                    <span
                        v-if="carregandoTamanhoId === tamanho.id"
                        class="spinner-border spinner-border-sm"
                        role="status"
                        aria-hidden="true"
                    ></span>
                    <i v-else class="bi bi-box-seam"></i>
                    <span>@{{ tamanho.descricao }}</span>
                </button>
            </div>

            <div v-else class="producao-empty-state">
                <i class="bi bi-inbox fs-3 mb-2"></i>
                <span>Nenhum tamanho ativo encontrado para este sabor.</span>
            </div>
        </div>
    </div>

    <div v-else class="producao-empty-card">
        <i class="bi bi-fire fs-2 mb-2"></i>
        <p class="mb-0">Nenhum sabor ativo encontrado para produção.</p>
    </div>

    @include('producao.partials.modalDetalhesProducao')
</div>
