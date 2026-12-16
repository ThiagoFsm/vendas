<?php

namespace Database\Seeders;

use App\Models\Bairro;
use Illuminate\Database\Seeder;

class BairrosSeeder extends Seeder
{
    public const ARQUIVO_DADOS = 'seeders/data/bairros.json';

    public function run(): void
    {
        $caminho = database_path(self::ARQUIVO_DADOS);
        if (!file_exists($caminho)) {
            return;
        }

        $conteudo = file_get_contents($caminho);
        if ($conteudo === false) {
            return;
        }

        $bairros = json_decode($conteudo, true);
        if (!is_array($bairros)) {
            return;
        }

        foreach ($bairros as $nome) {
            if (!is_string($nome)) {
                continue;
            }

            $descricao = trim($nome);
            if ($descricao === '') {
                continue;
            }

            Bairro::firstOrCreate([
                'descricao' => $descricao,
            ]);
        }
    }
}
