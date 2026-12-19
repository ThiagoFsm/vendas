<script>
    import { marcarComoFeito } from "../../funcoes/pedidos";

    export default {
        name: "producao",
        props: {
            rota_producao: {
                type: String,
                default: '/vendas/producao',
            },
            sabores_lista: {
                type: Array,
                default: () => [],
            },
            tamanhos_lista: {
                type: Array,
                default: () => [],
            },
            tipos_produtos_lista: {
                type: Array,
                default: () => [],
            },
        },

        data() {
            return {
                itens: [],
                carregando: false,
                marcandoChaves: {},
                termoPesquisa: '',
                filtroTipoProduto: '',
                filtroSabor: '',
                filtroTamanho: '',
                filtroData: '',
                filtroPeriodo: '',
                filtroProducao: '',
            };
        },

        async mounted() {
            await this.buscarItens();
        },

        computed: {
            tiposProdutos() {
                if (!Array.isArray(this.tipos_produtos_lista)) {
                    return [];
                }

                return [...this.tipos_produtos_lista]
                    .filter(tipo => tipo && tipo.id)
                    .sort((a, b) => (a.descricao || '').localeCompare(b.descricao || '', 'pt-BR'));
            },

            sabores() {
                if (!Array.isArray(this.sabores_lista)) {
                    return [];
                }

                return [...this.sabores_lista]
                    .filter(sabor => sabor && sabor.id)
                    .sort((a, b) => (a.descricao || '').localeCompare(b.descricao || '', 'pt-BR'));
            },

            tamanhos() {
                if (!Array.isArray(this.tamanhos_lista)) {
                    return [];
                }

                return [...this.tamanhos_lista]
                    .filter(tamanho => tamanho && tamanho.id)
                    .sort((a, b) => Number(a.id) - Number(b.id));
            },

            hasFiltrosAtivos() {
                return Boolean(
                    this.termoPesquisa ||
                    this.filtroTipoProduto ||
                    this.filtroSabor ||
                    this.filtroTamanho ||
                    this.filtroData ||
                    this.filtroPeriodo ||
                    this.filtroProducao
                );
            },

            itensFiltrados() {
                if (!Array.isArray(this.itens)) {
                    return [];
                }

                const normalizar = (texto) => (texto || '')
                    .toString()
                    .toLowerCase()
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '');

                const termoNormalizado = this.termoPesquisa && this.termoPesquisa.trim()
                    ? normalizar(this.termoPesquisa.trim())
                    : '';

                return this.itens.filter(item => {
                    // 1. Pesquisa por nome do cliente
                    if (termoNormalizado) {
                        const nomeCliente = normalizar(item.cliente_nome);
                        if (!nomeCliente.includes(termoNormalizado)) {
                            return false;
                        }
                    }

                    // 2. Filtro por Tipo de Produto
                    if (this.filtroTipoProduto && String(item.tipo_produto_id) !== String(this.filtroTipoProduto)) {
                        return false;
                    }

                    // 3. Filtro por Sabor
                    if (this.filtroSabor && String(item.sabor_id) !== String(this.filtroSabor)) {
                        return false;
                    }

                    // 4. Filtro por Tamanho
                    if (this.filtroTamanho && String(item.tamanho_id) !== String(this.filtroTamanho)) {
                        return false;
                    }

                    // 5. Filtro por Data
                    if (this.filtroData) {
                        if (!item.data || !String(item.data).startsWith(this.filtroData)) {
                            return false;
                        }
                    }

                    // 6. Filtro por Período (Manhã, Tarde, Noite)
                    if (this.filtroPeriodo && item.periodo !== this.filtroPeriodo) {
                        return false;
                    }

                    // 7. Filtro por Status de Produção
                    if (this.filtroProducao === 'feito' && !item.produzido) {
                        return false;
                    }
                    if (this.filtroProducao === 'a_fazer' && item.produzido) {
                        return false;
                    }
                    if (this.filtroProducao === 'pronta_entrega' && !item.pronta_entrega) {
                        return false;
                    }

                    return true;
                });
            },

            totalItens() {
                return this.itensFiltrados.reduce((acc, item) => acc + Number(item.quantidade || 0), 0);
            },

            totalItensFeitos() {
                return this.itensFiltrados.reduce((acc, item) => {
                    return item.produzido ? acc + Number(item.quantidade || 0) : acc;
                }, 0);
            },

            totalItensAFazer() {
                return this.totalItens - this.totalItensFeitos;
            },
        },

        methods: {
            async buscarItens() {
                this.carregando = true;
                try {
                    const endpoint = this.rota_producao || '/vendas/producao';
                    const response = await axios.get(endpoint);
                    this.itens = Array.isArray(response?.data) ? response.data : [];
                } catch (error) {
                    window.Toast.fire({
                        icon: 'error',
                        title: 'Erro ao carregar itens de produção.',
                    });
                } finally {
                    this.carregando = false;
                }
            },

            limparFiltros() {
                this.termoPesquisa = '';
                this.filtroTipoProduto = '';
                this.filtroSabor = '';
                this.filtroTamanho = '';
                this.filtroData = '';
                this.filtroPeriodo = '';
                this.filtroProducao = '';
            },

            formatarData(dataStr) {
                if (!dataStr) return '-';
                if (typeof dataStr === 'string' && dataStr.includes('-')) {
                    const partes = dataStr.split('T')[0].split('-');
                    if (partes.length === 3) {
                        return `${partes[2]}/${partes[1]}/${partes[0]}`;
                    }
                }
                return dataStr;
            },

            formatarHora(horaStr) {
                if (!horaStr) return '';
                if (typeof horaStr === 'string' && horaStr.length >= 5) {
                    return horaStr.slice(0, 5);
                }
                return horaStr;
            },

            classePeriodo(periodo) {
                if (periodo === 'Manhã') return 'badge-vendas-warning';
                if (periodo === 'Tarde') return 'badge-vendas-primary';
                if (periodo === 'Noite') return 'badge-vendas-dark';
                return 'badge-vendas-neutral';
            },

            iconePeriodo(periodo) {
                if (periodo === 'Manhã') return 'bi-sunrise';
                if (periodo === 'Tarde') return 'bi-sun';
                if (periodo === 'Noite') return 'bi-moon-stars';
                return 'bi-clock';
            },

            async marcarProdutoComoFeito(item) {
                if (!item || item.produzido || this.marcandoChaves[item.chave]) {
                    return;
                }

                this.$set(this.marcandoChaves, item.chave, true);
                try {
                    const ok = await marcarComoFeito(item.pedido_id, item.produto_id, item.pivot_id);
                    if (ok) {
                        this.$set(item, 'produzido', true);
                    }
                } finally {
                    this.$delete(this.marcandoChaves, item.chave);
                }
            },
        },
    };
</script>
