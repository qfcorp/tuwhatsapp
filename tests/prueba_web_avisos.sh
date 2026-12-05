#!/usr/bin/env bash
# Avisos de Tukán en WhatsApp Tukán, de punta a punta por HTTP: un Panel Tukán Central DE PRUEBA (el de ../tukan-central con Avisos, "php -S",
# sin internet) y WhatsApp Tukán conectado como dice compartido/LEEME_AVISOS.md. Comprueba: ventana y campanita para el administrador de una
# cuenta, quién NO ve nada (agente, personal de Tukán, app de iPhone, sin sesión), módulo «avisos» apagado y Panel caído.
# SOLO PRUEBAS (máquina de pruebas con PostgreSQL). Uso: bash tests/prueba_web_avisos.sh
# Variables: TUKAN_CENTRAL_DIR (por defecto ../tukan-central), PGHOST/PGPORT/PGUSER/PGPASSWORD (como tests/correr.sh), DB (base de prueba; se borra).
set -u
export TZ=${TZ:-America/Guayaquil} PGTZ=${PGTZ:-America/Guayaquil}
cd "$(dirname "$0")/.."
RAIZ=$(pwd)
CENTRAL=${TUKAN_CENTRAL_DIR:-$RAIZ/../tukan-central}
[ -f "$CENTRAL/compartido/tukan_avisos.php" ] || { echo "No encuentro tukan-central en $CENTRAL (TUKAN_CENTRAL_DIR=...)"; exit 1; }
CENTRAL=$(cd "$CENTRAL" && pwd)
diff -q "$CENTRAL/compartido/tukan_avisos.php" src/tukan_avisos.php > /dev/null || echo "AVISO: src/tukan_avisos.php no es igual a compartido/tukan_avisos.php de tukan-central"
export PGHOST="${PGHOST:-127.0.0.1}" PGPORT="${PGPORT:-5432}" PGUSER="${PGUSER:-postgres}"
DB=${DB:-tuwhatsapp_avisos_prueba}
case "$DB" in *prueba*) ;; *) echo "La base debe llamarse *prueba*"; exit 1;; esac
TMP=$(mktemp -d); mkdir -p "$TMP/tmp"
libre() { php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); $n = stream_socket_get_name($s, false); echo substr($n, strrpos($n, ":") + 1);'; }
PC=$(libre); PF=$(libre)
PIDS=()
trap 'for p in "${PIDS[@]}"; do kill "$p" 2>/dev/null; done; rm -rf "$TMP"' EXIT
esperar() { for _ in $(seq 1 60); do curl -s -o /dev/null "$1" && return 0; sleep 0.1; done; echo "No arrancó $1"; return 1; }
OK=0; FALLAS=0
check() { if [ "$2" == "$3" ]; then OK=$((OK+1)); echo "  OK    $1"; else FALLAS=$((FALLAS+1)); echo "  FALLA $1 - esperado [$2], salio [$3]"; fi; }
contiene() { if grep -q -- "$3" "$2"; then OK=$((OK+1)); echo "  OK    $1"; else FALLAS=$((FALLAS+1)); echo "  FALLA $1 - no aparece [$3]"; fi; }
no_contiene() { if grep -q -- "$3" "$2"; then FALLAS=$((FALLAS+1)); echo "  FALLA $1 - aparece [$3]"; else OK=$((OK+1)); echo "  OK    $1"; fi; }
psqlx() { psql -d "$DB" -tAq "$@"; }
sqlc() { php -r '$d=new PDO("sqlite:".$argv[1]); echo $d->query($argv[2])->fetchColumn();' "$TMP/central/central.sqlite" "$1"; }

# --- WhatsApp Tukán: base nueva; cuenta 1 (Tukán) con personal, cuenta 2 (cliente) con un administrador y un agente
dropdb --if-exists "$DB" && createdb "$DB" || { echo "No se pudo crear la base de prueba"; exit 1; }
psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || { echo "ERROR en schema.sql"; exit 1; }
export TUWA_DB_HOST="$PGHOST" TUWA_DB_PORT="$PGPORT" TUWA_DB_NAME="$DB" TUWA_DB_USER="$PGUSER" TUWA_DB_PASS="${PGPASSWORD:-}" TUWA_ARCHIVOS="$TMP/archivos" TUKAN_IA_ENV=/no/existe TUWA_SIN_SENDMAIL=1
mkdir -p "$TMP/archivos"
php bin/crear_usuario.php personal@tukan.test "Personal Tukán" "claveSegura1" > /dev/null
HASH=$(php -r 'echo password_hash("claveSegura1", PASSWORD_DEFAULT);')
psqlx -c "INSERT INTO empresas (id, nombre, estado) VALUES (2, 'Negocio de Prueba', 'activa') ON CONFLICT DO NOTHING" > /dev/null
psqlx -c "UPDATE empresas SET modulos = 'avisos' WHERE id = 2" > /dev/null
psqlx -c "INSERT INTO usuarios (correo, nombre, clave, empresa_id, rol, super, activo) VALUES ('admin@negocio.test', 'Ana Admin', '$HASH', 2, 'admin', false, true), ('agente@negocio.test', 'Beto Agente', '$HASH', 2, 'agente', false, true)" > /dev/null

