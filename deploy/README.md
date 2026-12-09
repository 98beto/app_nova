# Despliegue automático en la VPS

Cada push a `main` que cambie la app corre el pipeline de GitLab:

```
calidad → pruebas → build:images → deploy:vps
```

- `build:images` construye las imágenes `php` y `nginx` del `Dockerfile` y las sube al
  registro de contenedores del proyecto en GitLab, etiquetadas con el commit (`php:c9ac8dc`).
- `deploy:vps` entra por SSH a la VPS, copia `compose.vps.yml` y `vps-update.sh`, baja las
  imágenes nuevas y reinicia los contenedores. Las migraciones corren solas (servicio `migrate`).
- Si algo falla antes, no se despliega y la versión actual sigue funcionando.

No se necesitan permisos de administrador en la VPS: basta un usuario que pueda usar `docker`.

## Dónde vive cada secreto

| Dónde | Qué | Quién lo ve |
|---|---|---|
| VPS, `.env.vps` | `APP_KEY`, `DB_PASSWORD`, `ADMIN_PASSWORD`, PayPal | Solo tu usuario de la VPS |
| GitLab, variables protegidas | Llave SSH de despliegue y huella de la VPS | Solo jobs de `main` |
| Repositorio | Nada secreto | Público |

El token para bajar imágenes es el `CI_JOB_TOKEN` del job: caduca cuando el job termina y la
VPS cierra la sesión del registro al acabar, así que no se guarda ninguna credencial.

## Configuración (una sola vez)

En los ejemplos, `USUARIO@HOST` es tu usuario y la dirección de la VPS.

### 1. Carpeta de producción en la VPS

Usa el `.env.vps` que ya está desplegado (no generes uno nuevo: la base de datos existe con
esa contraseña).

```bash
ssh USUARIO@HOST
mkdir -p ~/proyectos/appnova/produccion
cp ~/proyectos/appnova/appnova-1.2/.env.vps ~/proyectos/appnova/produccion/
chmod 700 ~/proyectos/appnova/produccion
chmod 600 ~/proyectos/appnova/produccion/.env.vps
```

El proyecto de Compose se llama igual (`appnova-equipo5`), así que el primer despliegue
automático reemplaza los contenedores actuales y conserva los volúmenes (base de datos y
archivos).

### 2. Llave SSH solo para GitLab

En tu computadora (sin frase de acceso, porque la usa un job automático):

```bash
ssh-keygen -t ed25519 -N "" -C gitlab-deploy -f ~/.ssh/appnova_gitlab_deploy
ssh-copy-id -i ~/.ssh/appnova_gitlab_deploy.pub USUARIO@HOST
```

Opcional, pero recomendado: en la VPS, edita `~/.ssh/authorized_keys` y pon `restrict ` al
inicio de la línea que termina en `gitlab-deploy`. Así esa llave no puede abrir túneles ni
terminales interactivas; solo ejecutar comandos.

Comprueba que entra sin pedir contraseña:

```bash
ssh -i ~/.ssh/appnova_gitlab_deploy USUARIO@HOST 'docker ps --format "{{.Names}}"'
```

### 3. Huella de la VPS

Saca la línea de tu propio `known_hosts`, que ya confiaste al conectarte antes:

```bash
ssh-keygen -F HOST | grep -v '^#'
```

### 4. Variables en GitLab

En **Settings → CI/CD → Variables**, marca todas como **Protected**. Así solo las ven los
pipelines de ramas protegidas, como `main`.

| Variable | Tipo | Valor |
|---|---|---|
| `SSH_PRIVATE_KEY` | File | Contenido de `~/.ssh/appnova_gitlab_deploy` (incluye la línea final vacía) |
| `SSH_KNOWN_HOSTS` | File | La línea del paso 3 |
| `VPS_HOST` | Variable | Dirección de la VPS |
| `VPS_USER` | Variable | Tu usuario de la VPS |
| `VPS_PATH` | Variable | Ruta absoluta del paso 1, p. ej. `/home/USUARIO/proyectos/appnova/produccion` |
| `VPS_PORT` | Variable | Solo si SSH no usa el puerto 22 |
| `VITE_API_URL` | Variable | La URL pública de Laravel, igual que `APP_URL` en `.env.vps` |

`VITE_API_URL` no es secreta: queda dentro del JavaScript de Vue.

### 5. Ajustes del proyecto en GitLab

- **Settings → Repository → Protected branches**: `main` protegida y solo Maintainers pueden
  hacer push o merge. Quien puede subir a `main` puede desplegar.
- **Settings → Packages and registries → Cleanup policies**: conserva las 5 imágenes más
  recientes por nombre para no llenar el espacio del registro.

## Uso diario

- Haz push o merge a `main`. El avance se ve en **Build → Pipelines**.
- Para desplegar sin cambios: **Build → Pipelines → Run pipeline** sobre `main`.
- Para regresar a una versión anterior: **Operate → Environments → production**, elige un
  despliegue anterior y pulsa **Re-deploy**. La VPS guarda las dos versiones previas, así que
  el regreso es inmediato.

## Comandos útiles en la VPS

```bash
cd ~/proyectos/appnova/produccion
compose="docker compose -p appnova-equipo5 --env-file .env.vps --env-file release.env -f compose.vps.yml"
$compose ps
$compose logs --tail 100 php
cat release.env   # versión desplegada
```

## Base de datos

PostgreSQL solo escucha en `127.0.0.1` de la VPS. Para entrar con DBeaver o pgAdmin abre un
túnel y conéctate a `localhost:5435`:

```bash
ssh -L 5435:127.0.0.1:5435 USUARIO@HOST
```

Si de verdad necesitas el puerto abierto a internet, agrega `DB_BIND_ADDRESS=0.0.0.0` a
`.env.vps` (no recomendado).

## Si se filtra la llave de despliegue

Borra su línea de `~/.ssh/authorized_keys` en la VPS, genera otra (paso 2) y actualiza
`SSH_PRIVATE_KEY`. Los secretos de la app no cambian porque nunca estuvieron en GitLab.
