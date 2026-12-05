#!/usr/bin/env bash
# Avisos de Tukán en WhatsApp Tukán, de punta a punta con un navegador de verdad (Chromium con Playwright) y un Panel Tukán Central DE PRUEBA
# (el de ../tukan-central, con "php -S"; sin internet ni Meta). Comprueba: la ventana al entrar (una por día), la campanita, la franja, el urgente,
# quién NO los ve (agente, súper de Tukán, demo, cuenta de muestra, app de iPhone, sin sesión), el módulo apagado por cliente, que la API y el MCP
# no cambien y el Panel caído.
# Uso: PGPASSWORD=prueba bash tests/prueba_web_avisos.sh [carpeta de capturas]
# Variables: TUKAN_CENTRAL_DIR (carpeta de tukan-central, por defecto ../tukan-central), DB (base de prueba, se borra; debe contener «prueba»),
# DB_USER (usuario de PostgreSQL que puede crear bases; por defecto «postgres»), DB_PORT (por defecto 5432).
set -u
export PGTZ=${PGTZ:-America/Guayaquil}
cd "$(dirname "$0")/.."
RAIZ=$(pwd)
CENTRAL=${TUKAN_CENTRAL_DIR:-$RAIZ/../tukan-central}
[ -f "$CENTRAL/compartido/tukan_avisos.php" ] || { echo "No encuentro tukan-central en $CENTRAL (TUKAN_CENTRAL_DIR=...)"; exit 1; }
CENTRAL=$(cd "$CENTRAL" && pwd)
DB=${DB:-tuwhatsapp_avisos_prueba}
case "$DB" in *prueba*) ;; *) echo "La base debe llamarse *prueba*"; exit 1;; esac
DBU=${DB_USER:-postgres}; DBP=${DB_PORT:-5432}
export PGPASSWORD=${PGPASSWORD:-prueba}
TMP=$(mktemp -d)
CAPTURAS="${1:-$TMP/capturas}"; mkdir -p "$CAPTURAS"
libre() { php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); $n = stream_socket_get_name($s, false); echo substr($n, strrpos($n, ":") + 1);'; }
PC=$(libre); PW=$(libre)
PIDS=()
trap 'for p in "${PIDS[@]}"; do kill "$p" 2>/dev/null; done; rm -rf "$TMP"' EXIT
esperar() { for _ in $(seq 1 60); do curl -s -o /dev/null "$1" && return 0; sleep 0.1; done; echo "No arrancó $1"; return 1; }

# --- WhatsApp Tukán: base nueva y cuentas (la clave de todos es «ClavePrueba2026»)
psql -h 127.0.0.1 -p "$DBP" -U "$DBU" -d postgres -qc "DROP DATABASE IF EXISTS $DB" > /dev/null 2>&1
psql -h 127.0.0.1 -p "$DBP" -U "$DBU" -d postgres -qc "CREATE DATABASE $DB" > /dev/null || { echo "ERROR: no se pudo crear la base $DB"; exit 1; }
psql -h 127.0.0.1 -p "$DBP" -U "$DBU" -d "$DB" -q -v ON_ERROR_STOP=1 -f db/schema.sql > /dev/null || { echo "ERROR en schema.sql"; exit 1; }
mkdir -p "$TMP/datos" "$TMP/archivos"
ENTORNO="TUWA_DB_HOST=127.0.0.1 TUWA_DB_PORT=$DBP TUWA_DB_NAME=$DB TUWA_DB_USER=$DBU TUWA_DB_PASS=$PGPASSWORD TUWA_DATOS=$TMP/datos TUWA_ARCHIVOS=$TMP/archivos TUWA_ENV=/no/existe TUWA_SESIONES=$TMP/sesiones"
mkdir -p "$TMP/sesiones"
env $ENTORNO php bin/crear_usuario.php tukan@prueba.ec "Personal Tukán" "ClavePrueba2026" > /dev/null
env $ENTORNO php -r '
require "app/bootstrap.php";
$db = db();
$mk = function (string $nombre, string $estado, string $correo, string $nombreAdmin) use ($db) {
    $r = \TuWhatsApp\Empresas::crear($db, ["nombre" => $nombre, "estado" => $estado, "vence" => date("Y-m-d", strtotime("+30 days")), "admin_correo" => $correo, "admin_nombre" => $nombreAdmin, "max_usuarios" => 10]);
    \TuWhatsApp\Modulos::aplicarPlan($db, (int) $r["empresa_id"], "todo");
    $db->prepare("UPDATE empresas SET terminos_version = ? WHERE id = ?")->execute([\TuWhatsApp\Terminos::VERSION, $r["empresa_id"]]);
    return (int) $r["empresa_id"];
};
$a = $mk("Peluquería Ana", "activa", "dueno@prueba.ec", "Dora Dueña");
\TuWhatsApp\Empresas::agregarUsuario($db, $a, "agente@prueba.ec", "Agus Agente", "agente");
\TuWhatsApp\Empresas::agregarUsuario($db, $a, "otro@prueba.ec", "Otto Otro", "admin");
$mk("Negocio en demo", "demo", "demo@prueba.ec", "Demi Demo");
$mk("Cuenta de Google", "activa", "google@prueba.ec", "Gaby Google");
$db->exec("UPDATE empresas SET muestra = true WHERE nombre = \x27Cuenta de Google\x27");
$mk("Sin avisos SA", "activa", "apagado@prueba.ec", "Apa Gado");
$db->exec("UPDATE usuarios SET clave = " . $db->quote(password_hash("ClavePrueba2026", PASSWORD_DEFAULT)) . " WHERE NOT super");
$db->exec("UPDATE empresas SET modulos = replace(modulos, \x27avisos_tukan\x27, \x27\x27) WHERE nombre = \x27Sin avisos SA\x27");
' || { echo "ERROR creando las cuentas de prueba"; exit 1; }
EMP_ANA=$(psql -h 127.0.0.1 -p "$DBP" -U "$DBU" -d "$DB" -tAc "SELECT id FROM empresas WHERE nombre = 'Peluquería Ana'")
REFS=$EMP_ANA,$(psql -h 127.0.0.1 -p "$DBP" -U "$DBU" -d "$DB" -tAc "SELECT string_agg(id::text, ',' ORDER BY id) FROM empresas WHERE id NOT IN (1, $EMP_ANA)")

