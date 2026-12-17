<div v-if="modalConfirmarValores.aberto" v-cloak class="modal-overlay" style="z-index: 2100;">
    <div class="modal-content-custom" style="max-width: 640px;">
        <div class="modal-header-custom">
            <h3>
                <i class="bi bi-exclamation-triangle text-warning"></i>
                <span>Alterações de Valores Pendentes</span>
            </h3>
            <span class="modal-close-btn" @click.prevent="fecharModalConfirmarValores" title="Continuar editando">
                <i class="bi bi-x-lg"></i>
            </span>
        </div>

        <div class="modal-body-custom modal-body-scrollable p-4">
            <p class="mb-3" style="color: var(--vendas-text-body);">
                <template v-if="valoresAlterados.length === 1">
                    Você editou o valor de <strong>1 produto</strong> sem salvar. Deseja salvar essa alteração ou cancelar antes de continuar?
                </template>
                <template v-else>
                    Você editou os valores de <strong>@{{ valoresAlterados.length }} produtos</strong> sem salvar. Confira abaixo e escolha se deseja salvar ou cancelar:
                </template>
            </p>

            <div class="config-valores-resumo-box mb-3">
                <div class="config-valores-resumo-titulo">
                    <i class="bi bi-tag me-1"></i>
                    @{{ valoresAlterados.length > 1 ? 'Sabores e valores editados:' : 'Sabor e valor editado:' }}
                </div>

                <ul class="list-unstyled mb-0 d-flex flex-column gap-2">
                    <li
                        v-for="item in valoresAlterados"
                        :key="`valor-alterado-${item.id}`"
                        class="config-valores-resumo-item"
                    >
                        <div class="min-w-0">
                            <div class="fw-bold" style="color: var(--vendas-text-title);">
                                @{{ item.sabor }}
                                <span v-if="item.tamanho" class="fw-semibold text-muted">(@{{ item.tamanho }})</span>
                            </div>
                            <div v-if="item.tipo" class="small text-muted">
                                @{{ item.tipo }}
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-2 flex-shrink-0">
                            <span class="text-muted text-decoration-line-through small">
                                R$ @{{ item.valorOriginalFormatado }}
                            </span>
                            <i class="bi bi-arrow-right text-muted small"></i>
                            <span class="badge-vendas badge-vendas-primary badge-vendas-sm">
                                R$ @{{ item.valorNovoFormatado }}
                            </span>
                        </div>
                    </li>
                </ul>
            </div>

            <p class="small text-muted mb-0">
                Ao clicar em <strong>Cancelar alterações</strong>, os valores voltarão ao valor original antes de sair.
            </p>
        </div>

        <div class="modal-footer-custom">
            <button
                type="button"
                class="btn-fechar"
                @click.prevent="confirmarDescartarValoresESair"
                :disabled="modalConfirmarValores.salvando"
            >
                <i class="bi bi-x-circle"></i>
                <span>Cancelar alterações</span>
            </button>
            <button
                type="button"
                class="btn-confirmar"
                @click.prevent="confirmarSalvarValoresESair"
                :disabled="modalConfirmarValores.salvando"
            >
                <span v-if="modalConfirmarValores.salvando" class="spinner-border spinner-border-sm me-1" role="status"></span>
                <i v-else class="bi bi-check-circle"></i>
                <span>@{{ modalConfirmarValores.salvando ? 'Salvando...' : 'Salvar alterações' }}</span>
            </button>
        </div>
    </div>
</div>
