# Plan de implementacion - AppNova

## 0. Instrucciones para el agente ejecutor

Este documento es la fuente de verdad para implementar la primera entrega. El
agente que lo reciba debe trabajar de forma autonoma hasta completar todas las
fases marcadas como parte de la primera entrega, incluyendo lint, tipos y
builds.

### 0.1 Estado inicial conocido

- El workspace es `/home/albert/projects/store_app`.
- `nova_app` es un starter limpio de Laravel 13 con Vue 3, TypeScript e Inertia
  3. Solo existe la pagina de bienvenida de Laravel.
- `nova_app_vue` es un starter limpio de Vue 3, TypeScript, Pinia y Vue Router.
  No tiene rutas ni cliente HTTP.
- `Untitled/` contiene ocho PNG de referencia. Las referencias principales de
  esta entrega son las dos laminas de autenticacion.
- `/home/albert/projects/crud_laravel` es unicamente una referencia de estilo
  para controllers. No se debe modificar.
- No existe una API de negocio, autenticacion de aplicacion, roles ni tablas de
  dominio implementadas.
- PostgreSQL sera configurado por el usuario en `.env`.

### 0.2 Reglas de ejecucion

1. Leer `nova_app/AGENTS.md` antes de modificar Laravel.
2. Si existe `nova_app/.ai/rules`, leer el indice y todas las reglas aplicables
   antes de editar archivos cubiertos por ellas.
3. Inspeccionar versiones instaladas antes de usar APIs de Laravel, Inertia,
   Vue o Sanctum y consultar su documentacion correspondiente.
4. No modificar ningun archivo `.env` ni incluir secretos en el repositorio.
5. Si hacen falta variables nuevas, agregarlas solamente a `.env.example` con
   valores seguros o vacios.
6. No modificar, borrar ni revertir cambios ajenos que ya existan en el
   workspace.
7. Usar comandos `php artisan make:* --no-interaction` para generar clases de
   Laravel y despues completar su contenido.
8. Usar componentes Vue con `<script setup lang="ts">` y Composition API.
9. No instalar el SDK de PayPal ni implementar pagos en la primera entrega.
10. No implementar funcionalidades de fases posteriores aunque aparezcan en
    el DBML.
11. No detenerse despues de escribir codigo: ejecutar la verificacion de cada
    fase y corregir errores antes de continuar.

### 0.3 Decisiones cerradas

No volver a solicitar decisiones sobre estos puntos:

- Base de datos de produccion/desarrollo: PostgreSQL.
- Frontends de la entrega: Laravel/Inertia y Vue independiente.
- Backend unico: `nova_app`.
- API versionada bajo `/api/v1`.
- Autenticacion de la SPA: Sanctum stateful con cookies, no tokens en
  `localStorage`.
- Registro publico: solo usuario y desarrollador.
- Administradores: solo seeder o creacion interna.
- Edad persistida: fecha de nacimiento.
- Desarrollador nuevo: `payment_status = pending`.
- Esquema completo solicitado: archivo DBML visual para dbdiagram.io.
- Migraciones reales en esta entrega: solamente identidad, autenticacion y
  perfil de desarrollador.
- Cantidad de componentes: minimo 10 componentes propios en cada frontend.
- Descargas futuras: simuladas, sin archivos instalables.
- Activacion futura del desarrollador: pago unico con PayPal Sandbox.

### 0.4 Orden obligatorio

Ejecutar en este orden para evitar que un frontend dependa de contratos que
todavia cambian:

1. Preflight y baseline de compilacion.
2. Modelo DBML completo.
3. Migraciones, enums, modelos, factories y seeders de autenticacion.
4. Autenticacion web e Inertia.
5. API y Sanctum.
6. SPA Vue independiente.
7. Formato, analisis estatico, tipos y builds.
8. Revision final contra los criterios de aceptacion.

### 0.5 Registro de avance

Al ejecutar este plan, mantener esta lista actualizada en el mismo archivo:

- [x] Preflight completado.
- [x] DBML completo y validado para dbdiagram.io.
- [x] Migraciones y modelos de primera entrega completados.
- [x] Login, registro y logout web completados.
- [x] 10 componentes Inertia completados.
- [x] API de autenticacion y Sanctum completados.
- [x] Login, registro y logout en Vue independiente completados.
- [x] 10 componentes del Vue independiente completados.
- [x] Lint, tipos y builds completados.
- [x] Revision final completada.

Marcar una casilla solo despues de que su implementacion y verificacion hayan
terminado correctamente.

### 0.6 Condiciones para detenerse y preguntar

El agente solo debe detenerse si sucede uno de estos casos:

- Las credenciales PostgreSQL son necesarias para verificar migraciones y el
  usuario aun no las ha configurado.
