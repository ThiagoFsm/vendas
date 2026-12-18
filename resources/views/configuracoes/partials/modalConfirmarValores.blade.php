<div v-if="modalConfirmarValores.aberto" v-cloak class="modal-overlay" style="z-index: 2100;">
    <div class="modal-content-custom" style="max-width: 660px;">
        <div class="modal-header-custom">
            <h3>
                <i class="bi bi-exclamation-triangle text-warning"></i>
                <span>Alterações Pendentes</span>
            </h3>
            <span class="modal-close-btn" @click.prevent="fecharModalConfirmarValores" title="Continuar editando">
                <i class="bi bi-x-lg"></i>
            </span>
        </div>

        <div class="modal-body-custom modal-body-scrollable p-4">
            <p class="mb-3" style="color: var(--vendas-text-body);">
                <template v-if="resumoAlteracoesPendentes.length === 1">
                    Você possui <strong>1 alteração pendente</strong> sem salvar. Deseja salvar essa alteração ou cancelar antes de continuar?
                </template>
                <template v-else>
                    Você possui <strong>@{{ resumoAlteracoesPendentes.length }} alterações pendentes</strong> sem salvar. Confira abaixo e escolha se deseja salvar ou cancelar:
                </template>
            </p>

            <div class="config-valores-resumo-box mb-3">
                <div class="config-valores-resumo-titulo">
                    <i class="bi bi-list-check me-1"></i>
                    @{{ resumoAlteracoesPendentes.length > 1 ? 'Itens alterados:' : 'Item alterado:' }}
                </div>

                <ul class="list-unstyled mb-0 d-flex flex-column gap-2">
                    <li
                        v-for="item in resumoAlteracoesPendentes"
                        :key="item.chave"
                        class="config-valores-resumo-item"
                    >
                        <div class="min-w-0">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge-vendas badge-vendas-neutral badge-vendas-sm">
                                    @{{ item.categoria }}
                                </span>
                                <span class="fw-bold" style="color: var(--vendas-text-title);">
                                    @{{ item.titulo }}
                                </span>
                            </div>
                            <div v-if="item.subtitulo" class="small text-muted mt-1">
                                @{{ item.subtitulo }}
                            </div>
                        </div>

                        <div v-if="item.tipoAlteracao === 'valor'" class="d-flex align-items-center gap-2 flex-shrink-0">
                            <span class="text-muted text-decoration-line-through small">
                                R$ @{{ item.de }}
                            </span>
                            <i class="bi bi-arrow-right text-muted small"></i>
                            <span class="badge-vendas badge-vendas-primary badge-vendas-sm">
                                R$ @{{ item.para }}
                            </span>
                        </div>
                        <div v-else class="d-flex align-items-center gap-2 flex-shrink-0">
                            <span class="text-muted small">
                                @{{ item.de }}
                            </span>
                            <i class="bi bi-arrow-right text-muted small"></i>
                            <span
                                class="badge-vendas badge-vendas-sm"
                                :class="item.paraAtivo ? 'badge-vendas-success' : 'badge-vendas-neutral'"
                            >
                                @{{ item.para }}
                            </span>
                        </div>
                    </li>
                </ul>
            </div>

            <p class="small text-muted mb-0">
                Ao clicar em <strong>Cancelar alterações</strong>, todos os itens voltarão ao estado original antes de sair.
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
