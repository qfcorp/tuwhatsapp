#!/usr/bin/env bash
# Bienvenida de Tukán en WhatsApp Tukán (11 dic 2026), de punta a punta con curl (sin navegador, sin internet ni Meta): el módulo existe y va en los dos
# planes; el ADMINISTRADOR de una cuenta recién creada (también en estado «demo» y también en la app de iPhone) ve la ventana (id="tkb" y wa.me/593983662181)
# en las páginas internas; NO la ven: una cuenta de hace 45 días, un agente, el personal de Tukán (super), la cuenta de muestra de Google, el módulo
# apagado, la pantalla de entrar ni la API.
# Uso: PGPASSWORD=prueba bash tests/prueba_bienvenida.sh
# Variables: DB (base de prueba, se borra; debe contener «prueba»), DB_USER (por defecto «postgres»), DB_HOST (127.0.0.1), DB_PORT (5432).
set -u
export PGTZ=${PGTZ:-America/Guayaquil}
cd "$(dirname "$0")/.."
DB=${DB:-tuwhatsapp_bienvenida_prueba}
case "$DB" in *prueba*) ;; *) echo "La base debe llamarse *prueba*"; exit 1;; esac
DBU=${DB_USER:-postgres}; DBH=${DB_HOST:-127.0.0.1}; DBP=${DB_PORT:-5432}
export PGPASSWORD=${PGPASSWORD:-prueba} PGOPTIONS="-c client_min_messages=warning"
TMP=$(mktemp -d)
libre() { php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); $n = stream_socket_get_name($s, false); echo substr($n, strrpos($n, ":") + 1);'; }
PW=$(libre)
PIDS=()
trap 'for p in "${PIDS[@]}"; do kill "$p" 2>/dev/null; done; rm -rf "$TMP"' EXIT
sqlp() { psql -h "$DBH" -p "$DBP" -U "$DBU" -d "$DB" -tAc "$1"; }
BIEN=0; MAL=0
ok() { if eval "$1"; then BIEN=$((BIEN+1)); echo "  OK    $2"; else MAL=$((MAL+1)); echo "  FALLA $2"; fi; }

psql -h "$DBH" -p "$DBP" -U "$DBU" -d postgres -qc "DROP DATABASE IF EXISTS $DB" > /dev/null 2>&1
psql -h "$DBH" -p "$DBP" -U "$DBU" -d postgres -qc "CREATE DATABASE $DB" > /dev/null || { echo "ERROR: no se pudo crear la base $DB"; exit 1; }
psql -h "$DBH" -p "$DBP" -U "$DBU" -d "$DB" -q -v ON_ERROR_STOP=1 -f db/schema.sql > /dev/null || { echo "ERROR en schema.sql"; exit 1; }
mkdir -p "$TMP/datos" "$TMP/archivos" "$TMP/sesiones"
export TUWA_DB_HOST=$DBH TUWA_DB_PORT=$DBP TUWA_DB_NAME=$DB TUWA_DB_USER=$DBU TUWA_DB_PASS=$PGPASSWORD TUWA_DATOS=$TMP/datos TUWA_ARCHIVOS=$TMP/archivos TUWA_ENV=/no/existe TUWA_SESIONES=$TMP/sesiones

echo "== La pieza y el módulo"
ok 'php src/tukan_bienvenida.php probar | grep -q "BIENVENIDA: FUNCIONA"' "php src/tukan_bienvenida.php probar → BIENVENIDA: FUNCIONA"
ok 'php -r "require \"app/bootstrap.php\"; use TuWhatsApp\Modulos; exit(isset(Modulos::LISTA[\"bienvenida_tukan\"]) && Modulos::PRECIOS[\"bienvenida_tukan\"] == 0 && in_array(\"bienvenida_tukan\", Modulos::PLANES[\"todo\"][4]) && in_array(\"bienvenida_tukan\", Modulos::PLANES[\"todo_ia\"][4]) ? 0 : 1);"' "el módulo existe, sin precio, en los dos planes"
ok 'php -r "require \"app/bootstrap.php\"; foreach ([\"en\",\"fr\",\"pt\",\"it\"] as \$l) { \$d = include \"idiomas/\$l.php\"; if (empty(\$d[\"Bienvenida de Tukán\"])) exit(1); } exit(0);"' "el nombre del módulo está traducido (en, fr, pt, it)"

php bin/crear_usuario.php tukan@prueba.ec "Personal Tukán" "ClavePrueba2026" > /dev/null
php -r '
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
$mk("Negocio en demo", "demo", "demo@prueba.ec", "Demi Demo");
$mk("Cuenta vieja SA", "activa", "vieja@prueba.ec", "Vero Vieja");
$db->exec("UPDATE empresas SET creado = now() - interval \x2745 days\x27 WHERE nombre = \x27Cuenta vieja SA\x27");
$mk("Cuenta de Google", "demo", "google@prueba.ec", "Gaby Google");
$db->exec("UPDATE empresas SET muestra = true WHERE nombre = \x27Cuenta de Google\x27");
$mk("Sin bienvenida SA", "demo", "apagado@prueba.ec", "Apa Gado");
$db->exec("UPDATE empresas SET modulos = replace(modulos, \x27bienvenida_tukan\x27, \x27\x27) WHERE nombre = \x27Sin bienvenida SA\x27");
$db->exec("UPDATE usuarios SET clave = " . $db->quote(password_hash("ClavePrueba2026", PASSWORD_DEFAULT)) . " WHERE NOT super");
' || { echo "ERROR creando las cuentas de prueba"; exit 1; }
php -S "127.0.0.1:$PW" -t public > "$TMP/web.log" 2>&1 & PIDS+=($!)
for _ in $(seq 1 60); do curl -s -o /dev/null "http://127.0.0.1:$PW/?r=login" && break; sleep 0.1; done
W="http://127.0.0.1:$PW"

