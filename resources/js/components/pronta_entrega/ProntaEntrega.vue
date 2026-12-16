<script>
export default {
    name: "ProntaEntrega",
    props: ['rota_pronta_entrega', 'rota_dependencias'],

    data() {
        return {
            itens: [],
            dependencias: {
                produtos: [],
                tipoProdutos: [],
                sabores: [],
                tamanhos: []
            },
            carregando: false,
            salvando: false,
            modal: false,
            isEditing: false,
            produtoEdicaoAtual: null,
            termoPesquisa: '',
            filtroTipo: '',
            filtroOrigem: '',
            form: {
                id: null,
                tipo_produto_id: '',
                sabor_id: '',
                tamanho_id: '',
                quantidade: 1
            }
        };
    },

    async mounted() {
        await Promise.all([
            this.buscarItens(),
            this.carregarDependencias()
        ]);
    },

    computed: {
        produtosDisponiveisModal() {
            const lista = [...(this.dependencias.produtos || [])];
            if (this.produtoEdicaoAtual && !lista.some(p => Number(p.id) === Number(this.produtoEdicaoAtual.id))) {
                lista.push(this.produtoEdicaoAtual);
            }
            return lista;
        },

        tiposModal() {
            const mapa = new Map();
            this.produtosDisponiveisModal.forEach(p => {
                if (p.tipo_produto && !mapa.has(Number(p.tipo_produto.id))) {
                    mapa.set(Number(p.tipo_produto.id), p.tipo_produto);
                }
            });
            return Array.from(mapa.values()).sort((a, b) => a.id - b.id);
        },

        saboresModalFiltrados() {
            if (!this.form.tipo_produto_id) return [];
            const tipoId = Number(this.form.tipo_produto_id);
            const mapa = new Map();
            this.produtosDisponiveisModal.forEach(p => {
                const pTipoId = Number(p.tipo_produto_id || p.tipo_produto?.id);
                if (pTipoId === tipoId && p.sabor && !mapa.has(Number(p.sabor.id))) {
                    mapa.set(Number(p.sabor.id), p.sabor);
                }
            });
            return Array.from(mapa.values()).sort((a, b) => a.descricao.localeCompare(b.descricao));
        },

        tamanhosModalFiltrados() {
            if (!this.form.tipo_produto_id || !this.form.sabor_id) return [];
            const tipoId = Number(this.form.tipo_produto_id);
            const saborId = Number(this.form.sabor_id);
            const mapa = new Map();
            this.produtosDisponiveisModal.forEach(p => {
                const pTipoId = Number(p.tipo_produto_id || p.tipo_produto?.id);
                const pSaborId = Number(p.sabor_id || p.sabor?.id);
                if (pTipoId === tipoId && pSaborId === saborId && p.tamanho && !mapa.has(Number(p.tamanho.id))) {
                    mapa.set(Number(p.tamanho.id), p.tamanho);
                }
            });
            return Array.from(mapa.values()).sort((a, b) => a.id - b.id);
        },

        produtoSelecionadoModal() {
            if (!this.form.tipo_produto_id || !this.form.sabor_id || !this.form.tamanho_id) {
                return null;
            }
            const tipoId = Number(this.form.tipo_produto_id);
            const saborId = Number(this.form.sabor_id);
            const tamanhoId = Number(this.form.tamanho_id);

            return this.produtosDisponiveisModal.find(p =>
                Number(p.tipo_produto_id || p.tipo_produto?.id) === tipoId &&
                Number(p.sabor_id || p.sabor?.id) === saborId &&
                Number(p.tamanho_id || p.tamanho?.id) === tamanhoId
            ) || null;
        },

        tiposDisponiveisFiltro() {
            const mapa = new Map();
            (this.dependencias.tipoProdutos || []).forEach(t => mapa.set(Number(t.id), t));
            (this.itens || []).forEach(item => {
                const tipo = item.produto?.tipo_produto;
                if (tipo && !mapa.has(Number(tipo.id))) {
                    mapa.set(Number(tipo.id), tipo);
                }
            });
            return Array.from(mapa.values()).sort((a, b) => a.id - b.id);
        },

        hasFiltrosAtivos() {
            return Boolean(this.termoPesquisa || this.filtroTipo || this.filtroOrigem);
        },

        itensFiltrados() {
            if (!Array.isArray(this.itens)) return [];

            return this.itens.filter(item => {
                if (this.termoPesquisa && this.termoPesquisa.trim()) {
                    const normalizar = (texto) => (texto || '')
                        .toString()
                        .toLowerCase()
                        .normalize('NFD')
                        .replace(/[\u0300-\u036f]/g, '');

                    const termo = normalizar(this.termoPesquisa.trim());
                    const tipo = normalizar(item.produto?.tipo_produto?.descricao);
                    const sabor = normalizar(item.produto?.sabor?.descricao);
                    const tamanho = normalizar(item.produto?.tamanho?.descricao);
                    const origem = item.pedido_origem_id ? normalizar(`pedido #${item.pedido_origem_id} ${item.pedido_origem_id}`) : 'manual';

                    if (
                        !tipo.includes(termo) &&
                        !sabor.includes(termo) &&
                        !tamanho.includes(termo) &&
                        !origem.includes(termo)
                    ) {
                        return false;
                    }
                }

                if (this.filtroTipo) {
                    const tipoId = item.produto?.tipo_produto_id || item.produto?.tipo_produto?.id;
                    if (String(tipoId) !== String(this.filtroTipo)) {
                        return false;
                    }
                }

                if (this.filtroOrigem === 'pedido' && !item.pedido_origem_id) {
                    return false;
                }
                if (this.filtroOrigem === 'manual' && item.pedido_origem_id) {
                    return false;
                }

                return true;
            });
        },

        totalUnidadesFiltradas() {
            return this.itensFiltrados.reduce((acc, item) => acc + Number(item.quantidade || 0), 0);
        }
    },

    watch: {
        'form.tipo_produto_id'(novo, antigo) {
            if (novo !== antigo) {
                const saborValido = this.saboresModalFiltrados.some(s => Number(s.id) === Number(this.form.sabor_id));
                if (!saborValido) {
                    this.form.sabor_id = '';
                    this.form.tamanho_id = '';
                }
            }
        },

        'form.sabor_id'(novo, antigo) {
            if (novo !== antigo) {
                const tamanhoValido = this.tamanhosModalFiltrados.some(t => Number(t.id) === Number(this.form.tamanho_id));
                if (!tamanhoValido) {
                    this.form.tamanho_id = '';
                }
            }
        }
    },

    methods: {
        formatarValor(valor) {
            if (valor === null || valor === undefined || valor === '') return 'R$ 0,00';
            const num = parseFloat(valor);
            if (Number.isNaN(num)) return 'R$ 0,00';
            return num.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
        },

        limparFiltros() {
            this.termoPesquisa = '';
            this.filtroTipo = '';
            this.filtroOrigem = '';
        },

        async carregarDependencias() {
            try {
                const endpoint = this.rota_dependencias || '/vendas/pronta-entrega/dependencias';
                const response = await axios.get(endpoint);
                if (response.data) {
                    this.dependencias = response.data;
                }
            } catch (error) {
                window.Toast?.fire({ icon: 'error', title: 'Erro ao carregar produtos do catálogo.' });
            }
        },

        async buscarItens() {
            this.carregando = true;
            try {
                const endpoint = this.rota_pronta_entrega || '/vendas/pronta-entrega';
                const response = await axios.get(endpoint);
                this.itens = response.data || [];
            } catch (error) {
                window.Toast?.fire({ icon: 'error', title: 'Erro ao carregar itens à pronta entrega.' });
            } finally {
                this.carregando = false;
            }
        },

        abrirModalCriar() {
            this.isEditing = false;
            this.produtoEdicaoAtual = null;
            this.form = {
                id: null,
                tipo_produto_id: '',
                sabor_id: '',
                tamanho_id: '',
                quantidade: 1
            };
            this.modal = true;
        },

        abrirModalEditar(item) {
            this.isEditing = true;
            this.produtoEdicaoAtual = item.produto || null;
            this.form = {
                id: item.id,
                tipo_produto_id: item.produto?.tipo_produto_id || item.produto?.tipo_produto?.id || '',
                sabor_id: item.produto?.sabor_id || item.produto?.sabor?.id || '',
                tamanho_id: item.produto?.tamanho_id || item.produto?.tamanho?.id || '',
                quantidade: Number(item.quantidade) || 1
            };
            this.modal = true;
        },

        fecharModal() {
            this.modal = false;
            this.salvando = false;
            this.produtoEdicaoAtual = null;
        },

        async salvarItem() {
            const produto = this.produtoSelecionadoModal;
            if (!produto) {
                window.Toast?.fire({ icon: 'warning', title: 'Selecione uma combinação válida de tipo, sabor e tamanho.' });
                return;
            }

            const qtd = Number(this.form.quantidade);
            if (!Number.isInteger(qtd) || qtd < 1) {
                window.Toast?.fire({ icon: 'warning', title: 'Informe uma quantidade inteira maior ou igual a 1.' });
                return;
            }

            this.salvando = true;
            try {
                const base = this.rota_pronta_entrega || '/vendas/pronta-entrega';
                const endpoint = this.isEditing
                    ? `${base}/${this.form.id}/update`
                    : `${base}/store`;

                const response = await axios.post(endpoint, {
                    produto_id: produto.id,
                    quantidade: qtd
                });

                window.Toast?.fire({
                    icon: 'success',
                    title: response.data?.message || 'Item salvo com sucesso!'
                });

                this.fecharModal();
                await this.buscarItens();
            } catch (error) {
                const erros = error.response?.data?.errors;
                const primeiroErro = erros ? Object.values(erros).flat()[0] : null;
                window.Toast?.fire({
                    icon: 'error',
                    title: primeiroErro || error.response?.data?.message || 'Erro ao salvar item à pronta entrega.'
                });
            } finally {
                this.salvando = false;
            }
        },

        excluirItem(item) {
            const descricao = [
                item.produto?.tipo_produto?.descricao,
                item.produto?.sabor?.descricao,
                item.produto?.tamanho?.descricao
            ].filter(Boolean).join(' - ');

            Swal.fire({
                title: 'Excluir item?',
                text: `Deseja remover "${descricao}" (${item.quantidade}x) da lista de pronta entrega?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sim, excluir',
                cancelButtonText: 'Cancelar'
            }).then(async (result) => {
                if (!result.isConfirmed) return;

                try {
                    const base = this.rota_pronta_entrega || '/vendas/pronta-entrega';
                    await axios.post(`${base}/${item.id}/destroy`);

                    window.Toast?.fire({
                        icon: 'success',
                        title: 'Item removido da pronta entrega!'
                    });

                    await this.buscarItens();
                } catch (error) {
                    window.Toast?.fire({
                        icon: 'error',
                        title: error.response?.data?.message || 'Erro ao excluir item.'
                    });
                }
            });
        }
    }
};
</script>
