#!/usr/bin/env bash
# Pruebas de DarkCert: funcionalidad + ataques contra los huecos de la versión original.
#   ./tests/run.sh
# Levanta la app con el servidor de PHP en un puerto local, con un storage temporal
# (no toca storage/ real), y la prueba por HTTP con curl.

set -uo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
export DARKCERT_STORAGE="$WORK/storage"
export DARKCERT_I18N_MISSES="$WORK/i18n-misses.txt"   # textos sin traducción al inglés
PORT=$(( 20000 + RANDOM % 20000 ))
B="http://127.0.0.1:$PORT"
J="$WORK/cookies"
PASS='Pruebas-Seguras-2026'
PWNED="$WORK/PWNED"

cleanup() { [[ -n "${SRV:-}" ]] && kill "$SRV" 2>/dev/null; [[ -n "${SRV2:-}" ]] && kill "$SRV2" "${SRV3:-}" 2>/dev/null; rm -rf "$WORK"; }
trap cleanup EXIT

OK=0 BAD=0
pass() { OK=$((OK+1)); printf '  \033[32mPASS\033[0m %s\n' "$1"; }
fail() { BAD=$((BAD+1)); printf '  \033[31mFAIL\033[0m %s\n' "$1"; [[ -n "${2:-}" ]] && printf '       %s\n' "$2"; }
check() { local name="$1"; shift; if "$@" >/dev/null 2>&1; then pass "$name"; else fail "$name"; fi; }
eq() { if [[ "$2" == "$3" ]]; then pass "$1"; else fail "$1" "esperado [$3], obtenido [$2]"; fi; }
has() { if grep -qF -- "$3" <<< "$2"; then pass "$1"; else fail "$1" "no contiene [$3]"; fi; }

# ---------------------------------------------------------------- preparación
mkdir -p "$DARKCERT_STORAGE" "$WORK/f"
printf '%s' "$PASS" | php "$ROOT/bin/user.php" create tester --password-stdin >/dev/null || { echo "no se pudo crear usuario"; exit 1; }
php -S "127.0.0.1:$PORT" -t "$ROOT/public" "$ROOT/public/index.php" >"$WORK/server.log" 2>&1 &
SRV=$!
for _ in $(seq 1 50); do curl -s -o /dev/null "$B/login" && break; sleep 0.1; done

# Fixtures: CA root -> intermedia -> certificado de servidor
F="$WORK/f"
( cd "$F"
  openssl req -x509 -newkey rsa:2048 -nodes -keyout root.key -out root.cer -days 30 -subj "/CN=Test Root" \
    -addext basicConstraints=critical,CA:TRUE -addext keyUsage=critical,keyCertSign,cRLSign
  openssl req -newkey rsa:2048 -nodes -keyout inter.key -out inter.csr -subj "/CN=Test Inter"
  openssl x509 -req -in inter.csr -CA root.cer -CAkey root.key -CAcreateserial -out inter.cer -days 30 \
    -extfile <(printf 'basicConstraints=critical,CA:TRUE\nkeyUsage=critical,keyCertSign,cRLSign\n')
  openssl req -newkey rsa:2048 -nodes -keyout server.key -out server.csr -subj "/CN=app.ejemplo.com"
  openssl x509 -req -in server.csr -CA inter.cer -CAkey inter.key -CAcreateserial -out server.cer -days 30 \
    -extfile <(printf 'subjectAltName=DNS:app.ejemplo.com\n')
  openssl genrsa -out other.key 2048
  openssl pkey -in server.key -aes256 -passout pass:llave-secreta -out server-enc.key
  openssl x509 -in server.cer -outform der -out server.der
  cp server.key evil.php
) >/dev/null 2>&1

csrf() { curl -s -b "$J" -c "$J" "$B$1" | grep -oE 'name="_csrf" value="[0-9a-f]+"' | head -1 | sed 's/.*value="//;s/"$//'; }
login() { local t; t=$(csrf /login); curl -s -b "$J" -c "$J" -o /dev/null -w '%{http_code}' \
  --data-urlencode "_csrf=$t" --data-urlencode "username=$1" --data-urlencode "password=$2" "$B/login"; }
# POST multipart como usuario con sesión. Uso: postf <ruta> <salida> campo=valor ... (archivos: campo=@ruta)
postf() { local path="$1" out="$2"; shift 2; local t; t=$(csrf "$path"); local args=(-F "_csrf=$t")
  for a in "$@"; do if [[ "$a" == *=@* ]]; then args+=(-F "$a"); else args+=(--form-string "$a"); fi; done
  curl -s -b "$J" -c "$J" -D "$WORK/headers" -o "$out" -w '%{http_code}' "${args[@]}" "$B$path"; }

# POST urlencoded tomando el token de otra página. Uso: postp <página-del-token> <ruta> <salida> campo=valor ...
postp() { local page="$1" path="$2" out="$3"; shift 3; local t; t=$(csrf "$page"); local args=(--data-urlencode "_csrf=$t")
  for a in "$@"; do args+=(--data-urlencode "$a"); done
  curl -s -b "$J" -c "$J" -D "$WORK/headers" -o "$out" -w '%{http_code}' "${args[@]}" "$B$path"; }
code_of() { curl -s -b "$J" -c "$J" -o /dev/null -w '%{http_code}' "$B$1"; }
loc_of() { curl -s -b "$J" -c "$J" -o /dev/null -w '%{http_code} %{redirect_url}' "$B$1"; }
DBLOG() { php "$ROOT/bin/user.php" log 2000; }

CSR_FIELDS=(key_type=rsa2048 digest=sha256 C=MX ST=CDMX L=Mexico O=Acme OU=TI email=ti@ejemplo.com)

echo "== 1. Acceso sin sesión (antes: los scripts que generaban certificados no pedían login)"
PAGES=(/ /perfil /admin/usuarios /admin/usuarios/nuevo /admin/bitacora /csr /csr/san /selfsigned /ca /sign /pq /pfx /p12 /pem /keytool /keytool/create /keytool/csr /keytool/import /keytool/trust /keytool/pfx /keytool/inspect /openssl)
for p in "${PAGES[@]}"; do
  eq "GET $p sin sesión -> /login" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$B$p")" "302 $B/login"
done
eq "POST /csr sin sesión -> 401" "$(curl -s -o /dev/null -w '%{http_code}' -X POST -d cn=x.com "$B/csr")" "401"
for p in /createcertificateP12.php /generate_requestsam.php /loginHandler.php /dsdf_com_mx.key; do
  eq "URL vieja $p ya no existe" "$(curl -s -o /dev/null -w '%{http_code}' "$B$p")" "404"
done

echo "== 2. Archivos internos inaccesibles desde la web"
for p in /../storage/darkcert.sqlite /storage/darkcert.sqlite /app/bootstrap.php /config/config.php /.htaccess /assets/../../config/config.php; do
  code=$(curl -s --path-as-is -o "$WORK/leak" -w '%{http_code}' "$B$p")
  if [[ "$code" != "200" ]] && ! grep -qE 'SQLite|<\?php' "$WORK/leak"; then pass "no expone $p ($code)"; else fail "EXPONE $p ($code)"; fi
