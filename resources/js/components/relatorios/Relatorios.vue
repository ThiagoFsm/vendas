<script>
export default {
    name: 'Relatorios',
    props: ['rota_relatorios', 'rota_exportar_pdf'],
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
                    descricao: 'Total de sobremesas vendidas em pedidos ativos, agrupadas por sabor em ordem alfabética'
                }
            ],
            abaAtiva: 'pedidos',
            carregando: false,
            exportandoPdf: false,
            termoBuscaPedidos: '',
            filtroVendedor: '',
            filtroPagamento: '',
            termoBuscaSobremesas: '',
            filtroSabor: '',
            filtroTamanho: '',
            pedidos: [],
            vendedores: [],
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

        vendedoresDisponiveis() {
            const mapa = new Map();
            if (Array.isArray(this.vendedores)) {
                this.vendedores.forEach(v => {
                    if (v && v.id) {
                        mapa.set(Number(v.id), v.nome);
                    }
                });
            }
            if (Array.isArray(this.pedidos)) {
                this.pedidos.forEach(p => {
                    if (p.vendedor_id && !mapa.has(Number(p.vendedor_id))) {
                        mapa.set(Number(p.vendedor_id), p.vendedor || '-');
                    }
                });
            }
            return Array.from(mapa, ([id, nome]) => ({ id, nome }))
                .sort((a, b) => (a.nome || '').localeCompare(b.nome || '', 'pt-BR'));
        },

        hasFiltrosPedidosAtivos() {
            return Boolean(this.termoBuscaPedidos || this.filtroVendedor || this.filtroPagamento);
        },

        pedidosFiltrados() {
            const termo = this.normalizarTexto(this.termoBuscaPedidos);
            const termoNumero = termo.replace(/#/g, '');

            return this.pedidos.filter(pedido => {
                if (this.filtroVendedor && String(pedido.vendedor_id) !== String(this.filtroVendedor)) {
                    return false;
                }

                if (this.filtroPagamento === 'pago' && !pedido.pago) {
                    return false;
                }

                if (this.filtroPagamento === 'pendente' && pedido.pago) {
                    return false;
                }

                if (termo) {
                    const numero = String(pedido.id || '');
                    const cliente = this.normalizarTexto(pedido.cliente);
                    const vendedor = this.normalizarTexto(pedido.vendedor);

                    const match = (termoNumero && numero.includes(termoNumero)) ||
                        cliente.includes(termo) ||
                        vendedor.includes(termo);

                    if (!match) {
                        return false;
                    }
                }

                return true;
            });
        },

        totaisPedidos() {
            return this.pedidosFiltrados.reduce((acc, pedido) => {
                acc.quantidade_itens += Number(pedido.quantidade_itens) || 0;
                acc.valor_produtos += Number(pedido.valor_produtos) || 0;
                acc.valor_uber += Number(pedido.valor_uber) || 0;
                acc.valor_antecipado += Number(pedido.valor_antecipado) || 0;
                acc.valor_restante += Number(pedido.valor_restante) || 0;
                acc.troco += Number(pedido.troco) || 0;
                acc.valor_total += Number(pedido.valor_total) || 0;
                return acc;
            }, {
                quantidade_itens: 0,
                valor_produtos: 0,
                valor_uber: 0,
                valor_antecipado: 0,
                valor_restante: 0,
                troco: 0,
                valor_total: 0
            });
        },

        saboresDisponiveis() {
            const set = new Set();
            if (Array.isArray(this.sobremesas)) {
                this.sobremesas.forEach(item => {
                    if (item && item.sabor && String(item.sabor).trim() !== '') {
                        set.add(String(item.sabor).trim());
                    }
                });
            }
            return Array.from(set).sort((a, b) => a.localeCompare(b, 'pt-BR'));
        },

        tamanhosDisponiveis() {
            const set = new Set();
            if (Array.isArray(this.sobremesas)) {
                this.sobremesas.forEach(item => {
                    if (item && item.tamanho && String(item.tamanho).trim() !== '') {
                        set.add(String(item.tamanho).trim());
                    }
                });
            }
            return Array.from(set).sort((a, b) => a.localeCompare(b, 'pt-BR'));
        },

        hasFiltrosSobremesasAtivos() {
            return Boolean(this.termoBuscaSobremesas || this.filtroSabor || this.filtroTamanho);
        },

        sobremesasFiltradas() {
            const termo = this.normalizarTexto(this.termoBuscaSobremesas);

            return this.sobremesas.filter(item => {
                if (this.filtroSabor && String(item.sabor || '').trim() !== this.filtroSabor) {
                    return false;
                }

                if (this.filtroTamanho && String(item.tamanho || '').trim() !== this.filtroTamanho) {
                    return false;
                }

                if (termo && !this.normalizarTexto(item.sabor).includes(termo)) {
                    return false;
                }

                return true;
            });
        },

        totalQuantidadeSobremesas() {
            return this.sobremesasFiltradas.reduce((acc, item) => {
                return acc + (Number(item.quantidade) || 0);
            }, 0);
        },

        registrosAbaAtualVazios() {
            return this.abaAtiva === 'sobremesas'
                ? this.sobremesasFiltradas.length === 0
                : this.pedidosFiltrados.length === 0;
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

        limparFiltrosPedidos() {
            this.termoBuscaPedidos = '';
            this.filtroVendedor = '';
            this.filtroPagamento = '';
        },

        limparFiltrosSobremesas() {
            this.termoBuscaSobremesas = '';
            this.filtroSabor = '';
            this.filtroTamanho = '';
        },

        async exportarPdf() {
            if (this.exportandoPdf || this.carregando || this.registrosAbaAtualVazios) {
                return;
            }

            this.exportandoPdf = true;
            try {
                const endpoint = this.rota_exportar_pdf || '/vendas/relatorios/exportar-pdf';
                const params = this.abaAtiva === 'sobremesas'
                    ? {
                        aba: 'sobremesas',
                        termo: this.termoBuscaSobremesas || undefined,
                        sabor: this.filtroSabor || undefined,
                        tamanho: this.filtroTamanho || undefined,
                    }
                    : {
                        aba: 'pedidos',
                        termo: this.termoBuscaPedidos || undefined,
                        vendedor_id: this.filtroVendedor || undefined,
                        pagamento: this.filtroPagamento || undefined,
                    };

                const response = await axios.get(endpoint, {
                    params,
                    responseType: 'blob',
                });

                const disposition = response.headers?.['content-disposition'] || '';
                const matchNome = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/i);
                const nomeArquivo = matchNome && matchNome[1]
                    ? matchNome[1].replace(/['"]/g, '')
                    : `relatorio-${this.abaAtiva}.pdf`;

                const blob = new Blob([response.data], { type: 'application/pdf' });
                const url = window.URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.setAttribute('download', nomeArquivo);
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.URL.revokeObjectURL(url);
            } catch (error) {
                window.Toast?.fire({
                    icon: 'error',
                    title: 'Erro ao gerar o PDF do relatório.'
                });
            } finally {
                this.exportandoPdf = false;
            }
        },

        async carregarDados() {
            this.carregando = true;
            try {
                const endpoint = this.rota_relatorios || '/vendas/relatorios';
                const response = await axios.get(endpoint);
                this.pedidos = Array.isArray(response?.data?.pedidos) ? response.data.pedidos : [];
                this.vendedores = Array.isArray(response?.data?.vendedores) ? response.data.vendedores : [];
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
