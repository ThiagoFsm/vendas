<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $produto_id
 * @property int $quantidade
 * @property int|null $pedido_origem_id
 * @property-read \App\Models\Produto $produto
 * @property-read \App\Models\Pedido|null $pedidoOrigem
 */
class ProntaEntrega extends Model
{
    protected $table = 'pronta_entregas';

    public $timestamps = false;

    protected $fillable = [
        'produto_id',
        'quantidade',
        'pedido_origem_id',
    ];

    protected $casts = [
        'produto_id' => 'integer',
        'quantidade' => 'integer',
        'pedido_origem_id' => 'integer',
    ];

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class, 'produto_id');
    }

    public function pedidoOrigem(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_origem_id');
    }
}
