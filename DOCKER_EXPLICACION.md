Sí. El commit `ad17ecc` añadió **7 archivos nuevos** y modificó `docker-compose.yml`. Todo está en la raíz del repositorio.

La idea general es esta:

```text
Navegador
   │
   ├── puerto 8080 → Nginx → Vue compilado
   │
   └── puerto 8000 → Nginx → PHP-FPM → Laravel → PostgreSQL
```

## 1. `Dockerfile`

**Define cómo construir las imágenes que ejecutan los proyectos.**

Es *multietapa*: usa varias etapas de preparación y luego copia los resultados a las imágenes finales.

| Etapa | Qué hace |
|---|---|
| `node` | Prepara Node.js 24 y pnpm 12.4.1. |
| `php-base` | Prepara PHP 8.5-FPM e instala las extensiones necesarias, como `pdo_pgsql`, `intl` y `zip`. |
| `laravel-dependencies` | Instala las dependencias de Composer sin paquetes de desarrollo, copia Laravel y prepara sus directorios. |
| `laravel-build` | Compila la interfaz de Laravel. Incluye PHP porque Wayfinder ejecuta Artisan durante la compilación. |
| `vue-build` | Instala las dependencias y compila el proyecto Vue. |
| `php` | Genera la imagen final que ejecuta Laravel mediante PHP-FPM. |
| `nginx` | Genera la imagen final que sirve Vue y los archivos públicos de Laravel. |

También:
- Ejecuta PHP con el usuario `www-data`.
- Crea el enlace `public/storage` para servir archivos públicos subidos.
- Incorpora los assets compilados, por lo que no necesitas ejecutar Vite en el servidor.

`VITE_API_URL` se incorpora al compilar Vue. Por eso, si cambias la dirección de la API, debes reconstruir la imagen.

## 2. `nginx.conf`

**Indica a Nginx cómo atender cada proyecto.**

Contiene dos servidores internos:

### Puerto interno `80`: Vue

Sirve los archivos compilados desde:

```text
/usr/share/nginx/html
```

La instrucción:

```nginx
try_files $uri $uri/ /index.html;
```

permite abrir directamente rutas como `/login` o `/library`: Nginx entrega `index.html` y Vue Router resuelve la navegación.

Los assets reciben caché prolongada; `index.html` se entrega con revalidación para facilitar las actualizaciones.

### Puerto interno `81`: Laravel

Sirve desde:

```text
/var/www/html/public
```

Los archivos estáticos se entregan directamente. Las rutas de Laravel se envían a `public/index.php`, cuya ejecución se delega a:

```nginx
fastcgi_pass php:9000;
```

También permite servir `/storage/`, bloquea archivos ocultos y evita ejecutar otros archivos PHP.

Compose publica estos puertos internos como `8080` y `8000`, respectivamente.

## 3. `docker-entrypoint.sh`

**Prepara Laravel cuando arranca el contenedor PHP-FPM.**

Hace lo siguiente:

1. Comprueba que `APP_KEY` tenga un valor.
2. Crea los directorios necesarios dentro de `storage`.
3. Ejecuta:
   ```bash
   php artisan config:cache --no-interaction
   php artisan view:cache --no-interaction
   ```
4. Inicia PHP-FPM.

La caché de configuración se genera **al arrancar**, para utilizar las variables del entorno del servidor.

Esta preparación solo se aplica cuando el comando es `php-fpm`. Así, el mismo contenedor también permite ejecutar comandos de Artisan, como migraciones o generación de claves.

## 4. `php-production.ini`

**Ajusta PHP para este despliegue:**

```ini
expose_php = Off
upload_max_filesize = 25M
post_max_size = 25M
opcache.enable = 1
```

- `expose_php`: desactiva la cabecera que identifica PHP.
- `upload_max_filesize`: establece el límite por archivo subido.
- `post_max_size`: establece el límite total del cuerpo de una solicitud POST.
- `opcache.enable`: activa la caché del código PHP compilado para reducir trabajo en cada petición.

Los límites propios de Laravel siguen aplicándose; por ejemplo, un formulario puede permitir imágenes de hasta 5 MB aunque PHP acepte más.

## 5. `.env.docker.example`

**Es la plantilla para configurar el despliegue.** Se copia a `.env`.

Agrupa:
- Dirección pública y puertos: `SERVER_HOST`, `VUE_PORT`, `LARAVEL_PORT`.
- Nombre y clave de Laravel: `APP_NAME`, `APP_KEY`.
- Dirección de la API para Vue.
- Configuración de CORS, Sanctum y cookies.
- Credenciales de PostgreSQL.
- Datos del administrador inicial.

Varias direcciones se calculan a partir de `SERVER_HOST` y los puertos, para mantenerlas consistentes.

Compose lee este `.env` de la raíz y pasa a los contenedores las variables declaradas en su configuración.

## 6. `.dockerignore`

**Excluye archivos del contexto que Docker utiliza para construir las imágenes.**

Entre ellos:
- `.env` y otros archivos de entorno.
- `node_modules` y `vendor`.
- Compilaciones locales, como `dist` y `public/build`.
- Logs, cachés y archivos del editor.
- El contenido local de `storage`.

Esto evita copiar dependencias de tu máquina, datos locales o secretos. Las dependencias y compilaciones se generan dentro de Docker.

## 7. `.gitignore`

Añadí:

```gitignore
/.env
```

**Evita subir a Git el `.env` de la raíz**, donde configuras la clave y las credenciales reales.

La plantilla `.env.docker.example` sí se versiona.

## 8. `docker-compose.yml` — archivo modificado

**Coordina la construcción y el arranque de todos los servicios.**

Define:

| Servicio | Función |
|---|---|
| `db` | Ejecuta PostgreSQL. |
| `migrate` | Aplica las migraciones y ejecuta el seeder. |
| `php` | Ejecuta PHP-FPM para Laravel. |
| `nginx` | Atiende las solicitudes de ambos proyectos. |

El orden de arranque es:

```text
PostgreSQL disponible
        ↓
Migraciones y seeder terminan correctamente
        ↓
PHP-FPM disponible
        ↓
Nginx
```

El servicio `migrate` ejecuta:

```bash
php artisan migrate --seed --force --no-interaction
```

Es normal que ese contenedor aparezca como **`Exited (0)`**: significa que terminó su trabajo correctamente.

También configuré dos volúmenes:
- `postgres_data`: conserva la base de datos.
- `laravel_storage`: conserva los archivos de Laravel; PHP puede escribir y Nginx lo monta como solo lectura.

El bloque `x-laravel-environment` permite compartir la misma configuración entre `php` y `migrate`.

**Sobre los datos iniciales:** con `APP_ENV=production`, el seeder crea las categorías y el administrador configurado. Las aplicaciones y los usuarios demo siguen sujetos a la condición existente de ejecutarse solo en `local` o `testing`.