# entra como ese correo (cookies en $TMP/c_<n>) y deja la página de inicio en $TMP/pagina.html
entrar() {
    local J="$TMP/c_$1"; shift
    local correo="$1"; shift
    rm -f "$J"
    curl -s -o "$TMP/login.html" -b "$J" -c "$J" "$@" "$W/?r=login"
    local csrf; csrf=$(grep -o 'name="csrf" value="[^"]*"' "$TMP/login.html" | head -1 | sed 's/.*value="//;s/"$//')
    curl -s -L -o "$TMP/pagina.html" -b "$J" -c "$J" "$@" --data-urlencode "csrf=$csrf" --data-urlencode "correo=$correo" --data-urlencode "clave=ClavePrueba2026" "$W/?r=login"
}
ve() { grep -q 'id="tkb"' "$TMP/pagina.html" && grep -q 'wa.me/593983662181' "$TMP/pagina.html"; }
cuenta() { ve && [ "$(grep -o 'id="tkb"' "$TMP/pagina.html" | wc -l)" = 1 ]; }

echo "== Quién la ve"
entrar 1 dueno@prueba.ec
ok 'grep -q "tk-usuario" "$TMP/pagina.html" && cuenta' "el administrador de una cuenta nueva ve la ventana (una sola vez en la página, con wa.me/593983662181)"
ok 'grep -q "Peluquer" "$TMP/pagina.html" && grep -q "WhatsApp Tukán" "$TMP/pagina.html"' "la ventana dice el nombre del programa y del negocio"
curl -s -b "$TMP/c_1" "$W/?r=lineas" -o "$TMP/pagina.html"
ok 'cuenta' "también sale en las otras páginas internas"
entrar 1 dueno@prueba.ec -H "User-Agent: TukanIOS/1.0"
ok 'cuenta' "en la app de iPhone también se muestra (es soporte, no una compra)"
entrar 2 demo@prueba.ec
ok 'cuenta' "el administrador de una cuenta en estado «demo» (la recién creada) la ve"

echo "== Quién NO la ve"
entrar 3 vieja@prueba.ec
ok '! ve && grep -q "tk-usuario" "$TMP/pagina.html"' "cuenta creada hace 45 días: no"
entrar 4 agente@prueba.ec
ok '! ve && grep -q "tk-usuario" "$TMP/pagina.html"' "un agente: no"
entrar 5 tukan@prueba.ec
ok '! ve' "el personal de Tukán (super): no"
entrar 6 google@prueba.ec
ok '! ve && grep -q "tk-usuario" "$TMP/pagina.html"' "la cuenta de muestra de Google: no"
entrar 7 apagado@prueba.ec
ok '! ve && grep -q "tk-usuario" "$TMP/pagina.html"' "con el módulo apagado: no"
curl -s -o "$TMP/pagina.html" "$W/?r=login"
ok '! ve' "la pantalla de entrar: no"
curl -s -o "$TMP/pagina.html" "$W/api.php"
ok '! ve' "la API: no"

echo "== Cuentas existentes y la migración"
sqlp "UPDATE empresas SET modulos = replace(modulos, 'bienvenida_tukan', '')" > /dev/null
sqlp "DELETE FROM ajustes WHERE clave = 'migr_modulos_bienvenida_tukan'" > /dev/null
psql -h "$DBH" -p "$DBP" -U "$DBU" -d "$DB" -q -v ON_ERROR_STOP=1 -f db/schema.sql > /dev/null
ok '[ "$(sqlp "SELECT count(*) FROM empresas WHERE modulos NOT LIKE '"'"'%bienvenida_tukan%'"'"'")" = 0 ]' "schema.sql enciende el módulo en las cuentas que ya existían"
sqlp "UPDATE empresas SET modulos = replace(modulos, 'bienvenida_tukan', '') WHERE nombre = 'Sin bienvenida SA'" > /dev/null
psql -h "$DBH" -p "$DBP" -U "$DBU" -d "$DB" -q -v ON_ERROR_STOP=1 -f db/schema.sql > /dev/null
ok '[ "$(sqlp "SELECT modulos LIKE '"'"'%bienvenida_tukan%'"'"' FROM empresas WHERE nombre = '"'"'Sin bienvenida SA'"'"'")" = f ]' "correrlo otra vez no vuelve a encender lo que Tukán apagó"

echo; echo "$BIEN pruebas bien, $MAL con falla"
[ "$MAL" = 0 ]