# --- Panel Tukán Central de prueba
export TUKAN_CENTRAL_DATOS="$TMP/central" TUKAN_CENTRAL_ENV=/no/existe TELEGRAM_BOT_TOKEN= TUKAN_CORREO_ENV=/no/existe
TUKAN_CENTRAL_KEY=$(php -r "echo bin2hex(random_bytes(32));"); export TUKAN_CENTRAL_KEY
SECRETO=$(cd "$CENTRAL" && php "$RAIZ/tests/avisos_panel_preparar.php" tuwhatsapp) || { echo "ERROR preparando el Panel de prueba"; exit 1; }
( cd "$CENTRAL" && TUKAN_CENTRAL_URL="http://127.0.0.1:$PC" exec php -S "127.0.0.1:$PC" -t public ) > "$TMP/central.log" 2>&1 & PIDS+=($!)
CENTRAL_PID=$!
esperar "http://127.0.0.1:$PC/" || exit 1
TMPDIR="$TMP/tmp" TUKAN_CENTRAL_ID=tuwhatsapp TUKAN_CENTRAL_SECRET="$SECRETO" TUKAN_CENTRAL_URL="http://127.0.0.1:$PC" \
  php -S "127.0.0.1:$PF" -t public > "$TMP/tuwa.log" 2>&1 & PIDS+=($!)
esperar "http://127.0.0.1:$PF/?r=login" || exit 1
BASE="http://127.0.0.1:$PF"

echo "== php src/tukan_avisos.php probar"
printf 'TUKAN_CENTRAL_ID=tuwhatsapp\nTUKAN_CENTRAL_SECRET=%s\nTUKAN_CENTRAL_URL=http://127.0.0.1:%s\n' "$SECRETO" "$PC" > "$TMP/prueba.env"
( set -a; . "$TMP/prueba.env"; set +a; php src/tukan_avisos.php probar ) > "$TMP/probar.txt" 2>&1
contiene "probar: AVISOS FUNCIONAN" "$TMP/probar.txt" "AVISOS: FUNCIONAN"

get() { curl -s -L -b "$JAR" -c "$JAR" -o "$TMP/pag.html" -w "%{http_code}" "$@"; }
csrf() { grep -o 'name="csrf" value="[^"]*"' "$TMP/pag.html" | head -1 | sed 's/.*value="//;s/"$//'; }
entrar() { JAR="$TMP/c_$RANDOM$RANDOM"; get "$BASE/?r=login" > /dev/null
  curl -s -b "$JAR" -c "$JAR" -o /dev/null --data-urlencode "csrf=$(csrf)" --data-urlencode "correo=$1" --data-urlencode "clave=$2" "$BASE/?r=login"; }
anotar() { local f v x; f=$(grep -o '"f":"[0-9a-f]*"' "$TMP/pag.html" | head -1 | sed 's/"f":"//;s/"//')
  v=$(grep -o 'id="tka-ventana" data-id="[0-9]*"' "$TMP/pag.html" | grep -o '[0-9]*"$' | tr -d '"')
  [ -n "$v" ] && curl -s -b "$JAR" -H 'Content-Type: application/json' -o /dev/null --data "{\"aviso\":$v,\"tipo\":\"ventana\",\"f\":\"$f\"}" "$BASE/?r=inicio&tukan_avisos=evento"
  for x in $(grep -o 'class="tka-franja"[^>]*data-id="[0-9]*"' "$TMP/pag.html" | grep -o '[0-9]*"$' | tr -d '"'); do
    curl -s -b "$JAR" -H 'Content-Type: application/json' -o /dev/null --data "{\"aviso\":$x,\"tipo\":\"franja\",\"f\":\"$f\"}" "$BASE/?r=inicio&tukan_avisos=evento"; done; }

