export async function marcarComoFeito(pedido_id, produto_id, pedidoProdutoIdOuCallback = null, callback = null) {
    let pedido_produto_id = null;
    let cb = callback;

    if (typeof pedidoProdutoIdOuCallback === 'function') {
        cb = pedidoProdutoIdOuCallback;
    } else if (pedidoProdutoIdOuCallback !== null && pedidoProdutoIdOuCallback !== undefined) {
        pedido_produto_id = pedidoProdutoIdOuCallback;
    }

    try {
        const payload = pedido_produto_id !== null ? { pedido_produto_id } : {};
        await axios.post(`/vendas/producao/${produto_id}/${pedido_id}`, payload);

        window.Toast.fire({
            icon: 'success',
            title: `Pedido ${pedido_id} atualizado!`,
        });

        if (typeof cb === 'function') {
            cb();
        }

        return true;
    } catch (error) {
        window.Toast.fire({
            icon: 'error',
            title: `Não foi possível atualizar o pedido ${pedido_id}.`,
            text: error?.response?.data?.message || '',
        });

        return false;
    }
}
