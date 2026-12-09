# Guía: activar el despliegue automático (Windows + GitLab)

Checklist para dejar funcionando el despliegue automático a la VPS desde una PC con Windows.
Al terminar, cada push a `main` en GitLab corre calidad y pruebas, construye las imágenes y
actualiza la VPS.

En los comandos, reemplaza:

- `USUARIO`: tu usuario de la VPS.
- `IP_VPS`: la IP de la VPS.

Todos los comandos son para **PowerShell**. Ábrelo con el menú Inicio → escribe "PowerShell".

---

## Antes de empezar

- [ ] Tener acceso a la VPS con tu usuario y contraseña de siempre.
- [ ] Ser *Maintainer* u *Owner* del proyecto en GitLab.
- [ ] Verificar que Windows tiene OpenSSH:

  ```powershell
  ssh -V
  ```

  Debe mostrar algo como `OpenSSH_for_Windows_9.x`. Si dice que no existe el comando, ve a
  **Configuración → Aplicaciones → Características opcionales → Agregar una característica**,
  instala **Cliente OpenSSH** y abre otra vez PowerShell.

---

## Paso 1. Preparar la carpeta de producción en la VPS

La VPS usa el mismo `.env.vps` que ya tienes desplegado, el de la versión 1.2. **No generes uno
nuevo**: la base de datos existe con esa contraseña.

```powershell
ssh USUARIO@IP_VPS "mkdir -p ~/proyectos/appnova/produccion && cp ~/proyectos/appnova/appnova-1.2/.env.vps ~/proyectos/appnova/produccion/ && chmod 700 ~/proyectos/appnova/produccion && chmod 600 ~/proyectos/appnova/produccion/.env.vps && ls -la ~/proyectos/appnova/produccion"
```

- [ ] Debe aparecer `.env.vps` con permisos `-rw-------`.
- Si te dice que no existe `appnova-1.2/.env.vps`, usa la carpeta `appnova-1.1`: tiene las
  mismas claves. **No uses la de `appnova-1.0`**, porque no tiene las credenciales de PayPal.

Anota la ruta completa de la carpeta para el paso 6:

```powershell
ssh USUARIO@IP_VPS "cd ~/proyectos/appnova/produccion && pwd"
```

- [ ] Ruta (`VPS_PATH`): `______________________________________`

---

## Paso 2. Generar la llave SSH para GitLab

Esta llave es **solo para GitLab**. No uses tu llave personal.

```powershell
ssh-keygen -t ed25519 -C gitlab-deploy -f "$env:USERPROFILE\.ssh\appnova_gitlab_deploy"
```

- Cuando pida *passphrase*, **presiona Enter dos veces** y déjala vacía. La usa un job
  automático y nadie puede escribirla.
- Se crean dos archivos en `C:\Users\TU_USUARIO_WINDOWS\.ssh\`:
  - `appnova_gitlab_deploy`: la **privada**, que va a GitLab.
  - `appnova_gitlab_deploy.pub`: la **pública**, que va a la VPS.

---

## Paso 3. Poner la llave pública en la VPS

Te pedirá tu contraseña normal de la VPS:

```powershell
Get-Content "$env:USERPROFILE\.ssh\appnova_gitlab_deploy.pub" | ssh USUARIO@IP_VPS "mkdir -p ~/.ssh && chmod 700 ~/.ssh && tr -d '\r' >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys"
```

El `tr -d '\r'` quita los saltos de línea de Windows que agrega PowerShell.

**Opcional, pero recomendado.** Restringe la llave para que solo pueda ejecutar comandos: sin
terminal interactiva ni túneles.

```powershell
ssh USUARIO@IP_VPS "sed -i '/gitlab-deploy$/{/^restrict /!s/^/restrict /}' ~/.ssh/authorized_keys"
```

---

## Paso 4. Probar que la llave funciona

```powershell
ssh -i "$env:USERPROFILE\.ssh\appnova_gitlab_deploy" USUARIO@IP_VPS "docker ps"
```

- [ ] Debe mostrar los contenedores **sin pedir contraseña**.
- Si pide contraseña, la llave no quedó bien. Repite el paso 3.

---

## Paso 5. Sacar la huella de la VPS

La huella le sirve a GitLab para comprobar que se conecta a tu VPS de verdad y no a un impostor.

```powershell
ssh-keygen -F IP_VPS
```

Sale algo así:

```
# Host IP_VPS found: line 5
IP_VPS ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI...
```

- [ ] Copia **la línea que NO empieza con `#`**. Si salen varias, cópialas todas. Si empieza con
  `|1|...` también sirve.
