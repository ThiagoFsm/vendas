<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pedido_produto', 'valor_unitario')) {
            Schema::table('pedido_produto', function (Blueprint $table) {
                $table->decimal('valor_unitario', 10, 2)->default(0)->after('quantidade');
            });

            // Preenche o valor_unitario histórico dos itens já existentes com base no catálogo atual
            $valoresProdutos = DB::table('produtos')->pluck('valor_produto', 'id');

            DB::table('pedido_produto')
                ->select('id', 'produto_id')
                ->orderBy('id')
                ->chunkById(200, function ($linhas) use ($valoresProdutos): void {
                    foreach ($linhas as $linha) {
                        $valorUnitario = round((float) ($valoresProdutos->get($linha->produto_id) ?? 0.0), 2);

                        DB::table('pedido_produto')
                            ->where('id', $linha->id)
                            ->update(['valor_unitario' => $valorUnitario]);
                    }
                });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pedido_produto', 'valor_unitario')) {
            Schema::table('pedido_produto', function (Blueprint $table) {
                $table->dropColumn('valor_unitario');
            });
        }
    }
};
