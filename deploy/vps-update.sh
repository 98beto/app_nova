#!/usr/bin/env bash
# Actualiza AppNova en la VPS con las imágenes que construyó GitLab.
# Lo ejecuta el job deploy:vps por SSH; no necesita permisos de administrador.
#
# Uso: vps-update.sh REGISTRO REPOSITORIO TAG  (token del registro por stdin)
# El token es el CI_JOB_TOKEN del job: caduca al terminar y no se guarda.
set -Eeuo pipefail
umask 077
cd -- "$(dirname -- "${BASH_SOURCE[0]}")"

trap 'printf "%s\n" "El despliegue falló; los volúmenes no se tocaron. Revisa: docker compose -p appnova-equipo5 logs" >&2' ERR

if [[ $# -ne 3 ]]; then
    printf '%s\n' 'Uso: vps-update.sh REGISTRO REPOSITORIO TAG < token' >&2
    exit 2
fi
registry=$1
repository=$2
tag=$3
if [[ ! $tag =~ ^[A-Za-z0-9_][A-Za-z0-9_.-]{0,127}$ ]]; then
    printf 'Tag de imagen inválido: %s\n' "$tag" >&2
    exit 2
fi
for file in .env.vps compose.vps.yml; do
    if [[ ! -f $file ]]; then
        printf 'Falta %s en %s\n' "$file" "$PWD" >&2
        exit 1
    fi
done
chmod 600 .env.vps

# Las variables del shell ganan a --env-file: se quitan todas las que usa el
# compose para que solo cuenten .env.vps y release.env.
mapfile -t names < <(grep -oE '\$\{[A-Za-z_][A-Za-z0-9_]*' compose.vps.yml | cut -c3- | sort -u)
unset "${names[@]}" COMPOSE_PROJECT_NAME

printf 'PHP_IMAGE=%s\nNGINX_IMAGE=%s\nIMAGE_TAG=%s\n' \
    "$repository/php" "$repository/nginx" "$tag" > release.env.next
compose=(docker compose -p appnova-equipo5 --env-file .env.vps --env-file release.env.next -f compose.vps.yml)
"${compose[@]}" config --quiet

# Cada tag corresponde a un commit y nunca cambia: solo se baja lo que falta.
trap 'docker logout "$registry" >/dev/null 2>&1 || true' EXIT
docker login --username gitlab-ci-token --password-stdin "$registry" >/dev/null
while read -r image; do
    if ! docker image inspect "$image" >/dev/null 2>&1; then
        docker pull --quiet "$image"
    fi
done < <("${compose[@]}" config --images | sort -u)
docker logout "$registry" >/dev/null

mv release.env.next release.env
compose=(docker compose -p appnova-equipo5 --env-file .env.vps --env-file release.env -f compose.vps.yml)

# Primero PHP (corre migraciones vía el servicio migrate) y después Nginx,
# que se recrea siempre para resolver de nuevo la dirección de PHP.
"${compose[@]}" up -d --wait --wait-timeout 600 --pull never --no-build --remove-orphans php
"${compose[@]}" up -d --wait --wait-timeout 600 --pull never --no-build --no-deps --force-recreate nginx
"${compose[@]}" ps

# Conserva la versión actual y las dos anteriores para poder regresar.
for name in php nginx; do
    docker image ls "$repository/$name" --format '{{.Tag}}' \
        | { grep -vxF "$tag" || true; } | tail -n +3 \
        | while read -r old; do docker image rm "$repository/$name:$old" >/dev/null || true; done
done
docker image prune --force >/dev/null

printf 'Despliegue listo: %s\n' "$tag"