- Si no sale nada: entra una vez con `ssh USUARIO@IP_VPS`, responde `yes`, sal con `exit` y
  repite el comando.
- Si SSH usa otro puerto, por ejemplo 2222: `ssh-keygen -F "[IP_VPS]:2222"`.

---

## Paso 6. Crear las variables en GitLab

En GitLab: **tu proyecto → Settings → CI/CD → Variables → Add variable**
(en español: **Configuración → CI/CD → Variables → Agregar variable**).

En **todas** las variables:

- ✅ **Protect variable** marcado.
- ⬜ **Expand variable reference** desmarcado.
- **Environments**: `All (default)`.
- **Visibility**: `Visible`. Las de tipo File no se imprimen en los logs.

| # | Key | Type | Value |
|---|---|---|---|
| 1 | `SSH_PRIVATE_KEY` | **File** | La llave privada, con el comando de abajo |
| 2 | `SSH_KNOWN_HOSTS` | **File** | La línea del paso 5 |
| 3 | `VPS_HOST` | Variable | `IP_VPS` |
| 4 | `VPS_USER` | Variable | `USUARIO` |
| 5 | `VPS_PATH` | Variable | La ruta que anotaste en el paso 1, p. ej. `/home/USUARIO/proyectos/appnova/produccion` |
| 6 | `VITE_API_URL` | Variable | `http://IP_VPS:8500` (8500 es `LARAVEL_PORT` en `.env.vps`) |
| 7 | `VPS_PORT` | Variable | **Solo** si SSH no usa el puerto 22 |

Para copiar la llave privada al portapapeles:

```powershell
Get-Content "$env:USERPROFILE\.ssh\appnova_gitlab_deploy" -Raw | Set-Clipboard
```

Al pegarla en **Value**, revisa que:

- [ ] empiece con `-----BEGIN OPENSSH PRIVATE KEY-----`,
- [ ] termine con `-----END OPENSSH PRIVATE KEY-----`,
- [ ] no le falte ni sobre nada. El Enter final y los saltos de línea de Windows los corrige el
  job solo.

---

## Paso 7. Revisar ajustes del proyecto en GitLab

- [ ] **Settings → Repository → Protected branches**: `main` debe estar en la lista. En
  proyectos nuevos ya viene así. Si no está protegida, el pipeline de `main` **no recibe las
  variables** y falla.
- [ ] **Settings → General → Visibility, project features, permissions**: **Container
  registry** activado (viene activado por defecto).
- [ ] **Settings → Packages and registries → Cleanup policies**: activa la limpieza y conserva
  las **5** imágenes más recientes, para no llenar el espacio del registro.

---

## Paso 8. Subir el código a GitLab

Desde la PC donde tengas el repo clonado (copia la URL SSH o HTTPS del botón **Code** de tu
proyecto en GitLab):

```powershell
git remote add gitlab URL_DE_TU_PROYECTO_EN_GITLAB
git push gitlab main
```

Para subir a GitLab con SSH necesitas una llave **personal** registrada en tu perfil
(**Avatar → Preferences → SSH Keys**). No es la llave de despliegue: esa no se registra en tu
perfil. Con HTTPS, GitLab te pide un *Personal Access Token* en lugar de contraseña.

De aquí en adelante, para que los cambios lleguen a la VPS haz push a `gitlab`. Si también
quieres mantener GitHub al día, haz push a los dos (`git push origin main` y
`git push gitlab main`).

---

## Paso 9. Verificar el primer despliegue

