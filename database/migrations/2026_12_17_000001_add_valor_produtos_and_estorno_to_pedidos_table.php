<?php

use App\Models\Entrega;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pedidos', 'valor_produtos')) {
            Schema::table('pedidos', function (Blueprint $table) {
                $table->decimal('valor_produtos', 10, 2)->default(0)->after('quantidade_itens');
            });
        }

        if (!Schema::hasColumn('pedidos', 'estorno')) {
            Schema::table('pedidos', function (Blueprint $table) {
                $table->decimal('estorno', 10, 2)->default(0)->after('valor_restante');
            });
        }

        // Preenche valor_produtos e estorno para pedidos já existentes no banco
        $entregasUber = DB::table('entregas')
            ->whereNotNull('valor_uber')
            ->pluck('valor_uber', 'id');

        DB::table('pedidos')
            ->select('id', 'valor_total', 'valor_antecipado', 'entrega_retirada_type', 'entrega_retirada_id')
            ->orderBy('id')
            ->chunkById(200, function ($pedidos) use ($entregasUber): void {
                foreach ($pedidos as $pedido) {
                    $valorUber = $pedido->entrega_retirada_type === Entrega::class
                        ? (float) ($entregasUber->get($pedido->entrega_retirada_id) ?? 0.0)
                        : 0.0;

                    $valorTotal = (float) ($pedido->valor_total ?? 0.0);
                    $valorAntecipado = (float) ($pedido->valor_antecipado ?? 0.0);

                    $valorProdutos = max(0.0, round($valorTotal - $valorUber, 2));
                    $estorno = max(0.0, round($valorAntecipado - $valorTotal, 2));

                    DB::table('pedidos')
                        ->where('id', $pedido->id)
                        ->update([
                            'valor_produtos' => $valorProdutos,
                            'estorno' => $estorno,
                        ]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('pedidos', 'estorno')) {
            Schema::table('pedidos', function (Blueprint $table) {
                $table->dropColumn('estorno');
            });
        }

        if (Schema::hasColumn('pedidos', 'valor_produtos')) {
            Schema::table('pedidos', function (Blueprint $table) {
                $table->dropColumn('valor_produtos');
            });
        }
    }
};
