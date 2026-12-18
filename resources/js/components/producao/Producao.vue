<script>
    import { marcarComoFeito } from "../../funcoes/pedidos";

    export default {
        name: "producao",
        props: {
            tipos_produtos: {
                type: Array,
                default: () => [],
            },
            rota_producao: {
                type: String,
                default: '/vendas/producao',
            },
        },
        data() {
            const primeiroTipo = this.tipos_produtos && this.tipos_produtos.length > 0 ? this.tipos_produtos[0] : null;
            const primeiroSabor = primeiroTipo && Array.isArray(primeiroTipo.sabores) && primeiroTipo.sabores.length > 0
                ? primeiroTipo.sabores[0]
                : null;

            return {
                tipoSelecionadoId: primeiroTipo ? primeiroTipo.id : null,
                saborSelecionadoId: primeiroSabor ? primeiroSabor.id : null,
                carregandoTamanhoId: null,
                modal: false,
                dadosModal: [],
                tipoModal: '',
                saborModal: '',
                tamanhoModal: '',
                termoPesquisa: '',
                filtroProducao: '',
            };
        },

        methods: {
            selecionarTipo(tipoId) {
                this.tipoSelecionadoId = tipoId;
                const tipo = this.tipos_produtos.find(t => t.id === tipoId);
                const primeiroSabor = tipo && Array.isArray(tipo.sabores) && tipo.sabores.length > 0
                    ? tipo.sabores[0]
                    : null;
                this.saborSelecionadoId = primeiroSabor ? primeiroSabor.id : null;
            },

            selecionarSabor(saborId) {
                this.saborSelecionadoId = saborId;
            },

            limparFiltros() {
                this.termoPesquisa = '';
                this.filtroProducao = '';
            },

            async filtrarItens(tipo_produto_id, tipo_descricao, sabor_id, sabor_descricao, tamanho_id, tamanho_descricao = '') {
                if (this.carregandoTamanhoId !== null) {
                    return;
                }

                this.carregandoTamanhoId = tamanho_id;
                try {
                    this.limparFiltros();
                    const endpoint = this.rota_producao || '/vendas/producao';
                    const response = await axios.get(endpoint, {
                        params: {
                            tipo_produto_id: tipo_produto_id,
                            sabor_id: sabor_id,
                            tamanho_id: tamanho_id,
                        },
                    });
                    if (response.status === 200 || response.status === 201) {
                        this.dadosModal = response?.data || [];
                        this.tipoModal = tipo_descricao || '';
                        this.saborModal = sabor_descricao || '';
                        this.tamanhoModal = tamanho_descricao || '';
                        this.modal = true;
                    }
                } catch (error) {
                    window.Toast.fire({
                        icon: 'error',
                        title: `Erro ao buscar produtos do sabor ${sabor_descricao}.`,
                    });
                } finally {
                    this.carregandoTamanhoId = null;
                }
            },

            async marcarProdutoComoFeito(pedido_id, produto_id, pedido_produto_id = null) {
                const ok = await marcarComoFeito(pedido_id, produto_id, pedido_produto_id);
                if (!ok) {
                    return;
                }

                if (this.dadosModal && Array.isArray(this.dadosModal)) {
                    const pedido = this.dadosModal.find(p => p.id === pedido_id);
                    if (pedido && pedido.produtos) {
                        pedido.produtos
                            .filter(pr => {
                                if (pedido_produto_id !== null && pr?.pivot?.id) {
                                    return Number(pr.pivot.id) === Number(pedido_produto_id);
                                }
                                return pr.id === produto_id;
                            })
                            .forEach(prod => {
                                if (prod && prod.pivot) {
                                    this.$set(prod.pivot, 'produzido', true);
                                }
                            });
                    }
                }
            },

            fecharModal() {
                this.modal = false;
                this.tipoModal = '';
                this.saborModal = '';
                this.tamanhoModal = '';
                this.limparFiltros();
            },
        },

        computed: {
            tipoAtual() {
                if (!this.tipos_produtos || this.tipos_produtos.length === 0) {
                    return null;
                }

                return this.tipos_produtos.find(tipo => tipo.id === this.tipoSelecionadoId) || this.tipos_produtos[0];
            },

            saboresTipoAtual() {
                return this.tipoAtual && Array.isArray(this.tipoAtual.sabores)
                    ? this.tipoAtual.sabores
                    : [];
            },

            saborAtual() {
                if (!this.saboresTipoAtual || this.saboresTipoAtual.length === 0) {
                    return null;
                }

                return this.saboresTipoAtual.find(sabor => sabor.id === this.saborSelecionadoId) || this.saboresTipoAtual[0];
            },

            tamanhosSaborAtual() {
                return this.saborAtual && Array.isArray(this.saborAtual.tamanhos)
                    ? this.saborAtual.tamanhos
                    : [];
            },

            hasFiltrosAtivos() {
                return Boolean(this.termoPesquisa || this.filtroProducao);
            },

            itensModal() {
                if (!this.dadosModal || !Array.isArray(this.dadosModal)) return [];

                const itens = [];
                this.dadosModal.forEach(pedido => {
                    if (Array.isArray(pedido.produtos)) {
                        pedido.produtos.forEach((produto, idx) => {
                            const pivotId = produto.pivot && produto.pivot.id ? produto.pivot.id : null;
                            itens.push({
                                chave: pivotId ? `pivot-${pivotId}` : `${pedido.id}-${produto.id}-${idx}`,
                                pedido_id: pedido.id,
                                pivot_id: pivotId,
                                cliente_nome: pedido.cliente?.nome || '-',
                                produto: produto,
                            });
                        });
                    }
                });

                return itens;
            },

            dadosModalFiltrados() {
                return this.itensModal.filter(item => {
                    // 1. Filtro por Cliente
                    if (this.termoPesquisa && this.termoPesquisa.trim()) {
                        const normalizar = (texto) => (texto || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
                        const termo = normalizar(this.termoPesquisa.trim());
                        const nomeCliente = normalizar(item.cliente_nome);
                        if (!nomeCliente.includes(termo)) {
                            return false;
                        }
                    }

                    // 2. Filtro por Produção (feito ou à fazer)
                    const produzido = Boolean(item.produto?.pivot?.produzido);
                    if (this.filtroProducao === 'feito' && !produzido) {
                        return false;
                    }
                    if (this.filtroProducao === 'a_fazer' && produzido) {
                        return false;
                    }

                    return true;
                });
            },

            totalItens() {
                return this.dadosModalFiltrados.reduce((acc, item) => {
                    return acc + Number(item.produto?.pivot?.quantidade || 0);
                }, 0);
            },

            totalItensFeitos() {
                return this.dadosModalFiltrados.reduce((acc, item) => {
                    return item.produto?.pivot?.produzido
                        ? acc + Number(item.produto?.pivot?.quantidade || 0)
                        : acc;
                }, 0);
            },

            totalItensAFazer() {
                return this.totalItens - this.totalItensFeitos;
            },
        },
    };
</script>
