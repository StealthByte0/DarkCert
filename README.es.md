# DarkCert 5.0

[English](README.md) · **Español**

Herramienta web para generar y convertir certificados SSL/TLS sin recordar comandos de OpenSSL
ni de keytool: CSR, CA propia, mTLS, **certificados híbridos post-cuánticos**, PFX/P12/PEM y
keystores de Java. Usuarios con roles, base de datos cifrada e interfaz en español e inglés.

![Inicio](docs/screenshots/dashboard.png)

| Sección | Qué hace |
|---|---|
| **Solicitudes** | CSR + llave para un dominio, o con varios nombres / IPs (SAN). RSA o ECDSA |
| **Emisión** | Self-signed · CA local (llave cifrada AES-256 opcional) · Firmar con CA: servidor o cliente mTLS (+ `.p12`) · Híbrido post-cuántico ECDSA + ML-DSA |
| **Formatos** | PFX / P12 (con modo compatible 3DES) · PEM con toda la cadena |
| **Java Keytool** | Crear JKS + CSR · CSR desde JKS · Importar el certificado firmado · Agregar ROOT/CA al `cacerts` o a un truststore · PFX a JKS · Inspeccionar |
| **Referencia** | Comandos de OpenSSL y keytool listos para copiar |
| **Administración** | Usuarios y roles, contraseñas temporales, desbloqueos y bitácora cifrada |

Cada operación corre en una carpeta temporal privada que se borra al terminar la petición:
**el servidor nunca se queda con ninguna llave privada**.

![Usuarios y roles](docs/screenshots/users.png)

---

## Contenido

