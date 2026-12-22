#!/bin/bash
set -euo pipefail

# Uso:
#   ./backup_banco.sh                        # gera .sql.gz em storage/app/backups
#   ./backup_banco.sh /caminho/destino       # gera .sql.gz no diretório informado
#   ./backup_banco.sh --sem-compressao       # gera .sql sem compactar

DIRETORIO_DESTINO="storage/app/backups"
COMPRIMIR=true

for arg in "$@"; do
    case "$arg" in
        --sem-compressao|--sql)
            COMPRIMIR=false
            ;;
        -h|--help)
            echo "Uso: ./backup_banco.sh [diretorio_destino] [--sem-compressao]"
            exit 0
            ;;
        *)
            DIRETORIO_DESTINO="$arg"
            ;;
    esac
done

# Lê variáveis do .env se existir (fallback para os valores do docker-compose.yml)
ler_env() {
    local chave="$1"
    local padrao="$2"
    if [ -f .env ]; then
        local valor
        valor=$(grep -E "^${chave}=" .env | tail -n 1 | cut -d '=' -f2- | tr -d '\r' | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//")
        if [ -n "$valor" ]; then
            echo "$valor"
            return
        fi
    fi
    echo "$padrao"
}

DB_DATABASE=$(ler_env "DB_DATABASE" "vendas_db")
DB_USERNAME=$(ler_env "DB_USERNAME" "root")
DB_PASSWORD=$(ler_env "DB_PASSWORD" "vendas")

mkdir -p "$DIRETORIO_DESTINO"

TIMESTAMP=$(date +"%Y-%m-%d_%H-%M-%S")
if [ "$COMPRIMIR" = true ]; then
    ARQUIVO="${DIRETORIO_DESTINO}/backup_${DB_DATABASE}_${TIMESTAMP}.sql.gz"
else
    ARQUIVO="${DIRETORIO_DESTINO}/backup_${DB_DATABASE}_${TIMESTAMP}.sql"
fi

# Garante que o container do banco esteja ativo
docker compose up -d db >/dev/null

# Aguarda o MySQL responder
for i in $(seq 1 15); do
    if docker compose exec -T -e MYSQL_PWD="$DB_PASSWORD" db mysqladmin ping -u"$DB_USERNAME" --silent >/dev/null 2>&1; then
        break
    fi
    if [ "$i" -eq 15 ]; then
        echo "Erro: MySQL não respondeu a tempo." >&2
        exit 1
    fi
    sleep 1
done

limpar_em_erro() {
    rm -f "$ARQUIVO"
}
trap limpar_em_erro ERR

echo "Gerando backup do banco '${DB_DATABASE}'..."

if [ "$COMPRIMIR" = true ]; then
    docker compose exec -T -e MYSQL_PWD="$DB_PASSWORD" db mysqldump \
        -u"$DB_USERNAME" \
        --single-transaction \
        --routines \
        --triggers \
        --events \
        --no-tablespaces \
        --default-character-set=utf8mb4 \
        "$DB_DATABASE" | gzip -c > "$ARQUIVO"
else
    docker compose exec -T -e MYSQL_PWD="$DB_PASSWORD" db mysqldump \
        -u"$DB_USERNAME" \
        --single-transaction \
        --routines \
        --triggers \
        --events \
        --no-tablespaces \
        --default-character-set=utf8mb4 \
        "$DB_DATABASE" > "$ARQUIVO"
fi

trap - ERR

TAMANHO=$(du -h "$ARQUIVO" | cut -f1)
echo "Backup concluído com sucesso!"
echo "Arquivo: ${ARQUIVO} (${TAMANHO})"
echo ""
if [ "$COMPRIMIR" = true ]; then
    echo "Para restaurar:"
    echo "  gunzip -c \"${ARQUIVO}\" | docker compose exec -T -e MYSQL_PWD=\"${DB_PASSWORD}\" db mysql -u\"${DB_USERNAME}\" \"${DB_DATABASE}\""
else
    echo "Para restaurar:"
    echo "  docker compose exec -T -e MYSQL_PWD=\"${DB_PASSWORD}\" db mysql -u\"${DB_USERNAME}\" \"${DB_DATABASE}\" < \"${ARQUIVO}\""
fi