done

echo "== 3. Cabeceras de seguridad y cookie de sesión"
H=$(curl -s -D - -o /dev/null -c "$WORK/c0" "$B/login")
has "Content-Security-Policy estricta" "$H" "script-src 'self'"
has "X-Frame-Options DENY" "$H" "X-Frame-Options: DENY"
has "X-Content-Type-Options nosniff" "$H" "nosniff"
has "Cache-Control no-store" "$H" "no-store"
has "Cookie HttpOnly" "$H" "HttpOnly"
has "Cookie SameSite=Strict" "$H" "SameSite=Strict"
B1=$(curl -s "$B/login")
if grep -qE 'cdn\.|googleapis|jquery' <<< "$B1"; then fail "sin CDNs ni jQuery"; else pass "sin CDNs ni jQuery"; fi
if grep -qE '<script>[^<]' <<< "$B1"; then fail "sin scripts inline"; else pass "sin scripts inline"; fi

echo "== 4. Login (antes: contraseñas fijas en el código)"
rm -f "$J"
eq "contraseña incorrecta -> 401" "$(login tester incorrecta)" "401"
eq "usuario inexistente -> 401" "$(login nadie "$PASS")" "401"
eq "contraseñas viejas del código ya no sirven" "$(login darkcert 'P@ssw0rd$123')" "401"
curl -s -c "$J" -b "$J" -o /dev/null "$B/login"
eq "login sin token CSRF -> 419" "$(curl -s -b "$J" -o /dev/null -w '%{http_code}' --data-urlencode username=tester --data-urlencode "password=$PASS" "$B/login")" "419"
rm -f "$J"; curl -s -c "$J" -o /dev/null "$B/login"; SID1=$(awk '/darkcert_sid/{print $7}' "$J")
eq "login correcto -> 302" "$(login tester "$PASS")" "302"
SID2=$(awk '/darkcert_sid/{print $7}' "$J")
if [[ -n "$SID1" && "$SID1" != "$SID2" ]]; then pass "ID de sesión cambia al iniciar sesión (anti fijación)"; else fail "ID de sesión cambia al iniciar sesión"; fi
eq "dashboard con sesión -> 200" "$(curl -s -b "$J" -o /dev/null -w '%{http_code}' "$B/")" "200"
for p in "${PAGES[@]}"; do
  body=$(curl -s -b "$J" -w '\n%{http_code}' "$B$p")
  if [[ "${body##*$'\n'}" == 200 ]] && grep -qF 'All Right Reserved by <a class="dc-author" href="https://x.com/bl4ckd34thz" target="_blank" rel="noopener noreferrer"' <<< "$body" && grep -q 'class="footer"' <<< "$body"; then
    pass "GET $p -> 200 con footer"; else fail "GET $p -> 200 con footer" "${body##*$'\n'}"; fi
done
DASH=$(curl -s -b "$J" "$B/")
has "dashboard con radar" "$DASH" 'class="radar-sweep"'
for word in "CA INTERNA"; do
  if grep -qiF "$word" <<< "$DASH$(curl -s -b "$J" "$B/openssl")"; then fail "sin referencias a '$word'"; else pass "sin referencias a '$word'"; fi
done

echo "== 5. Fuerza bruta"
J2="$WORK/cookies2"; JSAVE="$J"; J="$J2"
for _ in 1 2 3 4 5; do login tester mala >/dev/null; done
rm -f "$J"; t=$(csrf /login)
out=$(curl -s -b "$J" -c "$J" --data-urlencode "_csrf=$t" --data-urlencode username=tester --data-urlencode "password=$PASS" "$B/login")
has "tras 5 fallos se bloquea (aun con la contraseña correcta)" "$out" "Demasiados intentos"
php "$ROOT/bin/user.php" unlock tester >/dev/null
rm -f "$J"; eq "bin/user.php unlock desbloquea" "$(login tester "$PASS")" "302"
J="$JSAVE"

echo "== 6. CSRF"
eq "POST /csr sin token -> 419" "$(curl -s -b "$J" -o /dev/null -w '%{http_code}' -X POST -F cn=a.com "$B/csr")" "419"
eq "POST /csr token falso -> 419" "$(curl -s -b "$J" -o /dev/null -w '%{http_code}' -X POST -F _csrf=$(printf 'a%.0s' {1..64}) -F cn=a.com "$B/csr")" "419"

echo "== 7. CSR"
code=$(postf /csr "$WORK/csr.zip" cn=www.ejemplo.com "${CSR_FIELDS[@]}")
eq "CSR simple -> 200" "$code" "200"
has "descarga www.ejemplo.com.zip" "$(cat "$WORK/headers")" 'filename="www.ejemplo.com.zip"'
mkdir -p "$WORK/csr" && (cd "$WORK/csr" && unzip -oq ../csr.zip)
check "ZIP con .csr y .key" test -s "$WORK/csr/www.ejemplo.com.csr" -a -s "$WORK/csr/www.ejemplo.com.key"
check "CSR válida" openssl req -in "$WORK/csr/www.ejemplo.com.csr" -noout -verify
SUBJ=$(openssl req -in "$WORK/csr/www.ejemplo.com.csr" -noout -subject)
has "Subject con O=Acme y CN" "$SUBJ" "O=Acme"
has "SAN incluye el CN" "$(openssl req -in "$WORK/csr/www.ejemplo.com.csr" -noout -text)" "DNS:www.ejemplo.com"
check "llave corresponde a la CSR" bash -c "[[ \$(openssl req -in '$WORK/csr/www.ejemplo.com.csr' -noout -pubkey) == \$(openssl pkey -in '$WORK/csr/www.ejemplo.com.key' -pubout) ]]"

code=$(postf /csr/san "$WORK/san.zip" 'sans[]=web.ejemplo.com' 'sans[]=api.ejemplo.com' 'sans[]=10.0.0.5' "${CSR_FIELDS[@]}")
eq "CSR SAN -> 200" "$code" "200"
mkdir -p "$WORK/san" && (cd "$WORK/san" && unzip -oq ../san.zip)
SANTXT=$(openssl req -in "$WORK/san/web.ejemplo.com.csr" -noout -text)
has "SAN con DNS adicional" "$SANTXT" "DNS:api.ejemplo.com"
has "SAN con IP" "$SANTXT" "IP Address:10.0.0.5"

code=$(postf /csr "$WORK/wc.zip" 'cn=*.ejemplo.com' "${CSR_FIELDS[@]}")
eq "CSR wildcard -> 200" "$code" "200"
has "nombre de archivo wildcard" "$(cat "$WORK/headers")" 'wildcard.ejemplo.com.zip'

code=$(postf /csr "$WORK/ec.zip" cn=ec.ejemplo.com key_type=ecp256 digest=sha384 C=MX ST=CDMX L=Mexico O=Acme OU=TI)
mkdir -p "$WORK/ec" && (cd "$WORK/ec" && unzip -oq ../ec.zip 2>/dev/null)
has "CSR ECDSA P-256" "$(openssl pkey -in "$WORK/ec/ec.ejemplo.com.key" -noout -text 2>&1)" "P-256"

