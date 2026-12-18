<script>
export default {
    name: 'Clientes',
    props: ['rota_clientes', 'vendedores_lista'],
    data() {
        return {
            registros: [],
            termoPesquisa: '',
            filtroVendedor: '',
            carregando: false
        };
    },

    async mounted() {
        await this.buscarClientes();
    },

    computed: {
        vendedores() {
            const mapa = new Map();
            if (Array.isArray(this.vendedores_lista)) {
                this.vendedores_lista.forEach(v => {
                    if (v && v.id) {
                        mapa.set(v.id, v.nome);
                    }
                });
            }
            if (Array.isArray(this.registros)) {
                this.registros.forEach(r => {
                    if (r.vendedor_id && r.vendedor && !mapa.has(r.vendedor_id)) {
                        mapa.set(r.vendedor_id, r.vendedor);
                    }
                });
            }
            return Array.from(mapa, ([id, nome]) => ({ id, nome })).sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
        },

        hasFiltrosAtivos() {
            return Boolean(this.termoPesquisa || this.filtroVendedor);
        },

        registrosFiltrados() {
            const termo = this.normalizarTexto(this.termoPesquisa);
            const termoNumero = termo.replace('#', '');

            return this.registros
                .filter(item => {
                    if (this.filtroVendedor && String(item.vendedor_id) !== String(this.filtroVendedor)) {
                        return false;
                    }

                    if (termo) {
                        const numero = String(item.pedido_id || '');
                        const cliente = this.normalizarTexto(item.cliente);
                        const vendedor = this.normalizarTexto(item.vendedor);

                        if (!numero.includes(termoNumero) && !cliente.includes(termo) && !vendedor.includes(termo)) {
                            return false;
                        }
                    }

                    return true;
                })
                .sort((a, b) => {
                    const cmp = String(a.cliente || '').localeCompare(String(b.cliente || ''), 'pt-BR', { sensitivity: 'base' });
                    return cmp !== 0 ? cmp : (Number(a.pedido_id) - Number(b.pedido_id));
                });
        }
    },

    methods: {
        normalizarTexto(texto) {
            return String(texto || '')
                .trim()
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '');
        },

        limparFiltros() {
            this.termoPesquisa = '';
            this.filtroVendedor = '';
        },

        async buscarClientes() {
            this.carregando = true;
            try {
                const endpoint = this.rota_clientes || '/vendas/clientes';
                const response = await axios.get(endpoint);
                this.registros = Array.isArray(response.data) ? response.data : [];
            } catch (error) {
                window.Toast?.fire({
                    icon: 'error',
                    title: 'Erro ao carregar a listagem de clientes.'
                });
            } finally {
                this.carregando = false;
            }
        }
    }
};
</script>