echo "== 1. Administrador de la cuenta 2"
entrar admin@negocio.test claveSegura1; JAR_ADMIN=$JAR
check "El inicio abre" "200" "$(get "$BASE/?r=inicio")"
contiene "Ventana al centro con la novedad" "$TMP/pag.html" 'id="tka-ventana"'
contiene "...con el título" "$TMP/pag.html" 'Novedad de prueba'
contiene "...el texto escapado (no se ejecuta HTML)" "$TMP/pag.html" '&lt;b&gt;del aviso&lt;/b&gt;'
contiene "...botón Entendido" "$TMP/pag.html" 'data-tka="cerrado">Entendido'
contiene "Campanita en la barra de arriba (.tk-usuario)" "$TMP/pag.html" 'class="tk-usuario"><!--notr--><button type="button" class="tka-campana"'
contiene "...con sin leer" "$TMP/pag.html" 'class="tka-num">'
anotar
get "$BASE/?r=inicio" > /dev/null
no_contiene "Segunda página el mismo día: sin ventana" "$TMP/pag.html" 'id="tka-ventana"'
contiene "...la campanita sigue" "$TMP/pag.html" 'class="tka-campana"'

echo "== 2. Quién NO ve avisos"
entrar agente@negocio.test claveSegura1
check "Agente: abre" "200" "$(get "$BASE/?r=inicio")"
no_contiene "...no ve avisos" "$TMP/pag.html" 'tka-'
check "...ni puede anotar eventos (403)" "403" "$(curl -s -b "$JAR" -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' --data '{"aviso":1,"tipo":"clic","f":"00"}' "$BASE/?r=inicio&tukan_avisos=evento")"
entrar personal@tukan.test claveSegura1
check "Personal de Tukán (super): abre" "200" "$(get "$BASE/?r=inicio")"
no_contiene "...no ve avisos" "$TMP/pag.html" 'tka-'
JAR=$TMP/sin_sesion
check "Sin sesión: abre el ingreso" "200" "$(get "$BASE/?r=login")"
no_contiene "...sin avisos" "$TMP/pag.html" 'tka-'
JAR=$JAR_ADMIN
get "$BASE/?r=inicio" -b "canal=ios" > /dev/null
no_contiene "App de iPhone (Apple 3.1.1): el administrador no ve nada" "$TMP/pag.html" 'tka-'
get "$BASE/?r=inicio" > /dev/null
F=$(grep -o '"f":"[0-9a-f]*"' "$TMP/pag.html" | head -1 | sed 's/"f":"//;s/"//')
check "Clic del administrador con su clave: 200" "200" "$(curl -s -b "$JAR_ADMIN" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' --data "{\"aviso\":1,\"tipo\":\"clic\",\"f\":\"$F\"}" "$BASE/?r=inicio&tukan_avisos=evento")"
check "Clave equivocada: 403" "403" "$(curl -s -b "$JAR_ADMIN" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' --data '{"aviso":1,"tipo":"clic","f":"00"}' "$BASE/?r=inicio&tukan_avisos=evento")"
check "El Panel recibió el clic (cliente = id de la cuenta)" "2" "$(sqlc 'SELECT cliente_ref FROM avisos_eventos WHERE tipo="clic" AND aviso_id=1')"
check "El Panel no rechazó ningún pedido (firma buena)" "0" "$(sqlc 'SELECT count(*) FROM auditoria WHERE accion="avisos_rechazado"')"

echo "== 3. Módulo «avisos» apagado para la cuenta"
psqlx -c "UPDATE empresas SET modulos = '' WHERE id = 2" > /dev/null
check "El inicio abre" "200" "$(get "$BASE/?r=inicio")"
no_contiene "Módulo apagado: ni ventana ni campanita" "$TMP/pag.html" 'tka-'
psqlx -c "UPDATE empresas SET modulos = 'avisos' WHERE id = 2" > /dev/null

echo "== 4. El Panel no contesta: la página abre igual y rápido"
kill "$CENTRAL_PID" 2>/dev/null; sleep 0.3
rm -rf "$TMP"/tmp/tukan-avisos-*
INI=$(date +%s%N)
check "Sin Panel y sin copia: abre" "200" "$(get "$BASE/?r=inicio")"
MS=$(( ($(date +%s%N) - INI) / 1000000 ))
check "...en menos de 4 s" "1" "$([ "$MS" -lt 4000 ] && echo 1 || echo 0)"
contiene "...con el contenido normal" "$TMP/pag.html" 'tk-contenido'
no_contiene "...sin ventana" "$TMP/pag.html" 'id="tka-ventana"'

echo
if grep -qiE "fatal|warning|deprecated|notice" "$TMP/tuwa.log"; then echo "AVISOS DE PHP:"; grep -hiE "fatal|warning|deprecated|notice" "$TMP/tuwa.log" | sort | uniq -c | head; FALLAS=$((FALLAS+1)); else echo "Sin avisos de PHP."; fi
echo "----------------------------------------"
echo "Avisos de Tukán (WhatsApp Tukán) - correctas: $OK  ·  Fallas: $FALLAS"
[ "$FALLAS" -eq 0 ]
