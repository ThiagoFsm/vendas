<script>
    import { marcarComoFeito } from "../../funcoes/pedidos";

    export default {
        name: "producao",
        props: {
            sabores: {
                type: Array,
                default: () => [],
            },
            rota_producao: {
                type: String,
                default: '/vendas/producao',
            },
        },
        data() {
            return {
                saborSelecionadoId: this.sabores && this.sabores.length > 0 ? this.sabores[0].id : null,
                carregandoTamanhoId: null,
                modal: false,
                dadosModal: [],
                saborModal: '',
                tamanhoModal: '',
                termoPesquisa: '',
                filtroProducao: '',
            };
        },

        methods: {
            selecionarSabor(saborId) {
                this.saborSelecionadoId = saborId;
            },

            limparFiltros() {
                this.termoPesquisa = '';
                this.filtroProducao = '';
            },

            async filtrarItens(sabor_id, sabor_descricao, tamanho_id, tamanho_descricao = '') {
                if (this.carregandoTamanhoId !== null) {
                    return;
                }

                this.carregandoTamanhoId = tamanho_id;
                try {
                    this.limparFiltros();
                    const endpoint = this.rota_producao || '/vendas/producao';
                    const response = await axios.get(endpoint, {
                        params: {
                            sabor_id: sabor_id,
                            tamanho_id: tamanho_id,
                        },
                    });
                    if (response.status === 200 || response.status === 201) {
                        this.dadosModal = response?.data || [];
                        this.saborModal = sabor_descricao;
                        this.tamanhoModal = tamanho_descricao;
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

            async marcarProdutoComoFeito(pedido_id, produto_id) {
                const ok = await marcarComoFeito(pedido_id, produto_id);
                if (!ok) {
                    return;
                }

                if (this.dadosModal && Array.isArray(this.dadosModal)) {
                    const pedido = this.dadosModal.find(p => p.id === pedido_id);
                    if (pedido && pedido.produtos) {
                        pedido.produtos
                            .filter(pr => pr.id === produto_id)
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
                this.saborModal = '';
                this.tamanhoModal = '';
                this.limparFiltros();
            },
        },

        computed: {
            saborAtual() {
                if (!this.sabores || this.sabores.length === 0) {
                    return null;
                }

                return this.sabores.find(sabor => sabor.id === this.saborSelecionadoId) || this.sabores[0];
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
                        pedido.produtos.forEach(produto => {
                            itens.push({
                                chave: `${pedido.id}-${produto.id}`,
                                pedido_id: pedido.id,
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
                if (!this.dadosModal || !Array.isArray(this.dadosModal)) return 0;
                return this.dadosModal.reduce((acc, pedido) => {
                    const qtd = pedido.produtos?.reduce((s, p) => s + Number(p.pivot?.quantidade || 0), 0) || 0;
                    return acc + qtd;
                }, 0);
            },

            totalItensFeitos() {
                if (!this.dadosModal || !Array.isArray(this.dadosModal)) return 0;
                return this.dadosModal.reduce((acc, pedido) => {
                    const feitos = pedido.produtos?.reduce((s, p) => {
                        return p.pivot?.produzido ? s + Number(p.pivot?.quantidade || 0) : s;
                    }, 0) || 0;
                    return acc + feitos;
                }, 0);
            },

            totalItensAFazer() {
                return this.totalItens - this.totalItensFeitos;
            },
        },
    };
</script>