# --- Panel Tukán Central de prueba: programa «tuwhatsapp», cliente = id de la empresa de Ana, plan «todo»
export TUKAN_CENTRAL_DATOS="$TMP/central" TUKAN_CENTRAL_ENV=/no/existe TELEGRAM_BOT_TOKEN=
TUKAN_CENTRAL_KEY=$(php -r "echo bin2hex(random_bytes(32));"); export TUKAN_CENTRAL_KEY
( cd "$CENTRAL" && php tests/avisos_preparar_central.php tuwhatsapp "$REFS" todo ) > "$TMP/central.txt" || { echo "ERROR preparando el Panel de prueba"; cat "$TMP/central.txt"; exit 1; }
SECRETO=$(sed -n 1p "$TMP/central.txt")
( cd "$CENTRAL" && TUKAN_CENTRAL_URL="http://127.0.0.1:$PC" exec php -S "127.0.0.1:$PC" -t public ) > "$TMP/central.log" 2>&1 & PIDS+=($!)
CENTRAL_PID=$!
esperar "http://127.0.0.1:$PC/" || exit 1

# --- WhatsApp Tukán con el conector al Panel de prueba
env $ENTORNO TUKAN_CENTRAL_ID=tuwhatsapp TUKAN_CENTRAL_SECRET="$SECRETO" TUKAN_CENTRAL_URL="http://127.0.0.1:$PC" \
  php -S "127.0.0.1:$PW" -t public > "$TMP/tuwhatsapp.log" 2>&1 & PIDS+=($!)
esperar "http://127.0.0.1:$PW/?r=login" || exit 1

echo "== php src/tukan_avisos.php probar"
printf 'TUKAN_CENTRAL_ID=tuwhatsapp\nTUKAN_CENTRAL_SECRET=%s\nTUKAN_CENTRAL_URL=http://127.0.0.1:%s\n' "$SECRETO" "$PC" > "$TMP/prueba.env"
php src/tukan_avisos.php probar "$TMP/prueba.env" "$EMP_ANA" | tail -4

BASE="http://127.0.0.1:$PW" PC="http://127.0.0.1:$PC" DB="$DB" DBU="$DBU" DBP="$DBP" AVISOS_DIR="$TMP/datos/avisos" SALIDA="$CAPTURAS" CENTRAL_DB="$TMP/central/central.sqlite" CENTRAL_PID="$CENTRAL_PID" EMP_ANA="$EMP_ANA" \
  python3 tests/prueba_web_avisos.py
RES=$?
if grep -qiE "fatal|warning|deprecated|notice" "$TMP/tuwhatsapp.log"; then echo "AVISOS DE PHP:"; grep -hiE "fatal|warning|deprecated|notice" "$TMP/tuwhatsapp.log" | sort | uniq -c | head; RES=1; else echo "Sin avisos de PHP."; fi
[ $RES -ne 0 ] && { echo "--- tuwhatsapp.log"; tail -15 "$TMP/tuwhatsapp.log"; echo "--- central.log"; tail -10 "$TMP/central.log"; }
exit $RES
