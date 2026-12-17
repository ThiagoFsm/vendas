<div v-if="modalDependencias.aberto" v-cloak class="modal-overlay" style="z-index: 2100;">
    <div class="modal-content-custom" style="max-width: 580px;">
        <div class="modal-header-custom">
            <h3>
                <i class="bi bi-exclamation-triangle text-warning"></i>
                <span>Dependências Inativas</span>
            </h3>
            <span class="modal-close-btn" @click.prevent="cancelarAtivacaoDependencias" title="Fechar">
                <i class="bi bi-x-lg"></i>
            </span>
        </div>

        <div class="modal-body-custom p-4">
            <p class="mb-3" style="color: var(--vendas-text-body);">
                <template v-if="modalDependencias.tituloProduto">
                    Para ativar o produto <strong>@{{ modalDependencias.tituloProduto }}</strong>,
                    todas as composições vinculadas a ele precisam estar ativas.
                </template>
                <template v-else>
                    Para ativar o(s) produto(s) selecionado(s), todas as composições vinculadas precisam estar ativas.
                </template>
            </p>

            <div
                class="mb-3"
                style="border: 1.5px solid #fcd34d; background-color: #fffbeb; border-radius: 10px; padding: 1rem;"
            >
                <div class="fw-bold small text-uppercase mb-2" style="color: #92400e;">
                    <i class="bi bi-diagram-3 me-1"></i>
                    @{{ modalDependencias.dependencias.length > 1 ? 'Dependências atualmente inativas:' : 'Dependência atualmente inativa:' }}
                </div>

                <ul class="list-unstyled mb-0 d-flex flex-column gap-2">
                    <li
                        v-for="(dep, idx) in modalDependencias.dependencias"
                        :key="`${dep.chave}-${dep.id}-${idx}`"
                        class="d-flex align-items-center justify-content-between gap-2 bg-white px-3 py-2"
                        style="border: 1px solid #fde68a; border-radius: 8px;"
                    >
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="badge-vendas badge-vendas-warning badge-vendas-sm">
                                @{{ dep.rotulo }}
                            </span>
                            <span class="fw-semibold" style="color: var(--vendas-text-title);">
                                @{{ dep.descricao }}
                            </span>
                        </div>
                        <span class="badge-vendas badge-vendas-neutral badge-vendas-sm">
                            Inativo
                        </span>
                    </li>
                </ul>
            </div>

            <p class="mb-1 fw-semibold" style="color: var(--vendas-text-title);">
                Deseja ativar também @{{ modalDependencias.dependencias.length > 1 ? 'essas dependências' : 'essa dependência' }}?
            </p>
            <p class="small text-muted mb-0">
                Ao confirmar, será realizado o efeito cascata ativando o produto e @{{ modalDependencias.dependencias.length > 1 ? 'as composições listadas acima' : 'a composição listada acima' }}.
            </p>
        </div>

        <div class="modal-footer-custom">
            <button
                type="button"
                class="btn-fechar"
                @click.prevent="cancelarAtivacaoDependencias"
                :disabled="modalDependencias.processando"
            >
                Cancelar
            </button>
            <button
                type="button"
                class="btn-confirmar"
                @click.prevent="confirmarAtivacaoDependencias"
                :disabled="modalDependencias.processando"
            >
                <span v-if="modalDependencias.processando" class="spinner-border spinner-border-sm me-1" role="status"></span>
                <i v-else class="bi bi-check-circle"></i>
                <span>@{{ modalDependencias.processando ? 'Ativando...' : 'Sim, ativar tudo' }}</span>
            </button>
        </div>
    </div>
</div>