- La instalacion de Sanctum requiere una decision incompatible con las
  versiones realmente instaladas.
- Hay cambios concurrentes que modifican directamente los mismos archivos y
  no pueden combinarse con seguridad.
- Falta una dependencia imprescindible cuya instalacion cambie la arquitectura
  definida aqui.

La ausencia de credenciales PayPal no es un bloqueo porque PayPal no pertenece
a la primera entrega.

## 1. Objetivo

Construir una tienda de aplicaciones con Laravel como backend, API y frontend
Inertia/Vue, junto con una aplicacion Vue independiente que consuma la misma
API.

La primera entrega incluye:

- Inicio y cierre de sesion.
- Registro de usuarios y desarrolladores.
- Perfil basico con fotografia, genero y fecha de nacimiento.
- Restriccion del registro publico de administradores.
- Al menos 10 componentes visuales reutilizables en cada frontend.
- Diseno completo de la base de datos en formato DBML para dbdiagram.io.
- Migraciones PostgreSQL para las entidades utilizadas en esta entrega.

No se implementaran todavia la publicacion de aplicaciones, descargas,
resenas, promociones, estadisticas ni pagos. Estas entidades apareceran en el
diagrama completo, pero su funcionalidad se desarrollara en fases posteriores.

## 1.1 Preflight

Antes de editar:

1. Revisar `git status` dentro de cada proyecto si el proyecto tiene su propio
   repositorio Git. No asumir que la raiz del workspace es un repositorio.
2. Confirmar dependencias directas de Laravel y Node.
3. Ejecutar los chequeos de tipos y builds actuales para registrar fallos
   preexistentes.
4. Revisar las rutas existentes con `php artisan route:list`.
5. Confirmar si Sanctum ya esta instalado antes de agregarlo.
6. Confirmar el package manager del Vue independiente. Si no existe lockfile,
   usar `pnpm`, que es el indicado por su README, y generar `pnpm-lock.yaml`.

Comandos orientativos:

```bash
# nova_app
composer show --direct
php artisan route:list --except-vendor
npm run types:check
npm run build

# nova_app_vue
pnpm install
pnpm build
```

Un fallo preexistente debe documentarse en el resultado de la ejecucion, pero
no debe usarse para omitir las verificaciones posteriores.

## 2. Proyectos

### 2.1 `nova_app`

- Laravel 13.
- PostgreSQL.
- API JSON versionada.
- Frontend Vue 3 integrado mediante Inertia.
- Autenticacion web por sesion.
- Autenticacion de la SPA externa mediante Laravel Sanctum y cookies.

### 2.2 `nova_app_vue`

- Vue 3 y TypeScript.
- Vue Router.
- Pinia para el estado de autenticacion.
- Consumo de la API de `nova_app`.
- No accede directamente a PostgreSQL.

### 2.3 Referencia visual

Las pantallas se basaran en los archivos de `Untitled/`, especialmente:

- `Autenticacion · Web.png`.
- `Autenticacion · Movil.png`.

Las capturas se utilizaran como referencia de estructura, colores, estados y
comportamiento responsive. Los fondos y recursos incrustados se recrearan con
CSS o recursos propios; no se usaran recortes de baja calidad de las capturas.

## 3. Decisiones tecnicas

### 3.1 PostgreSQL

El usuario configurara las credenciales en `nova_app/.env`. El codigo no
incluira credenciales ni modificara valores locales del entorno.

