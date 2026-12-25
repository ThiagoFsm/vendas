<div class="card shadow-none" style="border: 1.5px solid #d1d5db; border-radius: 10px; overflow: hidden; font-size: 20px;">
    <div class="card-header bg-white border-bottom fw-bold text-dark py-2 px-3 d-flex justify-content-between align-items-center">
        <span>
            <i class="bi bi-box-seam text-secondary me-1"></i> Itens Selecionados
        </span>
        <span class="badge bg-secondary" v-if="itens_pedido.length > 0">
            @{{ itens_pedido.length }} @{{ itens_pedido.length === 1 ? 'item' : 'itens' }}
        </span>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
            <table class="table table-hover align-middle mb-0 text-center">
                <thead class="table-light sticky-top" style="top: 0; z-index: 2;">
                <tr>
                    <th style="width: 100px; font-size: 1.2875rem;">Qtd</th>
                    <th class="text-start" style="font-size: 1.2875rem;">Produto</th>
                    <th style="font-size: 1.2875rem;">Sabor</th>
                    <th style="width: 150px; font-size: 1.2875rem;">Tamanho</th>
                    <th style="width: 190px; font-size: 1.2875rem;">Valor</th>
                    <th :style="{ width: isEditing ? '130px' : '95px', fontSize: '1.2875rem' }">Ação</th>
                </tr>
                </thead>
                <tbody>
                <tr v-if="itens_pedido.length === 0">
                    <td colspan="6" class="py-4 text-center text-muted">
                        <i class="bi bi-cart-x d-block text-secondary opacity-50 mb-2" style="font-size: 2.2375rem;"></i>
                        <span class="fw-semibold d-block">Nenhum item adicionado ao pedido</span>
                        <small class="text-muted">Selecione o produto, sabor, tamanho e quantidade acima e clique no botão <strong>+</strong> para adicionar.</small>
                    </td>
                </tr>
                <tr v-else v-for="(item, index) in itens_pedido" :key="index">
                    <td>
                        <span class="badge bg-light text-dark border px-2 py-1 fw-bold" style="font-size: 1.3375rem;">
                            @{{ item.quantidade }}x
                        </span>
                    </td>
                    <td class="text-start">
                        <span class="fw-bold text-dark">@{{ item.produto }}</span>
                        <span v-if="item.pronta_entrega" class="badge-vendas badge-vendas-primary badge-vendas-sm ms-2">
                            <i class="bi bi-lightning-charge-fill"></i> Pronta entrega
                        </span>
                        <label v-else-if="isEditing && item.produzido_original"
                               class="d-inline-flex align-items-center gap-1 ms-2 badge-vendas badge-vendas-sm"
                               :class="item.produzido ? 'badge-vendas-success' : 'badge-vendas-neutral'"
                               style="cursor: pointer; user-select: none;"
                               :title="item.produzido ? 'Clique para desmarcar como produzido' : 'Clique para marcar como produzido novamente'">
                            <input type="checkbox"
                                   class="form-check-input m-0"
                                   v-model="item.produzido"
                                   style="cursor: pointer; width: 0.95em; height: 0.95em;">
                            <span>@{{ item.produzido ? 'Produzido' : 'Não produzido' }}</span>
                        </label>
                        <span v-else-if="item.produzido" class="badge-vendas badge-vendas-success badge-vendas-sm ms-2">
                            <i class="bi bi-check-all"></i> Produzido
                        </span>
                    </td>
                    <td>
                        <span class="text-secondary">@{{ item.sabor || '-' }}</span>
                    </td>
                    <td>
                        <span class="badge bg-secondary text-white px-2 py-1" style="font-size: 1.1875rem;">
                            @{{ item.tamanho || '-' }}
                        </span>
                    </td>
                    <td>
                        <span class="fw-bold text-success" style="font-size: 1.3375rem;">
                            R$ @{{ Number(item.valor).toFixed(2).replace('.', ',') }}
                        </span>
                        <div v-if="item.quantidade > 1" class="text-muted small" style="font-size: 1.1875rem;">
                            (R$ @{{ Number(item.valor / item.quantidade).toFixed(2).replace('.', ',') }} un)
                        </div>
                    </td>
                    <td>
                        <div class="d-flex align-items-center justify-content-center gap-1">
                            <button v-if="isEditing"
                                    type="button"
                                    @click.prevent="abrirModalEditarPreco(index)"
                                    class="btn btn-sm btn-outline-primary border-0 p-1 px-2"
                                    title="Editar valor unitário"
                                    style="border-radius: 6px;">
                                <i class="bi bi-pencil-square" style="font-size: 1.3375rem;"></i>
                            </button>
                            <button type="button"
                                    @click.prevent="excluirItem(index)"
                                    class="btn btn-sm btn-outline-danger border-0 p-1 px-2"
                                    title="Remover item"
                                    style="border-radius: 6px;">
                                <i class="bi bi-trash3" style="font-size: 1.3375rem;"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                </tbody>
                <tfoot v-if="itens_pedido.length > 0" class="table-light border-top sticky-bottom" style="bottom: 0; z-index: 2;">
                <tr>
                    <td colspan="4" class="text-end fw-bold py-2 px-3 text-muted">
                        Subtotal dos Itens:
                    </td>
                    <td class="text-center fw-bold text-success py-2" style="font-size: 1.3375rem;">
                        R$ @{{ Number(valor_total_itens).toFixed(2).replace('.', ',') }}
                    </td>
                    <td></td>
                </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
