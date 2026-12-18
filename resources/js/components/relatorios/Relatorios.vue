<script>
export default {
    name: 'Relatorios',
    props: ['rota_relatorios'],
    data() {
        return {
            abas: [
                {
                    id: 'pedidos',
                    titulo: 'Pedidos',
                    descricao: 'Resumo financeiro e quantitativo dos pedidos ativos'
                },
                {
                    id: 'sobremesas',
                    titulo: 'Sobremesas',
                    descricao: 'Total de sobremesas vendidas em pedidos ativos, ordenadas pela maior quantidade'
                }
            ],
            abaAtiva: 'pedidos',
            carregando: false,
            termoBuscaPedidos: '',
            termoBuscaSobremesas: '',
            pedidos: [],
            sobremesas: []
        };
    },

    async mounted() {
        await this.carregarDados();
    },

    computed: {
        abaAtual() {
            return this.abas.find(a => a.id === this.abaAtiva) || this.abas[0];
        },

        pedidosFiltrados() {
            const termo = this.normalizarTexto(this.termoBuscaPedidos);
            if (!termo) {
                return this.pedidos;
            }

            return this.pedidos.filter(pedido => {
                const numero = String(pedido.id || '');
                const cliente = this.normalizarTexto(pedido.cliente);
                const vendedor = this.normalizarTexto(pedido.vendedor);

                return numero.includes(termo.replace('#', '')) ||
                    cliente.includes(termo) ||
                    vendedor.includes(termo);
            });
        },

        totaisPedidos() {
            return this.pedidosFiltrados.reduce((acc, pedido) => {
                acc.quantidade_itens += Number(pedido.quantidade_itens) || 0;
                acc.valor_produtos += Number(pedido.valor_produtos) || 0;
                acc.valor_uber += Number(pedido.valor_uber) || 0;
                acc.valor_antecipado += Number(pedido.valor_antecipado) || 0;
                acc.valor_restante += Number(pedido.valor_restante) || 0;
                acc.estorno += Number(pedido.estorno) || 0;
                acc.valor_total += Number(pedido.valor_total) || 0;
                return acc;
            }, {
                quantidade_itens: 0,
                valor_produtos: 0,
                valor_uber: 0,
                valor_antecipado: 0,
                valor_restante: 0,
                estorno: 0,
                valor_total: 0
            });
        },

        sobremesasFiltradas() {
            const termo = this.normalizarTexto(this.termoBuscaSobremesas);
            if (!termo) {
                return this.sobremesas;
            }

            return this.sobremesas.filter(item => {
                return this.normalizarTexto(item.sabor).includes(termo);
            });
        },

        totalQuantidadeSobremesas() {
            return this.sobremesasFiltradas.reduce((acc, item) => {
                return acc + (Number(item.quantidade) || 0);
            }, 0);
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

        selecionarAba(abaId) {
            this.abaAtiva = abaId;
        },

        async carregarDados() {
            this.carregando = true;
            try {
                const endpoint = this.rota_relatorios || '/vendas/relatorios';
                const response = await axios.get(endpoint);
                this.pedidos = Array.isArray(response?.data?.pedidos) ? response.data.pedidos : [];
                this.sobremesas = Array.isArray(response?.data?.sobremesas) ? response.data.sobremesas : [];
            } catch (error) {
                window.Toast?.fire({
                    icon: 'error',
                    title: 'Erro ao carregar os dados dos relatórios.'
                });
            } finally {
                this.carregando = false;
            }
        },

        textoOuTraco(valor) {
            if (valor === null || valor === undefined || String(valor).trim() === '') {
                return '-';
            }
            return valor;
        },

        numeroOuTraco(valor) {
            if (valor === null || valor === undefined || valor === '') {
                return '-';
            }
            const num = Number(valor);
            return Number.isNaN(num) ? '-' : num;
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

        formatarMoeda(valor) {
            const num = Number(valor) || 0;
            return num.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
        },

        formatarMoedaOuTraco(valor, ocultarZero = false) {
            if (valor === null || valor === undefined || valor === '') {
                return '-';
            }
            const num = Number(valor);
            if (Number.isNaN(num)) {
                return '-';
            }
            if (ocultarZero && num <= 0) {
                return '-';
            }
            return this.formatarMoeda(num);
        }
    }
};
</script>
