<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateProntaEntregasTable extends Migration
{
    public function up(): void
    {
        Schema::create('pronta_entregas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('produto_id');
            $table->integer('quantidade');
            $table->unsignedBigInteger('pedido_origem_id')->nullable()->index();

            $table->foreign('produto_id', 'pronta_entregas_produto_id_fk')
                ->references('id')
                ->on('produtos')
                ->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pronta_entregas');
    }
}
