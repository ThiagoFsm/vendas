<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePedidoProdutoTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('pedido_produto', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pedido_id');
            $table->unsignedBigInteger('produto_id');
            $table->integer('quantidade');
            $table->decimal('valor_unitario', 10, 2)->default(0);
            $table->boolean('produzido')->default(false);
            $table->boolean('pronta_entrega')->default(false);

            $table->foreign('pedido_id', 'pedido_produto_pedido_id_fk')->references('id')->on('pedidos')->onDelete('cascade');;
            $table->foreign('produto_id', 'pedido_produto_produto_id_fk')->references('id')->on('produtos')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('pedido_produto');
    }
}