1. [Requisitos](#requisitos)
2. [Con Docker (recomendado)](#con-docker-recomendado)
3. [Instalación sin Docker](#instalación-sin-docker)
4. [Primer acceso y contraseñas](#primer-acceso-y-contraseñas)
5. [Usuarios y roles](#usuarios-y-roles)
6. [Mantenerlo actualizado (parches de seguridad)](#mantenerlo-actualizado-parches-de-seguridad)
7. [Idiomas](#idiomas)
8. [Base de datos cifrada y llave maestra](#base-de-datos-cifrada-y-llave-maestra)
9. [Configuración](#configuración)
10. [Pruebas](#pruebas)
11. [Seguridad](#seguridad)
12. [Estructura](#estructura)

---

## Requisitos

Con **Docker** solo necesitas Docker (con el plugin Compose); la imagen ya trae todo lo demás.

Sin Docker:

| Herramienta | Versión | Para qué |
|---|---|---|
| PHP | 8.1+ (recomendado 8.4) | La aplicación |
| Extensiones de PHP | `openssl`, `pdo_sqlite`, `sodium`, `zip`, `mbstring` | La app, el cifrado de la base y las descargas ZIP |
| OpenSSL (línea de comandos) | 3.0+ · **3.5+** para post-cuántico | Todas las operaciones con certificados |
| `keytool` de Java | Cualquier JRE 8+ | Sección Java Keytool (opcional) |
| Apache 2.4 con `mod_rewrite` y `mod_headers` | — | Producción (o nginx + PHP-FPM) |
| `curl`, `unzip` | — | Solo para correr las pruebas |

Instálalas:

```bash
# Debian 13 / Ubuntu 25.04+ (OpenSSL 3.5 -> incluye post-cuántico)
sudo apt install php php-cli php-sqlite3 php-zip php-mbstring openssl \
                 default-jre-headless apache2 libapache2-mod-php curl unzip

# RHEL / Rocky / Alma 9+
sudo dnf install php php-cli php-pdo php-mbstring php-sodium php-pecl-zip openssl \
                 java-21-openjdk-headless httpd curl unzip

# macOS (Homebrew), para desarrollo
brew install php openssl@3 openjdk
```

Luego revisa que no falte nada:

```bash
php bin/check.php
```

```
  OK   PHP >= 8.1             8.4.28
  OK   ext-pdo_sqlite         loaded
  ...
  OK   ML-DSA (OpenSSL 3.5+)  post-quantum enabled
  OK   keytool (Java)         found
Ready.
```

---

## Con Docker (recomendado)

La imagen se basa en `php:8.4-apache-trixie` (Debian 13, **OpenSSL 3.5**, Java 21), así que
funcionan todas las opciones, incluida la post-cuántica.

```bash
git clone https://github.com/StealthByte0/DarkCert.git
cd DarkCert
docker compose up -d --build
docker compose exec darkcert cat storage/keys/admin-inicial.txt   # contraseña inicial de admin
```

Abre **http://localhost:8080** y entra como `admin` con esa contraseña.

También puedes usar la imagen publicada, sin clonar. Se reconstruye cada semana con los
últimos parches de seguridad:

```bash
docker run -d --name darkcert --restart unless-stopped -p 127.0.0.1:8080:80 \
  -v darkcert-data:/var/www/darkcert/storage \
  -v darkcert-keys:/var/www/darkcert/storage/keys \
  ghcr.io/stealthbyte0/darkcert:latest
docker exec darkcert cat storage/keys/admin-inicial.txt
```

- **Dos volúmenes:** `darkcert-data` (base de datos y logs) y `darkcert-keys` (la llave
  maestra que cifra la base). Respáldalos **por separado**.
- **HTTPS:** el puerto solo se publica en `127.0.0.1`. Pon al frente un proxy inverso con
  certificado, porque las contraseñas y las llaves privadas no deben viajar en claro. Ejemplo con Caddy:

  ```
  darkcert.ejemplo.com {
      reverse_proxy 127.0.0.1:8080
  }
  ```

  Después descomenta `DARKCERT_TRUSTED_PROXIES` en `docker-compose.yml` para que DarkCert
  confíe en los encabezados `X-Forwarded-For` / `X-Forwarded-Proto` del proxy. Así las cookies
  salen `Secure`, se manda HSTS, y el bloqueo por fuerza bruta y la bitácora usan la IP real del
  cliente. Si los encabezados vienen de cualquier otro lado, se ignoran.
- **Salud:** el contenedor trae `HEALTHCHECK` (`docker ps` muestra `healthy`).

---

## Instalación sin Docker

```bash
sudo git clone https://github.com/StealthByte0/DarkCert.git /var/www/darkcert
cd /var/www/darkcert
php bin/check.php
sudo chown -R www-data:www-data storage && sudo chmod -R 700 storage
```

1. **El DocumentRoot debe apuntar a `public/`**, nunca a la raíz del proyecto. Hay un ejemplo
   completo de Apache con HTTPS en [`deploy/apache-darkcert.conf`](deploy/apache-darkcert.conf):
   ```bash
   sudo cp deploy/apache-darkcert.conf /etc/apache2/sites-available/darkcert.conf   # ajusta nombres y rutas
   sudo a2enmod rewrite headers ssl && sudo a2ensite darkcert && sudo systemctl reload apache2
   ```
2. Abre el sitio y sigue [Primer acceso](#primer-acceso-y-contraseñas).

Para probar rápido en tu equipo basta el servidor integrado de PHP:

```bash
php -S 127.0.0.1:8080 -t public public/index.php
```

---

## Primer acceso y contraseñas

**No hay contraseña por defecto.**

1. **El admin inicial se crea solo.** La primera vez que se abre DarkCert sin usuarios, crea el
   usuario `admin` (o el nombre de `DARKCERT_ADMIN_USER`) con una **contraseña aleatoria de 16
   caracteres**, distinta en cada instalación. Se escribe en `storage/keys/admin-inicial.txt`
   con permisos `0600`. Nunca aparece en la web ni en los logs.
   ```bash
   cat storage/keys/admin-inicial.txt                                 # sin Docker
   docker compose exec darkcert cat storage/keys/admin-inicial.txt    # con Docker
   ```
2. **Entra con ella.** DarkCert te obliga a cambiarla antes de usar cualquier otra cosa. Al
   cambiarla, el archivo se borra.
3. **Los usuarios nuevos reciben una contraseña temporal.** Cuando un admin da de alta a un
   usuario (o le restablece la contraseña), DarkCert genera una contraseña temporal aleatoria y
   la muestra **una sola vez**; no se guarda en ningún lado. Compártela por un canal seguro. El
   usuario tiene que cambiarla en su primer acceso.
4. **Política de contraseñas:**
   - mínimo 12 caracteres;
   - al menos 3 de estos 4 tipos: minúsculas, mayúsculas, números y símbolos;
   - no puede contener el nombre de usuario;
   - se guarda con Argon2id, y además el hash va cifrado en la base.
5. **Olvidé mi contraseña:** un admin usa **Contraseña temporal / desbloquear** sobre el
   usuario. Si el único admin olvida la suya, en el servidor:
   ```bash
   php bin/user.php passwd admin                              # o: docker compose exec darkcert php bin/user.php passwd admin
   ```
6. **Fuerza bruta:** tras 5 intentos fallidos por usuario (o 20 por IP) en 15 minutos, se
   bloquea el acceso. Se desbloquea con `php bin/user.php unlock <usuario>` o desde **Usuarios**.
7. **Sesiones:** cambiar o restablecer una contraseña, o desactivar un usuario, cierra al
   instante sus sesiones abiertas. Además, las sesiones expiran tras 30 minutos sin actividad.

---

## Usuarios y roles

**Administración → Usuarios** (solo admin).

| Rol | Puede |
|---|---|
| **Administrador** | Todo, más usuarios y bitácora |
| **Operador** | Generar, firmar y convertir certificados y keystores |
| **Consulta** | Ver el inicio y la referencia de comandos |

No se puede desactivar ni quitar el rol al último administrador activo.

Desde la terminal (en Docker, antepón `docker compose exec darkcert`):

```bash
php bin/user.php create <usuario> [--role=operador]   # roles: admin | operador | consulta
php bin/user.php passwd <usuario>                     # nueva contraseña, cierra sus sesiones
php bin/user.php role <usuario> <admin|operador|consulta>
php bin/user.php enable|disable|unlock|delete <usuario>
php bin/user.php list
php bin/user.php log 100                              # bitácora descifrada
```

La **bitácora** registra:
- los accesos (correctos, fallidos y bloqueados);
- los cambios de usuarios;
- los accesos denegados;
- cada certificado generado.

Nunca contiene contraseñas ni llaves, y se guarda cifrada.

---

## Mantenerlo actualizado (parches de seguridad)

DarkCert está pensado para mantenerse parchado sin trabajo manual:

| Qué | Cómo |
|---|---|
| **Imagen semanal** | `.github/workflows/docker.yml` reconstruye la imagen cada lunes con la imagen base más nueva y `apt-get upgrade`. Corre todas las pruebas dentro de ella, la escanea con **Trivy** y publica `ghcr.io/stealthbyte0/darkcert:latest`. Si hay una vulnerabilidad CRÍTICA con parche disponible, no se publica. |
| **Dependabot** | Abre un pull request cuando la imagen base o una GitHub Action tiene versión nueva. |
| **Pestaña Security** | Los resultados de Trivy aparecen en **Security → Code scanning**. |
| **Pruebas en cada cambio** | `.github/workflows/tests.yml` corre la suite en cada push y pull request. |

Para actualizar tu instalación:

```bash
docker compose pull && docker compose up -d        # imagen publicada
git pull && docker compose up -d --build           # compilada desde el código
```

Si quieres que se actualice sola, [Watchtower](https://containrrr.dev/watchtower/) (opcional)
baja la imagen nueva y reinicia el contenedor por su cuenta.

Sin Docker: mantén el sistema al día (`apt upgrade` / `dnf upgrade`) y haz `git pull`.

¿Encontraste una vulnerabilidad? Revisa [SECURITY.md](SECURITY.md).

---

## Idiomas

Usa el selector **ES · EN** arriba a la derecha (también está en el login). Si no has elegido
idioma, se usa el del navegador. Las vistas están en español. En inglés, el HTML se traduce con
`lang/en.php` (frases) y `lang/en_patterns.php` (mensajes con números o nombres). Los comandos
dentro de `<code>`/`<pre>` nunca se traducen.

Para agregar texto nuevo, escríbelo en español en la vista y agrega su traducción a
`lang/en.php`. `tests/run.sh` recorre todas las páginas en inglés y **falla si algún texto
quedó en español**.

---

## Base de datos cifrada y llave maestra

DarkCert usa su propia base SQLite (`storage/darkcert.sqlite`, permisos 0600), cifrada con
libsodium.

- **Qué va cifrado:**
  - el nombre y el correo de los usuarios, y **el hash de la contraseña**;
  - el detalle y la IP de la bitácora, con XChaCha20-Poly1305.
- **Intentos de login:** el usuario y la IP se guardan solo como HMAC, nunca en claro. Con la
  base sola, sin la llave, ni siquiera se puede empezar a romper las contraseñas.
- **Cada valor está ligado a su fila y columna** (dato asociado del AEAD), así que copiar el
  hash cifrado de un admin a otro usuario no sirve.
- **Llave maestra:** `storage/keys/master.key` (0600), o la ruta de `DARKCERT_MASTER_KEY`.
  **Respáldala por separado**: sin ella no se pueden leer los datos. Si falta, DarkCert no
  genera otra en silencio: se detiene con un mensaje claro.

---

## Configuración

Edita `config/config.php` para cambiar los valores sugeridos del Subject, los tiempos de sesión,
los límites de subida o la ruta de la llave maestra.

| Variable de entorno | Para qué |
|---|---|
| `DARKCERT_ADMIN_USER` | Nombre del admin inicial (por defecto `admin`) |
| `DARKCERT_MASTER_KEY` | Ruta de la llave maestra |
| `DARKCERT_STORAGE` | Carpeta de datos (base, logs y temporales) |
| `DARKCERT_TRUSTED_PROXIES` | IPs o CIDRs de los proxies inversos de confianza para `X-Forwarded-*` (vacío = ninguno) |
| `DARKCERT_BASE_PATH` | Si vive en un subdirectorio, p. ej. `/darkcert` |
| `DARKCERT_OPENSSL`, `DARKCERT_KEYTOOL` | Rutas de los binarios |
| `DARKCERT_DEBUG` | Muestra el detalle de los errores (nunca en producción) |

---

## Pruebas

```bash
./tests/run.sh                                       # necesita curl, unzip, openssl (+ keytool)
docker run --rm -v "$PWD:/src" -w /src --entrypoint ./tests/run.sh darkcert:ci   # dentro de la imagen
```

La suite levanta la app en un puerto local con datos temporales y corre **278 pruebas**:

- **Funcionalidad:** cada opción, con los certificados verificados con `openssl verify` y
  `keytool`.
- **Ataques:**
  - inyección de comandos, path traversal, CSRF y fuerza bruta;
  - escalamiento entre roles y revocación de sesiones;
  - redirección abierta y encabezados de proxy falsificados.
- **Cifrado:** que la base quede cifrada.
- **Traducción:** que no quede texto sin traducir.

---

## Seguridad

| Área | Medida |
|---|---|
| Comandos | `proc_open` con arreglo de argumentos, **sin shell**; validación por lista blanca; las contraseñas viajan por variables de entorno, nunca en la línea de comandos |
| Acceso | Todas las rutas exigen sesión y rol (privadas por defecto); token CSRF en todo POST; cookies `SameSite=Strict` |
| Contraseñas | Argon2id, política fuerte, bloqueo por intentos, admin inicial aleatorio, cambio obligatorio de las temporales |
| Sesiones | ID nuevo al iniciar sesión, expiración por inactividad, revocación inmediata |
| Datos | Base cifrada (libsodium), llave maestra aparte, bitácora sin secretos |
| Archivos | Carpeta temporal privada por petición (0700) que se borra al terminar; nombres saneados; nada sensible en `public/` |
| Navegador | Content-Security-Policy estricta (sin scripts en línea ni CDNs), X-Frame-Options, nosniff, Referrer-Policy, HSTS en HTTPS, `no-store` |
| Contenedor | Código de root y de solo lectura para Apache, `no-new-privileges`, `ServerTokens Prod`, imagen parchada cada semana |

---

## Estructura

```
public/            ÚNICA carpeta expuesta a la web (index.php + assets)
app/
  Core/            kernel, Router, Request, Response, Session, Csrf, Crypto, I18n...
  Controllers/     Auth, Admin, Profile, Dashboard, Csr, Issue, Pkcs12, Pem, Keytool, Tools
  Services/        CSR, emisión, paquetes, keystores, ejecución de procesos, carpeta temporal, validación
  Models/          User, LoginAttempt, AuditLog (SQLite cifrada)
  Views/           plantillas
config/            config.php, routes.php, menu.php, openssl_commands.php
lang/              traducciones al inglés
storage/           base de datos, logs, temporales y llaves (privado, fuera de public/)
bin/               user.php (usuarios), check.php (requisitos)
tests/run.sh       pruebas funcionales y de seguridad
deploy/            ejemplo de Apache
.github/           pruebas, imagen semanal con escaneo, Dependabot
```

---

## Licencia

[GPL-3.0](LICENSE)

© DarkCertificate, All Right Reserved by [Bl4ckD34thz](https://x.com/bl4ckd34thz)