Configuracion esperada:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=appnova
DB_USERNAME=postgres
DB_PASSWORD=
```

Las migraciones usaran claves foraneas, indices, restricciones de unicidad y
campos decimales compatibles con PostgreSQL.

### 3.2 Roles

Los roles iniciales son:

- `user`: descarga, compra y resena aplicaciones.
- `developer`: tiene las capacidades de usuario y puede solicitar la
  publicacion de aplicaciones despues de pagar su activacion.
- `admin`: administra la plataforma.

El registro publico solo permite `user` y `developer`. El rol `admin` se crea
mediante un seeder y nunca se acepta desde una solicitud publica.

El formulario de login no concede ni cambia roles. Laravel obtiene el rol del
usuario autenticado y decide la redireccion correspondiente.

### 3.3 Edad

Se almacenara `birth_date`, no una edad fija. La edad se calculara cuando sea
necesaria para restricciones, perfiles y reportes.

### 3.4 Autenticacion

- Inertia usara el guard web y sesiones de Laravel.
- La SPA separada usara Sanctum en modo SPA con cookies HTTP-only.
- Las solicitudes mutables de la SPA usaran proteccion CSRF.
- El frontend externo enviara cookies con cada solicitud.
- Las rutas privadas se protegeran en el servidor; los guards de Vue solo
  mejoraran la navegacion y no sustituiran la autorizacion del backend.

### 3.5 Estilo de controllers

Se tomara como referencia `/home/albert/projects/crud_laravel`:

- Controllers web y API separados.
- Controllers pequenos con acceso directo a Eloquent.
- Rutas y respuestas explicitas.
- Route model binding donde corresponda.

Se corregiran las limitaciones observadas en el proyecto de referencia:

- Form Requests para compartir reglas y evitar duplicacion.
- Datos validados en lugar de usar toda la solicitud.
- Tipos de retorno.
- Respuestas JSON consistentes.
- Manejo consistente de errores.
- No se registraran acciones resource vacias.

## 4. Primera entrega

### Fase 1 - Base de datos de autenticacion

1. Adaptar la migracion `users` para agregar:
   - `name`.
   - `email` unico.
   - `password`.
   - `avatar_path` nullable.
   - `gender`.
   - `birth_date`.
   - `role`.
   - `status`.
   - `email_verified_at` nullable.
   - `remember_token`.
   - timestamps.
2. Crear `developer_profiles` con:
   - `user_id` unico.
   - `company_name`.
   - `payment_status`, inicialmente `pending`.
   - `activated_at` nullable.
   - timestamps.
3. Crear enums PHP para rol, estado de cuenta y estado de pago cuando ayuden a
   centralizar los valores permitidos.
4. Actualizar `User`, crear `DeveloperProfile` y definir sus relaciones y
   casts.
5. Actualizar las factories.
6. Crear un seeder de administrador sin exponer registro publico para ese rol.
7. Mantener las tablas de sesiones y recuperacion incluidas por Laravel.

Resultado esperado: el esquema ejecutable de esta entrega funciona sobre
PostgreSQL y soporta usuarios normales, desarrolladores pendientes y
administradores creados internamente.

Archivos esperados, ajustando nombres solo si una convencion existente lo
exige:

```text
nova_app/app/Enums/UserRole.php
nova_app/app/Enums/UserStatus.php
nova_app/app/Enums/DeveloperPaymentStatus.php
nova_app/app/Models/User.php
nova_app/app/Models/DeveloperProfile.php
nova_app/database/factories/UserFactory.php
nova_app/database/factories/DeveloperProfileFactory.php
nova_app/database/migrations/0001_01_01_000000_create_users_table.php
nova_app/database/migrations/*_create_developer_profiles_table.php
nova_app/database/seeders/AdminUserSeeder.php
nova_app/database/seeders/DatabaseSeeder.php
```

El seeder de administrador debe leer correo, nombre y contrasena desde
configuracion respaldada por variables `ADMIN_*` documentadas en
`.env.example`. Si faltan, debe omitir la creacion de forma segura; no debe
contener una contrasena real fija.

### Fase 2 - Autenticacion web con Inertia

1. Crear controllers web para:
   - Mostrar login.
   - Autenticar y regenerar la sesion.
   - Mostrar registro.
   - Registrar usuario o desarrollador.
   - Cerrar sesion e invalidarla.
2. Crear Form Requests para login y registro.
3. Validar:
   - Nombre requerido.
   - Correo valido y unico.
   - Contrasena confirmada y segura.
   - Fotografia JPG, PNG o WebP con limite de tamano.
   - Genero dentro de los valores admitidos.
   - Fecha de nacimiento valida y no futura.
   - Rol limitado a usuario o desarrollador.
   - Empresa requerida para desarrolladores.
4. Guardar avatares en el disco publico con nombres generados por Laravel.
5. Crear el perfil de desarrollador y el usuario dentro de una transaccion.
6. Iniciar sesion despues de un registro valido.
7. Redirigir segun rol a paginas placeholder protegidas:
   - Usuario: `/store`.
   - Desarrollador: `/developer/dashboard`.
   - Administrador: `/admin/dashboard`.
8. Proteger las rutas privadas con `auth` y verificar en Laravel que el rol
   corresponda a la ruta solicitada.
9. No construir catalogos, menus de gestion, tarjetas, estadisticas ni ninguna
   otra funcionalidad dentro de estas paginas durante esta entrega.

La creacion de usuarios se necesita desde web y API. Extraer solamente esa
operacion compartida a una clase invocable `App\Actions\CreateUser`; mantener
autenticacion, respuestas y redirecciones en sus respectivos controllers. La
accion debe crear `User` y, cuando corresponda, `DeveloperProfile` dentro de
una transaccion. No crear una capa generica de services o repositories.

Rutas web previstas:

```text
GET    /login
POST   /login
GET    /register
POST   /register
DELETE /logout
GET    /store
GET    /developer/dashboard
GET    /admin/dashboard
```

Archivos backend esperados:

```text
nova_app/app/Actions/CreateUser.php
nova_app/app/Http/Controllers/Auth/AuthenticatedSessionController.php
nova_app/app/Http/Controllers/Auth/RegisteredUserController.php
nova_app/app/Http/Requests/Auth/LoginRequest.php
nova_app/app/Http/Requests/Auth/RegisterRequest.php
nova_app/app/Http/Middleware/EnsureUserHasRole.php
nova_app/routes/web.php
```

### Fase 3 - API de autenticacion

1. Habilitar `routes/api.php` con prefijo `/api/v1`.
2. Instalar y configurar Sanctum para autenticacion SPA stateful.
3. Configurar CORS, dominios stateful y cookies para el frontend separado.
4. Crear controllers API bajo `App\Http\Controllers\Api\V1`.
5. Reutilizar los Form Requests y la creacion de usuarios del flujo web.
6. Normalizar respuestas con `UserResource`.
7. Aplicar rate limiting al login.

Endpoints previstos:

```text
POST /api/v1/auth/register
POST /api/v1/auth/login
POST /api/v1/auth/logout
GET  /api/v1/auth/user
```

Formato general de exito:

```json
{
  "message": "Sesion iniciada correctamente.",
  "data": {}
}
```

Los errores de validacion conservaran el formato `422` de Laravel para que
ambos frontends puedan asociar mensajes con sus campos.

Contrato HTTP:

- Registro exitoso: `201` y usuario autenticado.
- Login exitoso: `200` y usuario autenticado.
- Usuario actual: `200`.
- Logout exitoso: `200`, sin datos privados.
- Credenciales incorrectas: `422` asociado al campo `email`.
- Visitante en una ruta privada: `401` JSON.
- Error CSRF: `419`.
- Correo duplicado o formulario invalido: `422` con `errors`.

Archivos esperados:

```text
nova_app/app/Http/Controllers/Api/V1/Auth/AuthenticatedSessionController.php
nova_app/app/Http/Controllers/Api/V1/Auth/RegisteredUserController.php
nova_app/app/Http/Resources/UserResource.php
nova_app/routes/api.php
nova_app/bootstrap/app.php
nova_app/config/cors.php
nova_app/config/sanctum.php
```

No instalar Axios. En Inertia usar las APIs de Inertia compatibles con la
version instalada. En la SPA independiente usar un wrapper pequeno sobre
`fetch` con `credentials: 'include'` y `Accept: application/json`.

### Fase 4 - Componentes de Laravel/Inertia

Crear como minimo los siguientes componentes en
`nova_app/resources/js/components`:

1. `AppLogo.vue`.
2. `AuthLayout.vue`.
3. `AuthPromoPanel.vue`.
4. `BaseInput.vue`.
5. `BaseSelect.vue`.
6. `PasswordInput.vue`.
7. `AvatarUploader.vue`.
8. `RoleSelector.vue`.
9. `PrimaryButton.vue`.
10. `FormAlert.vue`.
11. `UnderConstruction.vue`.

Crear paginas en `nova_app/resources/js/pages`:

- `auth/Login.vue`.
- `auth/Register.vue`.
- `store/Index.vue`.
- `developer/Dashboard.vue`.
- `admin/Dashboard.vue`.

Requisitos visuales:

- Adaptacion fiel, no pixel-perfect, de las referencias.
- Vista dividida con panel promocional en escritorio.
- Formulario de una columna en movil.
- Navegacion completa por teclado.
- Labels asociados a sus controles.
- Estados focus, error, disabled y loading visibles.
- Previsualizacion y eliminacion de avatar antes de enviar.
- Selector de usuario o desarrollador en registro.
- Campo de empresa condicional.
- No mostrar selector de administrador.
- `store/Index.vue` solo muestra el nombre de la tienda y el mensaje
  "Tienda en construccion".
- `developer/Dashboard.vue` solo muestra "Panel de desarrollador en
  construccion" y que la activacion con PayPal estara disponible proximamente.
- `admin/Dashboard.vue` solo muestra "Dashboard administrativo en
  construccion".
- Las tres paginas placeholder deben reutilizar `UnderConstruction.vue` y no
  deben simular datos ni acciones que todavia no existen.

El registro puede dividirse visualmente en pasos para aproximarse a las
referencias, pero todos los datos deben enviarse como una sola operacion
atomica. Debe incluir contrasena y confirmacion aunque la lamina de referencia
no las muestre en el primer panel.

### Fase 5 - Componentes de Vue independiente

Crear una biblioteca equivalente en `nova_app_vue/src/components`:

1. `AppLogo.vue`.
2. `AuthLayout.vue`.
3. `AuthPromoPanel.vue`.
4. `BaseInput.vue`.
5. `BaseSelect.vue`.
6. `PasswordInput.vue`.
7. `AvatarUploader.vue`.
8. `RoleSelector.vue`.
9. `PrimaryButton.vue`.
10. `FormAlert.vue`.
11. `UnderConstruction.vue`.

Agregar:

- `src/views/LoginView.vue`.
- `src/views/RegisterView.vue`.
- `src/views/StoreView.vue`.
- `src/views/DeveloperDashboardView.vue`.
- `src/views/AdminDashboardView.vue`.
- `src/stores/auth.ts`.
- Cliente HTTP centralizado con URL configurable.
- Inicializacion de CSRF antes de login, registro y logout.
- Restauracion del usuario mediante `/api/v1/auth/user`.
- Guards de Vue Router para invitados y autenticados.
- Guards por rol para impedir que la interfaz navegue a un placeholder de otro
  rol; Laravel sigue siendo la autoridad definitiva.
- Manejo de respuestas `401`, `419` y `422`.

Variable esperada en el frontend independiente:

```dotenv
VITE_API_URL=http://localhost:8000
```

Archivos de infraestructura esperados:

```text
nova_app_vue/src/lib/api.ts
nova_app_vue/src/types/auth.ts
nova_app_vue/src/stores/auth.ts
nova_app_vue/src/router/index.ts
nova_app_vue/src/views/LoginView.vue
nova_app_vue/src/views/RegisterView.vue
nova_app_vue/src/views/StoreView.vue
nova_app_vue/src/views/DeveloperDashboardView.vue
nova_app_vue/src/views/AdminDashboardView.vue
nova_app_vue/src/assets/main.css
```

El store sera la unica fuente de verdad del usuario autenticado en esta SPA.
Los componentes visuales no llamaran directamente a `fetch`; las vistas usan
el store y el store usa `src/lib/api.ts`.

Despues de login o registro, el router usa el rol devuelto por la API para
enviar al usuario a `/store`, `/developer/dashboard` o `/admin/dashboard`. Las
tres vistas son placeholders y reutilizan `UnderConstruction.vue`; no se crea
una tienda ni un dashboard funcional en esta entrega.

### Fase 6 - Verificacion tecnica

La verificacion de esta entrega se limita a formato, analisis estatico, tipos y
compilacion de ambos proyectos.

Verificacion final:

```bash
# nova_app
vendor/bin/pint --dirty --format agent
npm run check
npm run types:check
npm run build

# nova_app_vue
pnpm lint
pnpm build
```

## 4.1 Matriz de responsabilidades

| Responsabilidad | Laravel web | Laravel API | Vue externo |
| --- | --- | --- | --- |
| Validacion autoritativa | Si | Si | No |
| Persistencia | Si | Si | No |
| Sesion | Guard web | Sanctum stateful | Consume cookie |
| CSRF | Middleware web | Sanctum | Inicializa cookie |
| Autorizacion de rol | Si | Si | Solo UX |
| Presentacion | Inertia/Vue | JSON | Vue Router |
| Creacion de usuario | `CreateUser` | `CreateUser` | Solicita API |

## 4.2 Definicion de terminado por flujo

### Registro

- Funciona con y sin avatar.
- Repite los valores del formulario al fallar validacion, excepto contrasenas.
- Crea exactamente un usuario.
- Solo crea perfil de desarrollador para el rol correspondiente.
- No deja archivos huerfanos si falla la transaccion.
- Inicia sesion y redirige al placeholder correspondiente al rol.

### Login

- Regenera el ID de sesion despues de autenticar.
- Soporta `remember`.
- No revela si el correo existe mediante mensajes diferentes.
- Aplica rate limiting.
- Redirige a un destino permitido para el rol o a su placeholder por defecto.

### Logout

- Cierra la sesion del guard.
- Invalida la sesion y regenera el token CSRF en web.
- La API deja de responder como usuario autenticado.

### Avatar

- Usa almacenamiento publico y una ruta relativa en la base.
- No confia en el nombre original del archivo.
- Valida tipo real y tamano.
- La URL publica se expone mediante `UserResource` y props de Inertia.

## 5. Esquema completo para dbdiagram.io

Se creara `nova_app/database/appnova.dbml`. Este archivo sera visual y
representara el alcance final, aunque la primera entrega solo migre las tablas
de autenticacion.

Tablas previstas:

### Identidad

- `users`.
- `developer_profiles`.
- `developer_activations`.

### Catalogo

- `categories`.
- `applications`.
- `application_screenshots`.
- `application_moderations`.

### Descargas, compras e ingresos

- `payments`.
- `downloads`.
- `developer_earnings`.

### Comunidad

- `reviews`.
- `review_likes`.

### Promociones

- `promotions`.
- `promotion_applications`.
- `promotion_users`.
- `promotion_redemptions`.

### Contrato minimo del DBML

El agente debe incluir, como minimo, los siguientes campos. Puede agregar
timestamps o indices necesarios, pero no cambiar la semantica ni omitir
relaciones.

| Tabla | Campos de dominio obligatorios |
| --- | --- |
| `users` | `id`, `name`, `email`, `password`, `avatar_path`, `gender`, `birth_date`, `role`, `status`, `email_verified_at`, timestamps |
| `developer_profiles` | `id`, `user_id`, `company_name`, `payment_status`, `activated_at`, timestamps |
| `developer_activations` | `id`, `developer_profile_id`, `payment_id`, `status`, `activated_at`, timestamps |
| `categories` | `id`, `name`, `slug`, `description`, `is_active`, timestamps |
| `applications` | `id`, `developer_id`, `category_id`, `name`, `slug`, `icon_path`, `description`, `minimum_age`, `price`, `status`, `published_at`, timestamps |
| `application_screenshots` | `id`, `application_id`, `image_path`, `position`, timestamps |
| `application_moderations` | `id`, `application_id`, `admin_id`, `decision`, `reason`, `reviewed_at`, timestamps |
| `payments` | `id`, `user_id`, `application_id`, `purpose`, `provider`, `provider_order_id`, `provider_capture_id`, `amount`, `currency`, `status`, `provider_response`, `paid_at`, timestamps |
| `downloads` | `id`, `user_id`, `application_id`, `payment_id`, `promotion_id`, `price_paid`, `store_commission`, `developer_net`, `downloaded_at`, timestamps |
| `developer_earnings` | `id`, `developer_id`, `download_id`, `gross_amount`, `commission_amount`, `net_amount`, `status`, `available_at`, `paid_at`, timestamps |
| `reviews` | `id`, `user_id`, `application_id`, `rating`, `body`, timestamps |
| `review_likes` | `user_id`, `review_id`, `created_at` |
| `promotions` | `id`, `created_by`, `name`, `code`, `discount_type`, `discount_value`, `starts_at`, `ends_at`, `max_redemptions`, `is_active`, timestamps |
| `promotion_applications` | `promotion_id`, `application_id` |
| `promotion_users` | `promotion_id`, `user_id`, `assigned_at` |
| `promotion_redemptions` | `id`, `promotion_id`, `user_id`, `download_id`, `discount_amount`, `redeemed_at` |

Convenciones DBML:

- Usar `bigint` para IDs y claves foraneas.
- Usar `decimal(12,2)` para importes y `char(3)` para monedas.
- Usar `json` para la respuesta cruda del proveedor de pago.
- Declarar referencias con `ref` y unicidad con `[unique]`.
- Declarar indices compuestos donde respalden reglas de negocio.
- `application_screenshots` debe ser unico por `(application_id, position)` y
  `position` representa valores de 1 a 4.
- `reviews` debe ser unico por `(user_id, application_id)`.
- `review_likes` usa clave primaria compuesta `(user_id, review_id)`.
- `promotion_applications` y `promotion_users` usan claves compuestas.
- IDs de orden y captura de PayPal son unicos cuando no son nulos.
- `applications.price`, descuentos, calificaciones, edad minima y posiciones
  deben mostrar sus restricciones de rango en notas si DBML no puede
  expresarlas directamente.

Relaciones y reglas principales:

- Un usuario puede tener como maximo un perfil de desarrollador.
- Un desarrollador puede publicar muchas aplicaciones.
- Cada aplicacion pertenece a una categoria.
- Cada aplicacion publicada debe tener un icono y exactamente cuatro capturas;
  el conteo se validara en la aplicacion porque una clave foranea no puede
  imponer por si sola exactamente cuatro filas.
- Una aplicacion debe ser aprobada antes de aparecer en la tienda.
- Solo un usuario con una descarga registrada puede calificar o resenar.
- Existe una sola resena por usuario y aplicacion.
- La calificacion esta limitada de 1 a 5.
- Existe un solo like por usuario y resena.
- El precio pagado se conserva en la descarga aunque cambie el precio actual.
- La comision de la tienda y el ingreso neto se conservan como importes
  historicos.
- Las aplicaciones gratuitas registran importe cero y no requieren PayPal.
- Tendencias, mayores descargas y recaudacion se calculan desde descargas y
  pagos; no se mantienen contadores manuales como fuente de verdad.

## 6. Integracion posterior de PayPal Sandbox

La activacion de desarrolladores sera un pago unico. No se usara una
suscripcion recurrente de PayPal.

### Configuracion

```dotenv
PAYPAL_ENV=sandbox
PAYPAL_CLIENT_ID=
PAYPAL_CLIENT_SECRET=
PAYPAL_WEBHOOK_ID=
PAYPAL_CURRENCY=USD
PAYPAL_DEVELOPER_FEE=20.00
```

El Client ID puede llegar al frontend. El Client Secret solo se lee en
Laravel.

### Flujo

1. El desarrollador registrado queda en `pending_payment`.
2. El frontend solicita a Laravel crear una orden.
3. Laravel obtiene el importe desde configuracion y crea la orden en PayPal.
4. Laravel guarda el identificador de orden con estado `created`.
5. El usuario aprueba la orden en PayPal Sandbox.
6. El frontend solicita a Laravel capturarla.
7. Laravel captura y verifica orden, moneda, importe y estado.
8. Una transaccion PostgreSQL marca el pago como completado y activa al
   desarrollador.
9. Los webhooks reconcilian pagos completados, pendientes, denegados o
   reembolsados.

Endpoints previstos:

```text
POST /api/v1/developer/payment/orders
POST /api/v1/developer/payment/orders/{paypalOrderId}/capture
GET  /api/v1/developer/payment/status
POST /api/v1/paypal/webhook
```

Reglas de seguridad:

- El frontend nunca envia el importe definitivo.
- Una aprobacion en JavaScript no activa al desarrollador.
- Solo una captura `COMPLETED`, verificada por Laravel, activa la cuenta.
- Los IDs de orden y captura son unicos para evitar cobros duplicados.
- Las operaciones de captura son idempotentes.
- Las firmas de webhooks se verifican antes de modificar datos.
- No se almacenan tarjetas ni credenciales de PayPal de los usuarios.

El mismo flujo se reutilizara para aplicaciones de pago. Una aplicacion
gratuita omitira PayPal y creara directamente una descarga simulada.

## 7. Fases posteriores

### Fase 7 - Catalogo y moderacion

- CRUD de categorias para administradores.
- Publicacion de aplicaciones por desarrolladores activados.
- Icono y cuatro capturas.
- Precio gratuito o de pago.
- Flujo pendiente, aprobado y rechazado.
- Listados, busqueda y detalle.

### Fase 8 - Descargas, compras y resenas

- Descarga simulada sin archivo instalable.
- PayPal Sandbox para aplicaciones de pago.
- Historial de descargas y gasto.
- Calificaciones de 1 a 5.
- Resenas permitidas solo despues de descargar.
- Likes de resenas.
- Similares y aplicaciones del mismo desarrollador.

### Fase 9 - Promociones

- Descuentos porcentuales o fijos.
- Vigencia y limite de usos.
- Asignacion aleatoria o manual a usuarios.
- Aplicacion a una o varias aplicaciones.
- Registro del descuento utilizado en cada compra.

### Fase 10 - Dashboard y exportacion

- Aplicaciones mas descargadas.
- Mayor recaudacion.
- Tendencias por periodo.
- Segmentacion por genero y rango de edad.
- Ganancia del desarrollador menos 3% de comision.
- Exportacion de reportes a Excel.

## 8. Criterios de aceptacion de la primera entrega

- Laravel funciona con PostgreSQL configurado por el usuario.
- Registro e inicio de sesion funcionan en Inertia.
- Registro e inicio de sesion funcionan en la SPA Vue mediante la API.
- Ambos frontends son utilizables en escritorio y movil.
- Cada frontend contiene al menos 10 componentes reutilizables.
- Un visitante no puede autodesignarse administrador.
- Un desarrollador queda registrado con pago pendiente.
- Las fotografias se validan y almacenan correctamente.
- Las rutas privadas estan protegidas en Laravel.
- Un usuario autenticado llega a una tienda vacia con el mensaje "Tienda en
  construccion".
- Un desarrollador autenticado llega a un panel vacio con el mensaje "Panel de
  desarrollador en construccion".
- Un administrador autenticado llega a un panel vacio con el mensaje
  "Dashboard administrativo en construccion".
- Un rol no puede acceder a la pagina placeholder reservada para otro rol.
- Ninguna pagina placeholder incluye catalogos, estadisticas ni acciones
  simuladas.
- Existe un DBML completo importable en dbdiagram.io.
- Los chequeos de tipos, linters y builds terminan correctamente.

## 9. Fuera del alcance de la primera entrega

- Recuperacion de contrasena por correo.
- Verificacion real de correo.
- Pago PayPal funcional.
- Publicacion y aprobacion de aplicaciones.
- Descargas simuladas.
- Compras de aplicaciones.
- Resenas, calificaciones y likes.
- Promociones.
- Contenido funcional de la tienda, dashboards, graficas y Excel; en esta
  entrega solo existen sus paginas placeholder.
- Pruebas automatizadas, que pertenecen a otra entrega.

Estos puntos quedan modelados o planificados para evitar decisiones
incompatibles al desarrollar las siguientes entregas.

## 10. Entrega del agente ejecutor

Al finalizar, el agente debe responder con:

1. Resumen de lo implementado en backend, Inertia y Vue externo.
2. Lista de migraciones y entidades creadas.
3. Ubicacion del DBML y confirmacion de que es importable en dbdiagram.io.
4. Endpoints y rutas disponibles.
5. Variables que el usuario debe completar en `.env`, sin mostrar secretos.
6. Comandos de lint, tipos y build ejecutados con su resultado.
7. Cualquier limitacion real o verificacion que no pudo ejecutarse.

No declarar la tarea terminada si una casilla de la seccion 0.5 sigue abierta,
salvo que exista un bloqueo descrito en la seccion 0.6. En ese caso, informar
el bloqueo exacto, el trabajo ya completado y el unico paso necesario para
continuar.

## 11. Segunda entrega (35% -> 70%)

Objetivo: cerrar los huecos de la primera entrega frente al enunciado y agregar
moderacion, PayPal Sandbox, ingresos y estadisticas, siguiendo las maquetas de
`Untitled/` en ambos frontends (Inertia/React y Vue independiente).

### 11.1 Decisiones cerradas

- Publicar deja la app en `pending_review`; solo el administrador aprueba,
  rechaza (motivo obligatorio) o despublica. Se guarda solo el ultimo motivo
  (`applications.rejection_reason`), no un historial.
- Solo desarrolladores con `payment_status = paid` pueden publicar.
- El administrador publica apps con un perfil de desarrollador propio
  ("AppNova Oficial") creado bajo demanda; sus apps se aprueban directamente.
- PayPal: API REST Orders v2 con el cliente `Http` de Laravel, sin SDK de PHP.
  El frontend usa los botones del JS SDK; el Client ID publico lo entrega
  Laravel (no requiere build args). Importes siempre calculados en servidor.
- Comision de la tienda: 3% de `price_paid`, redondeado a 2 decimales.
- Webhooks, promociones y exportacion a Excel quedan para la tercera entrega.

### 11.2 Registro de avance

- [x] A. Moderacion: estados, motivo, edicion y reenvio, panel admin.
- [x] A. Admin crea apps con perfil oficial.
- [x] A. Admin gestiona usuarios (suspender / reactivar).
- [x] B. Tabla `payments`, `developer_earnings` y `downloads.payment_id`.
- [x] B. Activacion del desarrollador con PayPal Sandbox.
- [x] B. Compra de apps de pago con comision y ganancia del desarrollador.
- [x] C. Historial de compras y gasto total del usuario.
- [x] C. Ingresos brutos, comision y netos del desarrollador.
- [x] D. Dashboard admin: KPIs, descargas semanales, audiencia, ranking.
- [x] D. Analitica: mas descargadas, mayor recaudacion, tendencia, genero y edad.
- [x] Paridad en ambos frontends, tests, lint, tipos y builds.
- [x] Variables PayPal en Docker/VPS.

## 12. Tercera entrega (promociones, reportes e historial)

Objetivo: completar las promociones, el centro de reportes con exportacion a
Excel y el historial completo del usuario, en ambos frontends y con las
maquetas de `Untitled/` como referencia.

### 12.1 Decisiones cerradas

- El administrador crea promociones con nombre, mensaje, descuento porcentual
  o fijo, vigencia, limite opcional de usos y apps (una, varias o todas las de
  pago).
- Audiencia: porcentaje aleatorio de usuarios activos, usuarios elegidos uno a
  uno o segmento por genero, rango de edad o categoria descargada. Los usuarios
  se asignan al crear la promocion (`promotion_users`).
- El precio con descuento se calcula en servidor (`PromotionPricing`); si hay
  varias promociones aplica la de mayor descuento. La comision del 3% se aplica
  sobre el precio realmente pagado. Si el precio final es $0 la app se obtiene
  sin PayPal.
- Cada uso guarda la promocion y el ahorro (`promotion_redemptions`,
  `payments.promotion_id`, `payments.discount_amount`).
- Reportes `.xlsx` con `openspout/openspout`: finanzas, descargas, usuarios,
  moderacion y promociones, filtrados por un periodo de hasta un ano. El texto
  de los usuarios se escribe como texto plano, nunca como formula.
- Pagos a desarrolladores, notificaciones y webhooks de PayPal quedan fuera de
  esta entrega.

### 12.2 Registro de avance

- [x] Tablas de promociones, asignacion, aplicaciones y canjes.
- [x] Creacion de promociones con audiencia aleatoria, elegida o segmentada.
- [x] Precio tachado y precio final en el detalle; descuento en la compra.
- [x] Instalacion directa cuando la promocion deja la app gratis.
- [x] Uso, limite, descuento total y activar/desactivar en el panel admin.
- [x] Centro de reportes con exportacion a Excel por periodo.
- [x] Mi cuenta: promociones disponibles y usadas, gasto y ahorro total.
- [x] Compras y biblioteca muestran la promocion aplicada.
- [x] Promociones de demostracion en el seeder.
- [x] Paridad en ambos frontends, tests, lint, tipos y builds.