echo "== 8. Inyección (antes: shell_exec con lo que escribía el usuario)"
rm -f "$PWNED"
eq "CN con '; touch' -> 422" "$(postf /csr "$WORK/x" "cn=a.com; touch $PWNED" "${CSR_FIELDS[@]}")" "422"
eq "CN con \$(...) -> 422" "$(postf /csr "$WORK/x" "cn=\$(touch $PWNED).com" "${CSR_FIELDS[@]}")" "422"
eq "key_type con comando -> 422" "$(postf /csr "$WORK/x" cn=a.com "key_type=rsa:2048 -out $PWNED" digest=sha256 C=MX ST=a L=a O=a OU=a)" "422"
eq "O con salto de línea (inyección de config) -> 422" "$(postf /csr "$WORK/x" cn=a.com key_type=rsa2048 digest=sha256 C=MX ST=a L=a $'O=Acme\nsubjectAltName=DNS:evil.com' OU=a)" "422"
eq "O con /CN=evil (inyección de Subject) -> 422" "$(postf /csr "$WORK/x" cn=a.com key_type=rsa2048 digest=sha256 C=MX ST=a L=a 'O=Acme/CN=evil.com' OU=a)" "422"
eq "SAN con coma (SAN extra) -> 422" "$(postf /csr/san "$WORK/x" 'sans[]=a.com,DNS:evil.com' key_type=rsa2048 digest=sha256 C=MX ST=a L=a O=a OU=a)" "422"
PWD_INJ="x'; touch $PWNED; echo '"
code=$(postf /pfx "$WORK/inj.pfx" key_file=@"$F/server.key" cert_file=@"$F/server.cer" "password=$PWD_INJ" "password_confirmation=$PWD_INJ")
eq "contraseña con comando: se acepta como texto -> 200" "$code" "200"
check "...y el PFX abre con esa contraseña literal" env P="$PWD_INJ" openssl pkcs12 -in "$WORK/inj.pfx" -noout -passin env:P
check "NINGÚN comando inyectado se ejecutó" test ! -e "$PWNED"

echo "== 9. PFX / P12"
code=$(postf /pfx "$WORK/out.pfx" key_file=@"$F/server.key" cert_file=@"$F/server.cer" inter_file=@"$F/inter.cer" root_file=@"$F/root.cer" password=ClavePfx-123 password_confirmation=ClavePfx-123)
eq "PFX completo -> 200" "$code" "200"
has "nombre por defecto = CN" "$(cat "$WORK/headers")" 'app.ejemplo.com.pfx'
eq "PFX contiene 3 certificados" "$(openssl pkcs12 -in "$WORK/out.pfx" -nokeys -passin pass:ClavePfx-123 2>/dev/null | grep -c 'BEGIN CERTIFICATE')" "3"
check "PFX contiene la llave" bash -c "openssl pkcs12 -in '$WORK/out.pfx' -nocerts -nodes -passin pass:ClavePfx-123 2>/dev/null | grep -q 'PRIVATE KEY'"
code=$(postf /p12 "$WORK/out.p12" key_file=@"$F/server.key" cert_file=@"$F/server.der" password=ClavePfx-123 password_confirmation=ClavePfx-123 output_name=miapp legacy=1)
eq "P12 con certificado DER y modo compatible -> 200" "$code" "200"
has "P12 con nombre elegido" "$(cat "$WORK/headers")" 'miapp.p12'
has "modo compatible usa 3DES" "$(openssl pkcs12 -in "$WORK/out.p12" -info -noout -passin pass:ClavePfx-123 2>&1)" "3-KeyTripleDES"
code=$(postf /pfx "$WORK/x" key_file=@"$F/other.key" cert_file=@"$F/server.cer" password=ClavePfx-123 password_confirmation=ClavePfx-123)
eq "llave que no corresponde -> 422" "$code" "422"
has "...con mensaje claro" "$(cat "$WORK/x")" "NO corresponde"
eq "contraseñas distintas -> 422" "$(postf /pfx "$WORK/x" key_file=@"$F/server.key" cert_file=@"$F/server.cer" password=ClavePfx-123 password_confirmation=otra-cosa-1)" "422"
eq "contraseña corta -> 422" "$(postf /pfx "$WORK/x" key_file=@"$F/server.key" cert_file=@"$F/server.cer" password=123 password_confirmation=123)" "422"
eq "llave cifrada sin su contraseña -> 422" "$(postf /pfx "$WORK/x" key_file=@"$F/server-enc.key" cert_file=@"$F/server.cer" password=ClavePfx-123 password_confirmation=ClavePfx-123)" "422"
eq "llave cifrada con su contraseña -> 200" "$(postf /pfx "$WORK/x" key_file=@"$F/server-enc.key" key_passphrase=llave-secreta cert_file=@"$F/server.cer" password=ClavePfx-123 password_confirmation=ClavePfx-123)" "200"
eq "extensión .php rechazada -> 422" "$(postf /pfx "$WORK/x" key_file=@"$F/evil.php" cert_file=@"$F/server.cer" password=ClavePfx-123 password_confirmation=ClavePfx-123)" "422"
eq "certificado basura rechazado -> 422" "$(postf /pfx "$WORK/x" key_file=@"$F/server.key" cert_file=@"$F/server.csr;filename=fake.cer" password=ClavePfx-123 password_confirmation=ClavePfx-123)" "422"

