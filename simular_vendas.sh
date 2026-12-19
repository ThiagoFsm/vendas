#!/bin/bash
set -e

# Garante que os containers app e db estejam ativos
docker compose up -d app db >/dev/null

# Executa o comando de simulação de vendas (aceita opções como --quantidade=50)
if [ -t 0 ]; then
    docker compose exec app php artisan simular:vendas "$@"
else
    docker compose exec -T app php artisan simular:vendas "$@"
fi