- [ ] En GitLab: **Build → Pipelines**. Deben pasar, en orden: calidad → pruebas →
  `build:images` → `deploy:vps`.
- El primer `build:images` tarda más porque todavía no hay caché. Los siguientes son mucho
  más rápidos.
- [ ] Abre `http://IP_VPS:3900` (Vue) y `http://IP_VPS:8500` (Laravel) y revisa que funcionen.
- [ ] Revisa la versión desplegada:

  ```powershell
  ssh USUARIO@IP_VPS "cat ~/proyectos/appnova/produccion/release.env"
  ```

  `IMAGE_TAG` debe ser el commit que subiste.

El primer despliegue reemplaza los contenedores de la 1.2 y **conserva la base de datos y los
archivos**.

---

## Paso 10. Limpieza (cuando todo funcione)

- [ ] Guarda una copia del `.env.vps` en un gestor de contraseñas (Bitwarden, KeePassXC). Si se
  pierde, ya no hay acceso a la base de datos.
- [ ] Borra la llave privada de Windows. Ya vive en GitLab y, si la necesitas, generas otra:

  ```powershell
  Remove-Item "$env:USERPROFILE\.ssh\appnova_gitlab_deploy"
  ```

- [ ] Borra en la VPS las carpetas de versiones viejas. Son copias de tus secretos:

  ```powershell
  ssh USUARIO@IP_VPS "rm -rf ~/proyectos/appnova/appnova-1.0 ~/proyectos/appnova/appnova-1.1 ~/proyectos/appnova/appnova-1.2"
  ```

---

## Uso diario

| Quiero… | Hago… |
|---|---|
| Publicar cambios | Push o merge a `main` en GitLab |
| Volver a desplegar sin cambios | **Build → Pipelines → Run pipeline** sobre `main` |
| Regresar a la versión anterior | **Operate → Environments → production** → elegir un despliegue anterior → **Re-deploy** |
| Ver logs de la app | `ssh USUARIO@IP_VPS "docker logs --tail 100 appnova-equipo5-php-1"` |
| Ver qué versión está | `ssh USUARIO@IP_VPS "cat ~/proyectos/appnova/produccion/release.env"` |

La base de datos ya **no** está abierta a internet. Para entrar con DBeaver o pgAdmin, abre un
túnel y deja la ventana abierta:

```powershell
ssh -L 5435:127.0.0.1:5435 USUARIO@IP_VPS
```

Luego conéctate a `localhost`, puerto `5435`, con el usuario y la contraseña de `.env.vps`.

---

## Problemas comunes

| Error en el job | Causa | Solución |
|---|---|---|
| `Falta la variable ...` | No existe la variable o `main` no está protegida | Paso 6 y paso 7 |
| `Define la variable VITE_API_URL` | Falta `VITE_API_URL` | Paso 6, variable 6 |
| `Load key ...: invalid format` / `error in libcrypto` | La llave se pegó incompleta (el job ya corrige el Enter final y los saltos de línea de Windows) | Vuelve a copiarla con `Set-Clipboard` (paso 6) |
| `Permission denied (publickey)` | La llave pública no está en la VPS | Repite el paso 3 y prueba con el paso 4 |
| `Host key verification failed` | Huella incorrecta, o reinstalaron la VPS | Repite el paso 5 y actualiza `SSH_KNOWN_HOSTS` |
| `Falta .env.vps en ...` | `VPS_PATH` no apunta a la carpeta del paso 1 | Revisa la ruta con `pwd` (paso 1) |
| `permission denied ... docker.sock` | Tu usuario perdió el permiso de usar Docker | Pídele al profe que te agregue al grupo `docker` |

## Si se filtra la llave de despliegue

1. Quita su línea de la VPS:

   ```powershell
   ssh USUARIO@IP_VPS "sed -i '/gitlab-deploy$/d' ~/.ssh/authorized_keys"
   ```

2. Genera otra llave (pasos 2 a 4) y reemplaza `SSH_PRIVATE_KEY` en GitLab.

Los secretos de la app (`.env.vps`) no cambian: nunca estuvieron en GitLab.