echo "== 10. Path traversal en nombres (antes: \"\$pemName.pem\" sin limpiar)"
code=$(postf /p12 "$WORK/x" key_file=@"$F/server.key" cert_file=@"$F/server.cer" password=ClavePfx-123 password_confirmation=ClavePfx-123 'output_name=../../../../tmp/evil')
eq "nombre con ../ -> 200 (se limpia)" "$code" "200"
HD=$(grep -i '^Content-Disposition' "$WORK/headers")
if [[ "$HD" == *'..'* || "$HD" == *'/'* ]]; then fail "Content-Disposition sin ../" "$HD"; else pass "Content-Disposition sin ../ ($(sed 's/.*filename="\([^"]*\)".*/\1/' <<< "$HD"))"; fi
code=$(postf /pem "$WORK/x" key_file=@"$F/server.key" cert_file=@"$F/server.cer" 'output_name=../../public/robado' include_key=1)
check "no se escribió nada en public/" bash -c "! ls '$ROOT/public' | grep -qiE 'robado|\.pem|\.key'"

echo "== 11. PEM"
code=$(postf /pem "$WORK/out.pem" key_file=@"$F/server.key" cert_file=@"$F/server.cer" inter_file=@"$F/inter.cer" root_file=@"$F/root.cer" include_key=1)
eq "PEM completo -> 200" "$code" "200"
eq "PEM: llave + 3 certificados" "$(grep -c 'BEGIN' "$WORK/out.pem")" "4"
check "PEM: la llave va primero" bash -c "head -1 '$WORK/out.pem' | grep -q 'PRIVATE KEY'"
postf /pem "$WORK/nokey.pem" key_file=@"$F/server.key" cert_file=@"$F/server.cer" >/dev/null
check "PEM sin llave si se desmarca la opción" bash -c "! grep -q 'PRIVATE KEY' '$WORK/nokey.pem'"
check "PEM verifica contra la cadena" openssl verify -CAfile "$F/root.cer" -untrusted "$F/inter.cer" "$F/server.cer"

echo "== 12. Emisión: self-signed, CA local, firma con CA, post-cuántico"
code=$(postf /selfsigned "$WORK/ss.zip" cn=lab.ejemplo.com 'sans[]=10.1.1.1' key_type=ecp256 days=90 C=MX O=Lab)
eq "self-signed -> 200" "$code" "200"
mkdir -p "$WORK/ss" && (cd "$WORK/ss" && unzip -oq ../ss.zip)
SST=$(openssl x509 -in "$WORK/ss/lab.ejemplo.com.crt" -noout -text 2>&1)
has "self-signed con SAN DNS" "$SST" "DNS:lab.ejemplo.com"
has "self-signed con SAN IP" "$SST" "IP Address:10.1.1.1"
has "self-signed serverAuth" "$SST" "TLS Web Server Authentication"
eq "self-signed: Subject solo con lo capturado" "$(openssl x509 -in "$WORK/ss/lab.ejemplo.com.crt" -noout -subject -nameopt compat)" "subject=/C=MX/O=Lab/CN=lab.ejemplo.com"
eq "self-signed más de 3650 días -> 422" "$(postf /selfsigned "$WORK/x" cn=a.com key_type=rsa2048 days=99999)" "422"
eq "self-signed CN con inyección -> 422" "$(postf /selfsigned "$WORK/x" "cn=a.com/CN=evil" key_type=rsa2048 days=30)" "422"

code=$(postf /ca "$WORK/ca.zip" "name=Mi Empresa Root CA" key_type=rsa2048 days=365 key_password=ClaveCa-1234 key_password_confirmation=ClaveCa-1234 O="Mi Empresa")
eq "CA local -> 200" "$code" "200"
mkdir -p "$WORK/ca" && (cd "$WORK/ca" && unzip -oq ../ca.zip)
CAF="$WORK/ca/Mi-Empresa-Root-CA"; [[ -f "$CAF.crt" ]] || CAF=$(ls "$WORK/ca/"*.crt | sed 's/\.crt$//')
has "CA con CA:TRUE" "$(openssl x509 -in "$CAF.crt" -noout -text)" "CA:TRUE"
check "llave de la CA cifrada" grep -q "ENCRYPTED PRIVATE KEY" "$CAF.key"
check "la llave abre con su contraseña" openssl pkey -in "$CAF.key" -passin pass:ClaveCa-1234 -noout
eq "CA: contraseñas distintas -> 422" "$(postf /ca "$WORK/x" name=X key_type=rsa2048 days=30 key_password=ClaveCa-1234 key_password_confirmation=otra-1234)" "422"

code=$(postf /sign "$WORK/srv.zip" type=server cn=api.ejemplo.com 'sans[]=api2.ejemplo.com' key_type=rsa2048 days=200 ca_cert=@"$CAF.crt" ca_key=@"$CAF.key" ca_key_password=ClaveCa-1234)
eq "firma servidor con CA -> 200" "$code" "200"
mkdir -p "$WORK/srv" && (cd "$WORK/srv" && unzip -oq ../srv.zip)
check "certificado de servidor verifica contra la CA" openssl verify -CAfile "$CAF.crt" "$WORK/srv/api.ejemplo.com.crt"
has "servidor con serverAuth" "$(openssl x509 -in "$WORK/srv/api.ejemplo.com.crt" -noout -text)" "TLS Web Server Authentication"
has "servidor con SAN adicional" "$(openssl x509 -in "$WORK/srv/api.ejemplo.com.crt" -noout -text)" "DNS:api2.ejemplo.com"
code=$(postf /sign "$WORK/cli.zip" type=client "cn=Usuario Pruebas" key_type=ecp256 days=90 ca_cert=@"$CAF.crt" ca_key=@"$CAF.key" ca_key_password=ClaveCa-1234 p12_password=ClaveP12-123 p12_password_confirmation=ClaveP12-123)
eq "firma cliente mTLS con .p12 -> 200" "$code" "200"
mkdir -p "$WORK/cli" && (cd "$WORK/cli" && unzip -oq ../cli.zip)
CLI=$(ls "$WORK/cli/"*.crt | grep -v '/ca.crt')
has "cliente con clientAuth" "$(openssl x509 -in "$CLI" -noout -text)" "TLS Web Client Authentication"
check "cliente verifica contra la CA" openssl verify -CAfile "$CAF.crt" "$CLI"
check ".p12 del cliente abre con su contraseña" bash -c "openssl pkcs12 -in $WORK/cli/*.p12 -noout -passin pass:ClaveP12-123"
eq "firma con contraseña de CA incorrecta -> 422" "$(postf /sign "$WORK/x" type=server cn=a.com key_type=rsa2048 days=30 ca_cert=@"$CAF.crt" ca_key=@"$CAF.key" ca_key_password=mala-1234)" "422"
eq "firma con un certificado que no es CA -> 422" "$(postf /sign "$WORK/x" type=server cn=a.com key_type=rsa2048 days=30 ca_cert=@"$F/server.cer" ca_key=@"$F/server.key")" "422"
has "...con mensaje claro" "$(cat "$WORK/x")" "no es de una CA"
eq "firma con llave de otra CA -> 422" "$(postf /sign "$WORK/x" type=server cn=a.com key_type=rsa2048 days=30 ca_cert=@"$F/root.cer" ca_key=@"$F/other.key")" "422"

if openssl list -signature-algorithms 2>/dev/null | grep -q ML-DSA-65; then
  code=$(postf /pq "$WORK/pq.zip" cn=pq.ejemplo.com mldsa=ML-DSA-65 days=90 "ca_name=Lab PQ CA")
  eq "híbrido post-cuántico -> 200" "$code" "200"
  mkdir -p "$WORK/pq" && (cd "$WORK/pq" && unzip -oq ../pq.zip)
  check "cadena ML-DSA verifica" openssl verify -CAfile "$WORK/pq/pq/ca.crt" "$WORK/pq/pq/server.crt"
  check "cadena ECDSA verifica" openssl verify -CAfile "$WORK/pq/classic/ca.crt" "$WORK/pq/classic/server.crt"
  has "certificado PQ firmado con ML-DSA-65" "$(openssl x509 -in "$WORK/pq/pq/server.crt" -noout -text)" "ML-DSA-65"
  check "incluye SERVER-CONFIG.txt" grep -q X25519MLKEM768 "$WORK/pq/SERVER-CONFIG.txt"
  eq "nivel ML-DSA inválido -> 422" "$(postf /pq "$WORK/x" cn=a.com mldsa=ML-DSA-1 days=30 ca_name=X)" "422"
else
  pass "OpenSSL sin ML-DSA: prueba post-cuántica omitida"
fi

echo "== 13. Java keytool"
if command -v keytool >/dev/null; then
  code=$(postf /keytool/create "$WORK/kt.zip" cn=java.ejemplo.com 'sans[]=java2.ejemplo.com' key_type=rsa2048 days=365 store_password=ClaveJks-123 store_password_confirmation=ClaveJks-123 O=Acme)
  eq "crear JKS + CSR -> 200" "$code" "200"
  mkdir -p "$WORK/kt" && (cd "$WORK/kt" && unzip -oq ../kt.zip)
  check "JKS abre con keytool" keytool -list -keystore "$WORK/kt/java.ejemplo.com.jks" -storepass ClaveJks-123
  has "CSR del JKS con SAN" "$(openssl req -in "$WORK/kt/java.ejemplo.com.csr" -noout -text)" "DNS:java2.ejemplo.com"
  code=$(postf /keytool/csr "$WORK/kt2.csr" store_file=@"$WORK/kt/java.ejemplo.com.jks" store_password=ClaveJks-123)
  eq "CSR desde JKS (alias automático) -> 200" "$code" "200"
  check "CSR válida" openssl req -in "$WORK/kt2.csr" -noout -verify
  eq "JKS con contraseña incorrecta -> 422" "$(postf /keytool/csr "$WORK/x" store_file=@"$WORK/kt/java.ejemplo.com.jks" store_password=mala-123)" "422"
  # La CA local firma la CSR y se importa la respuesta
  openssl x509 -req -in "$WORK/kt/java.ejemplo.com.csr" -CA "$CAF.crt" -CAkey "$CAF.key" -passin pass:ClaveCa-1234 -set_serial 77 -days 30 -copy_extensions copy -out "$WORK/kt/signed.cer" 2>/dev/null
  code=$(postf /keytool/import "$WORK/kt-signed.jks" store_file=@"$WORK/kt/java.ejemplo.com.jks" store_password=ClaveJks-123 cert_file=@"$WORK/kt/signed.cer" root_file=@"$CAF.crt")
  eq "importar certificado firmado -> 200" "$code" "200"
  has "JKS con cadena de 2" "$(keytool -J-Duser.language=en -list -v -keystore "$WORK/kt-signed.jks" -storepass ClaveJks-123)" "Certificate chain length: 2"
  eq "importar certificado ajeno -> 422" "$(postf /keytool/import "$WORK/x" store_file=@"$WORK/kt/java.ejemplo.com.jks" store_password=ClaveJks-123 cert_file=@"$F/server.cer" inter_file=@"$F/inter.cer" root_file=@"$F/root.cer")" "422"
  code=$(postf /keytool/trust "$WORK/trust.jks" root_file=@"$F/root.cer" inter_file=@"$F/inter.cer")
  eq "truststore nuevo (changeit) -> 200" "$code" "200"
  eq "truststore con 2 entradas" "$(keytool -list -keystore "$WORK/trust.jks" -storepass changeit 2>/dev/null | grep -c trustedCertEntry)" "2"
  code=$(postf /keytool/trust "$WORK/trust2.jks" store_file=@"$WORK/trust.jks" cert_file=@"$F/root.cer")
  eq "agregar a truststore existente (alias repetido) -> 200" "$code" "200"
  eq "truststore con 3 entradas" "$(keytool -list -keystore "$WORK/trust2.jks" -storepass changeit 2>/dev/null | grep -c trustedCertEntry)" "3"
  code=$(postf /keytool/pfx "$WORK/out.jks" pfx_file=@"$WORK/out.pfx" pfx_password=ClavePfx-123 jks_password=ClaveJks-123 jks_password_confirmation=ClaveJks-123 output_name=app)
  eq "PFX a JKS -> 200" "$code" "200"
  check "JKS del PFX abre" keytool -list -keystore "$WORK/out.jks" -storepass ClaveJks-123
  code=$(postf /keytool/inspect "$WORK/insp.html" store_file=@"$WORK/trust.jks" store_password=changeit)
  eq "inspeccionar -> 200" "$code" "200"
  has "inspección muestra el contenido" "$(cat "$WORK/insp.html")" "trustedCertEntry"
else
  code=$(postf /keytool/pfx "$WORK/out.jks" pfx_file=@"$WORK/out.pfx" pfx_password=ClavePfx-123 jks_password=ClaveJks-123 jks_password_confirmation=ClaveJks-123 output_name=app)
  eq "sin keytool: PFX a JKS da error claro (422)" "$code" "422"
  has "...mensaje 'keytool no está instalado'" "$(cat "$WORK/out.jks")" "keytool no est"
  eq "sin keytool: crear JKS da error claro (422)" "$(postf /keytool/create "$WORK/x" cn=a.com key_type=rsa2048 days=30 store_password=ClaveJks-123 store_password_confirmation=ClaveJks-123)" "422"
  eq "sin keytool: truststore da error claro (422)" "$(postf /keytool/trust "$WORK/x" root_file=@"$F/root.cer")" "422"
fi

echo "== 15. Usuarios, roles y cifrado de la base"
JADMIN="$J"
OPPASS='Operador-Nuevo-2026'
code=$(postp /admin/usuarios/nuevo /admin/usuarios/guardar "$WORK/u.html" username=operador1 "name=Operador Uno" email=op1@ejemplo.com role=operador)
eq "admin crea usuario operador -> 200" "$code" "200"
TMP=$(grep -oE 'id="tmpPass">[^<]+' "$WORK/u.html" | sed 's/.*>//; s/&amp;/\&/g; s/&#039;/'"'"'/g; s/&quot;/"/g; s/&lt;/</g; s/&gt;/>/g')
check "se muestra la contraseña temporal (16 caracteres)" test "${#TMP}" -eq 16
check "la contraseña temporal no queda en la bitácora" bash -c "! php '$ROOT/bin/user.php' log 2000 | grep -qF -- '$TMP'"
eq "usuario repetido -> 422" "$(postp /admin/usuarios/nuevo /admin/usuarios/guardar "$WORK/x" username=operador1 name=X role=operador)" "422"
eq "usuario con caracteres raros -> 422" "$(postp /admin/usuarios/nuevo /admin/usuarios/guardar "$WORK/x" "username=../admin" name=X role=operador)" "422"
eq "rol inventado -> 422" "$(postp /admin/usuarios/nuevo /admin/usuarios/guardar "$WORK/x" username=raro1 name=X role=superadmin)" "422"
postp /admin/usuarios/nuevo /admin/usuarios/guardar "$WORK/x" username=xss1 'name=<script>alert(1)</script>' role=consulta >/dev/null
USERS=$(curl -s -b "$J" "$B/admin/usuarios")
if grep -qF '<script>alert(1)' <<< "$USERS"; then fail "XSS en el nombre se escapa"; else has "XSS en el nombre se escapa" "$USERS" '&lt;script&gt;alert(1)'; fi
eq "POST de admin sin token CSRF -> 419" "$(curl -s -b "$J" -o /dev/null -w '%{http_code}' -d id=1 "$B/admin/usuarios/estado")" "419"
eq "editar usuario inexistente -> 404" "$(code_of '/admin/usuarios/editar?id=9999')" "404"
eq "editar con id no numérico -> 404" "$(code_of '/admin/usuarios/editar?id=1%20OR%201=1')" "404"
ADMIN_ID=$(php -r '$p=new PDO("sqlite:'"$DARKCERT_STORAGE"'/darkcert.sqlite"); echo $p->query("select id from users where username=\"tester\"")->fetchColumn();')
OP_ID=$(php -r '$p=new PDO("sqlite:'"$DARKCERT_STORAGE"'/darkcert.sqlite"); echo $p->query("select id from users where username=\"operador1\"")->fetchColumn();')
postp / /admin/usuarios/estado "$WORK/x" "id=$ADMIN_ID" >/dev/null
eq "admin no puede desactivarse a sí mismo" "$(code_of /)" "200"
eq "admin no puede quitarse su propio rol -> 422" "$(postp / /admin/usuarios/guardar "$WORK/x" "id=$ADMIN_ID" name=Tester role=consulta)" "422"

# --- el operador entra con la temporal
JOP="$WORK/cookies-op"; J="$JOP"
eq "operador entra con la contraseña temporal -> 302" "$(login operador1 "$TMP")" "302"
eq "con contraseña temporal, / manda a /perfil" "$(loc_of /)" "302 $B/perfil"
eq "con contraseña temporal, /csr manda a /perfil" "$(loc_of /csr)" "302 $B/perfil"
eq "con contraseña temporal, POST /csr -> 403" "$(postp /perfil /csr "$WORK/x" cn=a.com "${CSR_FIELDS[@]}")" "403"
eq "cambio con contraseña actual incorrecta -> 422" "$(postp /perfil /perfil/password "$WORK/x" current_password=mala new_password="$OPPASS" new_password_confirmation="$OPPASS")" "422"
eq "nueva contraseña débil -> 422" "$(postp /perfil /perfil/password "$WORK/x" "current_password=$TMP" new_password=abcdefghijkl new_password_confirmation=abcdefghijkl)" "422"
eq "nueva contraseña con el usuario -> 422" "$(postp /perfil /perfil/password "$WORK/x" "current_password=$TMP" new_password=Operador1-XYZ-9 new_password_confirmation=Operador1-XYZ-9)" "422"
eq "cambio correcto -> 302" "$(postp /perfil /perfil/password "$WORK/x" "current_password=$TMP" "new_password=$OPPASS" "new_password_confirmation=$OPPASS")" "302"
eq "operador ya usa herramientas" "$(code_of /csr)" "200"
eq "operador genera CSR -> 200" "$(postf /csr "$WORK/x" cn=op.ejemplo.com "${CSR_FIELDS[@]}")" "200"
eq "operador NO ve usuarios -> 403" "$(code_of /admin/usuarios)" "403"
eq "operador NO ve bitácora -> 403" "$(code_of /admin/bitacora)" "403"
eq "operador NO puede crear usuarios (escalada) -> 403" "$(postp / /admin/usuarios/guardar "$WORK/x" username=hacker1 name=H role=admin)" "403"
eq "operador NO puede hacerse admin (escalada) -> 403" "$(postp / /admin/usuarios/guardar "$WORK/x" "id=$OP_ID" name=H role=admin)" "403"
check "...y su rol sigue siendo operador" bash -c "php '$ROOT/bin/user.php' list | grep -qE '^operador1 +operador'"
if grep -q '/admin/usuarios' <<< "$(curl -s -b "$J" "$B/")"; then fail "el menú del operador no muestra Administración"; else pass "el menú del operador no muestra Administración"; fi

# --- usuario de consulta
J="$JADMIN"
postp /admin/usuarios/nuevo /admin/usuarios/guardar "$WORK/c.html" username=consulta1 "name=Consulta Uno" role=consulta >/dev/null
CTMP=$(grep -oE 'id="tmpPass">[^<]+' "$WORK/c.html" | sed 's/.*>//; s/&amp;/\&/g; s/&#039;/'"'"'/g; s/&quot;/"/g; s/&lt;/</g; s/&gt;/>/g')
JC="$WORK/cookies-c"; J="$JC"
login consulta1 "$CTMP" >/dev/null
postp /perfil /perfil/password "$WORK/x" "current_password=$CTMP" new_password=Consulta-Nueva-2026 new_password_confirmation=Consulta-Nueva-2026 >/dev/null
eq "consulta ve el inicio" "$(code_of /)" "200"
eq "consulta ve comandos" "$(code_of /openssl)" "200"
eq "consulta NO usa herramientas (GET) -> 403" "$(code_of /csr)" "403"
eq "consulta NO usa herramientas (POST) -> 403" "$(postf /csr "$WORK/x" cn=a.com "${CSR_FIELDS[@]}" 2>/dev/null; true)" "403"
eq "consulta NO usa keytool -> 403" "$(code_of /keytool)" "403"

# --- revocación de sesiones
J="$JADMIN"
postp / /admin/usuarios/estado "$WORK/x" "id=$OP_ID" >/dev/null
J="$JOP"
eq "al desactivar al operador, su sesión abierta se cierra" "$(loc_of /csr)" "302 $B/login"
rm -f "$JOP"; eq "operador desactivado no puede entrar -> 401" "$(login operador1 "$OPPASS")" "401"
J="$JADMIN"
C_ID=$(php -r '$p=new PDO("sqlite:'"$DARKCERT_STORAGE"'/darkcert.sqlite"); echo $p->query("select id from users where username=\"consulta1\"")->fetchColumn();')
eq "admin restablece contraseña -> 200" "$(postp / /admin/usuarios/reset "$WORK/r.html" "id=$C_ID")" "200"
J="$JC"
eq "al restablecerla, la sesión de ese usuario se cierra" "$(loc_of /)" "302 $B/login"
J="$JADMIN"
postp / /admin/usuarios/estado "$WORK/x" "id=$OP_ID" >/dev/null
J="$JOP"; eq "operador reactivado entra de nuevo -> 302" "$(login operador1 "$OPPASS")" "302"
J="$JADMIN"
has "la bitácora web registra el cambio" "$(curl -s -b "$J" "$B/admin/bitacora")" "usuario_desactivado"
has "la bitácora registra la escalada denegada" "$(curl -s -b "$J" "$B/admin/bitacora?evento=acceso_denegado")" "acceso_denegado"

# --- cifrado en reposo
RAWDB=$(cat "$DARKCERT_STORAGE"/darkcert.sqlite* | strings)
for plain in 'Operador Uno' 'op1@ejemplo.com' '$argon2id$' '127.0.0.1' 'Consulta Uno'; do
  if grep -qF -- "$plain" <<< "$RAWDB"; then fail "la base NO tiene '$plain' en claro"; else pass "la base no tiene '$plain' en claro"; fi
done
check "llave maestra con permisos 600" bash -c "[[ \$(stat -c %a '$DARKCERT_STORAGE/keys/master.key') == 600 ]]"
check "carpeta de llaves con permisos 700" bash -c "[[ \$(stat -c %a '$DARKCERT_STORAGE/keys') == 700 ]]"
# Copiar el hash cifrado del admin a la fila del operador NO le da la contraseña del admin
php -r '$p=new PDO("sqlite:'"$DARKCERT_STORAGE"'/darkcert.sqlite"); $h=$p->query("select password_hash from users where username=\"tester\"")->fetchColumn(); $p->prepare("update users set password_hash=? where username=\"operador1\"")->execute([$h]);'
J="$WORK/cookies-swap"; rm -f "$J"
eq "hash cifrado copiado a otra fila no sirve -> 401" "$(login operador1 "$PASS")" "401"
php "$ROOT/bin/user.php" unlock operador1 >/dev/null
# Sin la llave maestra nadie entra y NO se genera otra en silencio
mv "$DARKCERT_STORAGE/keys/master.key" "$WORK/master.key.bak"
rm -f "$J"; eq "sin llave maestra el login falla (500), no se salta" "$(login tester "$PASS")" "500"
check "...y no se generó otra llave" test ! -e "$DARKCERT_STORAGE/keys/master.key"
has "...con un error claro en el log" "$(cat "$DARKCERT_STORAGE/logs/error.log")" "Falta la llave maestra"
mv "$WORK/master.key.bak" "$DARKCERT_STORAGE/keys/master.key"
rm -f "$J"; eq "al restaurar la llave todo vuelve a funcionar" "$(login tester "$PASS")" "302"
sed -i '/Falta la llave maestra/d' "$DARKCERT_STORAGE/logs/error.log"
J="$JADMIN"

echo "== 16. Primer arranque: se crea solo el usuario admin"
start2() { DARKCERT_STORAGE="$1" php -S "127.0.0.1:$2" -t "$ROOT/public" "$ROOT/public/index.php" >"$1.log" 2>&1 & echo $!; }
S2="$WORK/storage2"; S3="$WORK/storage3"; mkdir -p "$S2" "$S3"
PORT2=$((PORT + 1)); PORT3=$((PORT + 2)); B2="http://127.0.0.1:$PORT2"
SRV2=$(start2 "$S2" "$PORT2"); SRV3=$(DARKCERT_TRUSTED_PROXIES=127.0.0.1 start2 "$S3" "$PORT3")
for _ in $(seq 1 50); do curl -s -o /dev/null "$B2/login" && curl -s -o /dev/null "http://127.0.0.1:$PORT3/login" && break; sleep 0.1; done
J2="$WORK/cookies-inst"; rm -f "$J2"
LOGIN2=$(curl -s -c "$J2" -b "$J2" "$B2/login")
check "se creó el usuario admin (rol admin, contraseña temporal)" bash -c "DARKCERT_STORAGE='$S2' php '$ROOT/bin/user.php' list | grep -qE '^admin +admin +temporal'"
check "archivo con la contraseña inicial con permisos 600" bash -c "[[ \$(stat -c %a '$S2/keys/admin-inicial.txt') == 600 ]]"
has "el login avisa dónde leerla" "$LOGIN2" "admin-inicial.txt"
P2=$(sed -n 's/^Contraseña: //p' "$S2/keys/admin-inicial.txt"); P3=$(sed -n 's/^Contraseña: //p' "$S3/keys/admin-inicial.txt")
check "la contraseña es aleatoria (16 caracteres)" test "${#P2}" -eq 16
check "cada instalación tiene una contraseña distinta (no hay contraseña por defecto)" test "$P2" != "$P3"
if grep -qF -- "$P2" "$S2.log" || grep -qF -- "$P2" <<< "$LOGIN2"; then fail "la contraseña no sale en el log ni en la página"; else pass "la contraseña no sale en el log ni en la página"; fi
for weak in admin Admin123 password changeit 'P@ssw0rd$123'; do
  t=$(grep -oE 'name="_csrf" value="[0-9a-f]+"' <<< "$LOGIN2" | head -1 | sed 's/.*value="//;s/"$//')
  code=$(curl -s -c "$J2" -b "$J2" -o /dev/null -w '%{http_code}' --data-urlencode "_csrf=$t" --data-urlencode username=admin --data-urlencode "password=$weak" "$B2/login")
  [[ "$code" == 401 ]] && pass "admin/$weak no entra" || fail "admin/$weak no entra" "$code"
done
DARKCERT_STORAGE="$S2" php "$ROOT/bin/user.php" unlock admin >/dev/null
rm -f "$J2"; LOGIN2=$(curl -s -c "$J2" -b "$J2" "$B2/login"); t=$(grep -oE 'name="_csrf" value="[0-9a-f]+"' <<< "$LOGIN2" | head -1 | sed 's/.*value="//;s/"$//')
eq "admin entra con la contraseña del archivo" "$(curl -s -c "$J2" -b "$J2" -o /dev/null -w '%{http_code}' --data-urlencode "_csrf=$t" --data-urlencode username=admin --data-urlencode "password=$P2" "$B2/login")" "302"
eq "...y lo obliga a cambiarla" "$(curl -s -c "$J2" -b "$J2" -o /dev/null -w '%{http_code} %{redirect_url}' "$B2/")" "302 $B2/perfil"
t=$(curl -s -c "$J2" -b "$J2" "$B2/perfil" | grep -oE 'name="_csrf" value="[0-9a-f]+"' | head -1 | sed 's/.*value="//;s/"$//')
eq "cambia la contraseña -> 302" "$(curl -s -c "$J2" -b "$J2" -o /dev/null -w '%{http_code}' --data-urlencode "_csrf=$t" --data-urlencode "current_password=$P2" --data-urlencode new_password=Jefe-Seguro-Nuevo-2026 --data-urlencode new_password_confirmation=Jefe-Seguro-Nuevo-2026 "$B2/perfil/password")" "302"
check "el archivo con la contraseña inicial se borra" test ! -e "$S2/keys/admin-inicial.txt"
eq "ya puede usar DarkCert" "$(curl -s -c "$J2" -b "$J2" -o /dev/null -w '%{http_code}' "$B2/csr")" "200"
if grep -q 'admin-inicial' <<< "$(curl -s "$B2/login")"; then fail "el aviso desaparece del login"; else pass "el aviso desaparece del login"; fi
curl -s -o /dev/null "$B2/login"
eq "no se vuelve a crear otro admin" "$(DARKCERT_STORAGE="$S2" php "$ROOT/bin/user.php" list | grep -c '^admin ')" "1"
eq "ya no existe /instalar" "$(curl -s -o /dev/null -w '%{http_code}' "$B2/instalar")" "404"
echo "-- Proxy inverso (DARKCERT_TRUSTED_PROXIES)"
B3="http://127.0.0.1:$PORT3"
H=$(curl -s -D - -o /dev/null -H 'X-Forwarded-Proto: https' "$B/login")
if grep -qi '^set-cookie:.*; secure' <<< "$H"; then fail "sin proxy de confianza, X-Forwarded-Proto se ignora"; else pass "sin proxy de confianza, X-Forwarded-Proto se ignora"; fi
H=$(curl -s -D - -o /dev/null -H 'X-Forwarded-Proto: https' "$B3/login")
has "detrás del proxy de confianza la cookie sale Secure" "$(grep -i '^set-cookie' <<< "$H")" "; secure"
has "...y se manda HSTS" "$H" "Strict-Transport-Security"
loginx() { local base=$1 xff=$2 jar="$WORK/cj-x"; rm -f "$jar"
  local t; t=$(curl -s -c "$jar" -b "$jar" "$base/login" | grep -oE 'name="_csrf" value="[0-9a-f]+"' | head -1 | sed 's/.*value="//;s/"$//')
  curl -s -c "$jar" -b "$jar" -o /dev/null -H "X-Forwarded-For: $xff" --data-urlencode "_csrf=$t" --data-urlencode username=nadie --data-urlencode password=mala "$base/login"; }
loginx "$B3" "198.51.100.7, 127.0.0.1"
has "detrás del proxy se registra la IP real del cliente" "$(DARKCERT_STORAGE="$S3" php "$ROOT/bin/user.php" log 5)" "198.51.100.7"
loginx "$B" "203.0.113.66"
if grep -q "203.0.113.66" <<< "$(php "$ROOT/bin/user.php" log 5)"; then fail "sin proxy de confianza, X-Forwarded-For falso se ignora"; else pass "sin proxy de confianza, X-Forwarded-For falso se ignora"; fi
kill "$SRV2" "$SRV3" 2>/dev/null

echo "== 17. Idioma español / inglés"
J="$JADMIN"
eq "cambiar a inglés regresa a la misma página" "$(loc_of '/idioma?l=en&volver=/csr')" "302 $B/csr"
CSRP=$(curl -s -b "$J" "$B/csr")
has "<html lang=\"en\">" "$CSRP" '<html lang="en"'
has "la interfaz sale en inglés" "$CSRP" "Generate and download ZIP"
has "el menú sale en inglés" "$CSRP" "Requests"
code=$(postf /csr "$WORK/x" "cn=a.com; rm" "${CSR_FIELDS[@]}")
has "los errores de validación salen en inglés" "$(cat "$WORK/x")" "Invalid domain name"
has "los mensajes con números usan patrones" "$(postf /selfsigned "$WORK/x" cn=a.com key_type=rsa2048 days=99999 >/dev/null; cat "$WORK/x")" "Validity between 1 and 3650 days."
OSSL_ES_CMD='openssl req -new -key private_key.pem -out csr.pem'
has "los comandos dentro de <code> no se traducen" "$(curl -s -b "$J" "$B/openssl")" "$OSSL_ES_CMD"
has "el texto pegado a <code> sí se traduce" "$(curl -s -b "$J" "$B/csr")" "You get a ZIP with the"
for p in "${PAGES[@]}" /keytool/create '/admin/usuarios/editar?id=1'; do curl -s -b "$J" -o /dev/null "$B$p"; done
curl -s -b "$J" -o /dev/null "$B/no-existe"
SPANISH=$(sort -u "$DARKCERT_I18N_MISSES" 2>/dev/null | grep -vE '^\{|^[a-z_]+( \([0-9]+\))?$|^Español$' \
  | grep -E '[áéíóúñ¿¡]|\b(el|la|los|las|de|del|que|para|con|sin|una?|y|o|en|tu|tus|se|no|es|al|por)\b' || true)
if [[ -z "$SPANISH" ]]; then pass "ningún texto de la interfaz se queda en español"; else fail "ningún texto de la interfaz se queda en español" "$(head -5 <<< "$SPANISH" | tr '\n' '|')"; fi
eq "idioma inválido no cambia nada" "$(loc_of '/idioma?l=xx&volver=/')" "302 $B/"
has "...sigue en inglés" "$(curl -s -b "$J" "$B/")" '<html lang="en"'
for evil in '//evil.com' 'https://evil.com' '/\evil.com' '/%0d%0aSet-Cookie:x=1' 'javascript:alert(1)'; do
  eq "sin redirección abierta: volver=$evil" "$(loc_of "/idioma?l=es&volver=$(php -r 'echo rawurlencode($argv[1]);' -- "$evil")")" "302 $B/"
done
has "regresa al español" "$(curl -s -b "$J" "$B/csr")" "Generar y descargar ZIP"
has "sin cookie, un navegador en inglés ve el login en inglés" "$(curl -s -H 'Accept-Language: en-US,en;q=0.9' "$B/login")" "Welcome to DarkCert"
has "sin cookie, un navegador en español lo ve en español" "$(curl -s -H 'Accept-Language: es-MX,es;q=0.9' "$B/login")" "Bienvenido a DarkCert"
if openssl list -signature-algorithms 2>/dev/null | grep -q ML-DSA-65; then
  loc_of '/idioma?l=en&volver=/' >/dev/null
  postf /pq "$WORK/pq-en.zip" cn=pq.ejemplo.com mldsa=ML-DSA-65 days=30 "ca_name=Lab PQ CA" >/dev/null
  has "SERVER-CONFIG.txt sale en inglés" "$(unzip -p "$WORK/pq-en.zip" SERVER-CONFIG.txt)" "Quick test with OpenSSL"
  loc_of '/idioma?l=es&volver=/' >/dev/null
fi

echo "== 18. Limpieza y bitácora"
check "no quedan carpetas temporales" bash -c "[[ -z \$(ls -A '$DARKCERT_STORAGE/tmp' 2>/dev/null) ]]"
check "base de datos con permisos 600" bash -c "[[ \$(stat -c %a '$DARKCERT_STORAGE/darkcert.sqlite') == 600 ]]"
LOGS=$(DBLOG; cat "$DARKCERT_STORAGE"/logs/*.log 2>/dev/null)
has "bitácora registra CSR generadas" "$LOGS" 'csr_generada'
has "bitácora registra login fallido" "$LOGS" 'login_fallido'
RAWDB=$(cat "$DARKCERT_STORAGE"/darkcert.sqlite* 2>/dev/null | strings)
for secret in "$PASS" ClavePfx-123 ClaveJks-123 llave-secreta ClaveCa-1234 ClaveP12-123 "$OPPASS"; do
  if grep -qF -- "$secret" <<< "$LOGS$RAWDB"; then fail "contraseña '$secret' NO aparece en logs ni en la base"; else pass "contraseña '$secret' no aparece en logs ni en la base"; fi
done
if grep -qiE 'Fatal|Warning|Deprecated|Notice' "$WORK/server.log" "$DARKCERT_STORAGE/logs/php-error.log" 2>/dev/null; then
  fail "sin errores/avisos de PHP" "$(grep -hiE 'Fatal|Warning|Deprecated|Notice' "$WORK/server.log" "$DARKCERT_STORAGE/logs/php-error.log" 2>/dev/null | head -3)"
else pass "sin errores/avisos de PHP"; fi

echo "== 19. Cerrar sesión"
t=$(csrf /)
eq "logout -> /login" "$(curl -s -b "$J" -c "$J" -o /dev/null -w '%{http_code} %{redirect_url}' --data-urlencode "_csrf=$t" "$B/logout")" "302 $B/login"
eq "tras logout ya no hay acceso" "$(curl -s -b "$J" -o /dev/null -w '%{http_code}' "$B/")" "302"

echo ""
echo "Resultado: $OK pasaron, $BAD fallaron"
(( BAD == 0 ))
