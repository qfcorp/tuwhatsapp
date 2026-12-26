#!/usr/bin/env bash
# Corre todas las pruebas con Meta simulado. Necesita PostgreSQL.
# Variables: PGHOST (127.0.0.1) PGPORT (5432) PGUSER (postgres) PGPASSWORD, SIM_PUERTO (8097), WEB_PUERTO (8096), PLUX_PUERTO (8098), PANEL_PUERTO (8095), SMTP_PUERTO (8099), TG_PUERTO (8094), FCM_PUERTO (8093)
set -u
cd "$(dirname "$0")/.."
export PGHOST="${PGHOST:-127.0.0.1}" PGPORT="${PGPORT:-5432}" PGUSER="${PGUSER:-postgres}"
DB="${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}"   # en paralelo con otras pruebas: TUWA_DB_PRUEBA=otra_base
export TUWA_DB_PRUEBA="$DB"
export PGTZ="${PGTZ:-America/Guayaquil}"   # fechas de la base = las del programa (si no, de noche fallan las pruebas que comparan fechas)
SIM_PUERTO="${SIM_PUERTO:-8097}"
WEB_PUERTO="${WEB_PUERTO:-8096}"
PLUX_PUERTO="${PLUX_PUERTO:-8098}"
PANEL_PUERTO="${PANEL_PUERTO:-8095}"
SMTP_PUERTO="${SMTP_PUERTO:-8099}"
TG_PUERTO="${TG_PUERTO:-8094}"
FCM_PUERTO="${FCM_PUERTO:-8093}"
SOP_PUERTO="${SOP_PUERTO:-8092}"
WEBF_PUERTO="${WEBF_PUERTO:-8091}"
STT_PUERTO="${STT_PUERTO:-8090}"
export SIM_LOG="$(mktemp)"
export SIM_URL="http://127.0.0.1:$SIM_PUERTO"
export TUWA_ARCHIVOS="$(mktemp -d)"
export TUKAN_IA_ENV=/no/existe   # nunca usar la clave real del servidor en las pruebas
export TUWA_SIN_SENDMAIL=1        # las pruebas nunca usan el sendmail de la maquina (los correos van al SMTP falso)

dropdb --if-exists "$DB" && createdb "$DB" || { echo "No se pudo crear la base de prueba"; exit 1; }
psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null 2>&1 || { echo "schema.sql no se puede correr dos veces"; exit 1; }

php -S "127.0.0.1:$SIM_PUERTO" tests/meta_simulado.php > /dev/null 2>&1 &
SIM=$!
# Plux FALSO (nunca se llama a Plux de verdad): llaves RSA de prueba hechas aquí mismo
PLUX_DIR="$(mktemp -d)"
openssl genrsa -out "$PLUX_DIR/privada.pem" 2048 2>/dev/null && openssl rsa -in "$PLUX_DIR/privada.pem" -pubout -out "$PLUX_DIR/publica.pem" 2>/dev/null || { echo "No se pudieron hacer las llaves de prueba de Plux"; exit 1; }
export PLUX_PUB="$PLUX_DIR/publica.pem" PLUX_LOG="$PLUX_DIR/plux.log" PLUX_URL="http://127.0.0.1:$PLUX_PUERTO"
FALSO_LOG="$PLUX_LOG" FALSO_ID_CLIENTE=cliente_plux_prueba FALSO_CLAVE=clave_plux_prueba FALSO_LLAVE_PRIVADA="$PLUX_DIR/privada.pem" \
  FALSO_ESTABLECIMIENTO=EST-123 FALSO_BASE="$PLUX_URL" php -S "127.0.0.1:$PLUX_PUERTO" tests/plux_falso.php > /dev/null 2>&1 &
PLUXF=$!
# Panel Tukán Central SIMULADO (pagar el plan con tarjeta desde Mi cuenta): empieza con el pago con tarjeta APAGADO, como hoy
export PANEL_ESTADO="$PLUX_DIR/panel.json" PANEL_LOG="$PLUX_DIR/panel.log" PANEL_SECRETO="$(printf 'a1%.0s' $(seq 32))" PANEL_BASE="http://127.0.0.1:$PANEL_PUERTO"
: > "$PANEL_LOG"
php -S "127.0.0.1:$PANEL_PUERTO" tests/panel_simulado.php > /dev/null 2>&1 &
PANELF=$!
# Servidor de correo FALSO (respaldo por correo de los avisos): nunca manda nada de verdad
export SMTP_LOG="$PLUX_DIR/correos.log" SMTP_PUERTO
: > "$SMTP_LOG"
php tests/smtp_falso.php "$SMTP_PUERTO" > /dev/null 2>&1 &
SMTPF=$!
# Telegram SIMULADO (avisos por Telegram): nunca se habla con Telegram de verdad
export TG_LOG="$PLUX_DIR/telegram.log" TG_URL="http://127.0.0.1:$TG_PUERTO"
: > "$TG_LOG"
php -S "127.0.0.1:$TG_PUERTO" tests/telegram_simulado.php > /dev/null 2>&1 &
TGF=$!
# Firebase (avisos nativos de la app) y OAuth de Google SIMULADOS: cuenta de servicio de prueba hecha aquí mismo
openssl genrsa -out "$PLUX_DIR/fcm_privada.pem" 2048 2>/dev/null && openssl rsa -in "$PLUX_DIR/fcm_privada.pem" -pubout -out "$PLUX_DIR/fcm_publica.pem" 2>/dev/null || { echo "No se pudieron hacer las llaves de prueba de Firebase"; exit 1; }
export FCM_LOG="$PLUX_DIR/fcm.log" FCM_URL="http://127.0.0.1:$FCM_PUERTO" FCM_SIM_PUBLICA="$PLUX_DIR/fcm_publica.pem" FCM_SIM_PRIVADA="$PLUX_DIR/fcm_privada.pem" FCM_SIM_CORREO="tukan-avisos@tukan-mensajes-prueba.iam.gserviceaccount.com"
: > "$FCM_LOG"
php -S "127.0.0.1:$FCM_PUERTO" tests/fcm_simulado.php > /dev/null 2>&1 &
FCMF=$!
# Panel Tukán Central SIMULADO solo para el bot de soporte (soporte_api.php): revisa el token como el de verdad
export SOP_LOG="$PLUX_DIR/soporte.log" SOP_URL="http://127.0.0.1:$SOP_PUERTO" SOP_SECRETO="$(printf 'c3%.0s' $(seq 32))"
: > "$SOP_LOG"
php -S "127.0.0.1:$SOP_PUERTO" tests/soporte_simulado.php > /dev/null 2>&1 &
SOPF=$!
# Servidor web FALSO (paso «Llamar a una dirección web») y servicio de transcripción FALSO (módulo D)
export WEBF_LOG="$PLUX_DIR/webf.log" WEBF_URL="http://127.0.0.1:$WEBF_PUERTO"
: > "$WEBF_LOG"
PHP_CLI_SERVER_WORKERS=4 php -S "127.0.0.1:$WEBF_PUERTO" tests/web_falso.php > /dev/null 2>&1 &
WEBFF=$!
export STT_LOG="$PLUX_DIR/stt.log" STT_URL="http://127.0.0.1:$STT_PUERTO/v1" STT_CLAVE=clave_stt_prueba
: > "$STT_LOG"
php -S "127.0.0.1:$STT_PUERTO" tests/stt_simulado.php > /dev/null 2>&1 &
STTF=$!
trap 'kill $WEBFF $STTF $SIM $PLUXF $PANELF $SMTPF $TGF $FCMF $SOPF ${WEB:-} 2>/dev/null; rm -rf "$TUWA_ARCHIVOS" "$PLUX_DIR"' EXIT
sleep 0.5

export TUWA_DB_HOST="$PGHOST" TUWA_DB_PORT="$PGPORT" TUWA_DB_NAME="$DB" TUWA_DB_USER="$PGUSER" TUWA_DB_PASS="${PGPASSWORD:-}"
echo "######## Idiomas"
php -d display_errors=1 -d error_reporting=-1 tests/prueba_idiomas.php || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_idiomas_api.php || exit 1
echo "######## Idioma del cliente (detección y traducciones)"
php -d display_errors=1 -d error_reporting=-1 tests/prueba_idioma_cliente.php || exit 1

echo "######## Lógica"
php -d display_errors=1 -d error_reporting=-1 tests/prueba_logica.php || exit 1

echo "######## Chatbots de ventas de Tukan (5 idiomas)"
php -d display_errors=1 -d error_reporting=-1 tests/prueba_chatbots_tukan.php || exit 1
echo "######## Bot de experiencias y 3D (negocios nuevos, Meta simulado)"
php -d display_errors=1 -d error_reporting=-1 tests/prueba_chatbots_experiencias.php || exit 1
echo "######## Bot de ayuda del internet de los conciertos (Meta, Firebase y portal simulados)"
php -d display_errors=1 -d error_reporting=-1 tests/prueba_chatbot_internet.php || exit 1

echo "######## Factura electrónica con TuFactura (simulado)"
php -d display_errors=1 -d error_reporting=-1 tests/prueba_tufactura.php || exit 1

echo "######## Diagnóstico de entregas (Meta, Telegram y Push simulados)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_diagnostico.php || exit 1
echo "######## Avisos a otros sistemas (webhooks salientes, receptor falso)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
EV_PUERTO="${EV_PUERTO:-8089}" php -d display_errors=1 -d error_reporting=-1 tests/prueba_eventos.php || exit 1
echo "######## Pasos avanzados de chatbots (web e IA, simulados)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_pasos_avanzados.php || exit 1

echo "######## Transcripción de audios (servicio simulado)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_transcripcion.php || exit 1

echo "######## Panel Tukán Central v2"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_central_v2.php || exit 1

echo "######## Bot de soporte Tukán (Panel de mentira)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_soporte.php || exit 1

echo "######## Súper usuario en el login (Panel Tukán de mentira)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_super_login.php || exit 1

echo "######## API v2 y claves por empresa (módulo B)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_api_v2.php || exit 1

echo "######## Servidor MCP (módulo B)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_mcp.php || exit 1
echo "######## Formularios de WhatsApp (Flows, Meta simulado)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_formularios.php || exit 1
# (6 dic 2026, voz) «Dímelo por voz»: órdenes del dueño con Meta, IA y transcripción simulados
echo "######## Dímelo por voz (Meta, IA y transcripción simulados)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_voz.php || exit 1

echo "######## Reseñas de Google (Meta e IA simulados) (6 dic 2026, resenas)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_resenas.php || exit 1

echo "######## Contenido para redes (IA, Meta y servidor de imágenes simulados)"   # (6 dic 2026, redes)
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_redes.php || exit 1
echo "######## Equipo de marketing (páginas, semana automática, reglas de ventas y órdenes cortas; IA y Meta simulados)"   # (6 dic 2026)
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_equipo_marketing.php || exit 1
echo "######## Carrusel en redes (varias imágenes; Meta y servidor de imágenes simulados)"   # (19 dic 2026)
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_redes_carrusel.php || exit 1

echo "######## Recarga de IA (Panel Tukán Central simulado) (6 dic 2026, recarga_ia)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
php -d display_errors=1 -d error_reporting=-1 tests/prueba_recarga_ia.php || exit 1

echo "######## Achicar enlaces (acortador YOURLS falso y Meta simulado) (11 dic 2026)"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
YF_PUERTO="${YF_PUERTO:-8088}"
export YF_URL="http://127.0.0.1:$YF_PUERTO" YF_TOKEN=tokendeprueba0123456789 YF_DATOS="$PLUX_DIR/yourls.json" YF_CAIDO="$PLUX_DIR/yourls_caido"
php -S "127.0.0.1:$YF_PUERTO" tests/yourls_falso.php > /dev/null 2>&1 &
YFF=$!
sleep 0.5
php -d display_errors=1 -d error_reporting=-1 tests/prueba_acortador.php || { kill $YFF 2>/dev/null; exit 1; }
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || { kill $YFF 2>/dev/null; exit 1; }
ENVA="$(mktemp)"
printf 'TUWA_LLAVE=%s\nMETA_GRAPH_URL=%s\nMETA_APP_SECRET=secreto_de_prueba\nMETA_VERIFY_TOKEN=verifica123\nTUWA_URL=https://whatsapp.ejemplo.com\nTUWA_ACORTADOR_URL=%s\nTUWA_ACORTADOR_TOKEN=%s\n' \
  "$(printf 'ab%.0s' $(seq 32))" "$SIM_URL" "$YF_URL" "$YF_TOKEN" > "$ENVA"
WEBA_PUERTO="${WEBA_PUERTO:-8087}"
TUWA_ENV="$ENVA" php -d display_errors=0 -d log_errors=1 -d error_log="$ENVA.log" -S "127.0.0.1:$WEBA_PUERTO" -t public > /dev/null 2>&1 &
WEBA=$!
sleep 0.7
TUWA_ENV="$ENVA" WEB_URL="http://127.0.0.1:$WEBA_PUERTO" bash tests/prueba_web_acortador.sh; RA=$?
kill $WEBA $YFF 2>/dev/null
if [ -s "$ENVA.log" ]; then echo "Avisos de PHP (acortador):"; cat "$ENVA.log"; RA=1; fi
rm -f "$ENVA" "$ENVA.log"
[ "$RA" = 0 ] || exit 1

echo "######## Pantallas"
dropdb "$DB" && createdb "$DB" && psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null || exit 1
export WEB_URL="http://127.0.0.1:$WEB_PUERTO"
ENVF="$(mktemp)"
cat > "$ENVF" <<EOF
TUWA_LLAVE=$(printf 'ab%.0s' $(seq 32))
META_GRAPH_URL=$SIM_URL
META_APP_SECRET=secreto_de_prueba
META_VERIFY_TOKEN=verifica123
TUWA_API_TOKEN=api_token_de_prueba_0123456789abcdef
TUWA_URL=https://whatsapp.ejemplo.com
META_APP_ID=2592670637899782
META_ES_CONFIG_ID=1112223334445
TUKAN_CENTRAL_ID=tuwhatsapp
TUKAN_CENTRAL_SECRET=$(printf 'a1%.0s' $(seq 32))
TUKAN_CENTRAL_URL=$PANEL_BASE
TUKAN_IA_CLAVE=sk-ant-prueba-buena-0123456789
TUKAN_IA_URL=$SIM_URL
TUKAN_IA_ESPERA_MS=0
TUWA_PUSH_PRUEBA=$SIM_URL/push/
PAYPHONE_URL=$SIM_URL
PLUX_API_BASE=$PLUX_URL/intv1/
TUWA_TELEGRAM_TOKEN=123456:tokenDePruebaDelBotTukanMensajes0123456789
TUWA_TELEGRAM_SECRETO=secreto_telegram_de_prueba_0123456789
TUWA_TELEGRAM_BOT=TukanMensajesBot
TUWA_TELEGRAM_API_URL=$TG_URL
TUWA_FCM_URL=$FCM_URL
EOF
TUWA_ENV="$ENVF" php -d display_errors=0 -d log_errors=1 -d error_log="$ENVF.log" -S "127.0.0.1:$WEB_PUERTO" -t public > /dev/null 2>&1 &
WEB=$!
sleep 0.7
TUWA_ENV="$ENVF" bash tests/prueba_web.sh
R=$?
# Actualizar sobre una base CON datos (como en el servidor): schema.sql tiene que correr sin errores
if psql -q -v ON_ERROR_STOP=1 -d "$DB" -f db/schema.sql > /dev/null 2>"$ENVF.schema"; then echo "schema.sql sobre una base con datos: bien"; else echo "FALLA: schema.sql sobre una base con datos"; cat "$ENVF.schema"; R=1; fi
echo "######## App de Android (Google Play)"
TUWA_ENV="$ENVF" bash tests/prueba_app_android.sh || R=1
echo "######## App de iPhone (sin precios ni pagos, regla de Apple)"
TUWA_ENV="$ENVF" bash tests/prueba_app_iphone.sh || R=1
cp "$ENVF.log" /tmp/tuwa_err.log 2>/dev/null
if [ -s "$ENVF.log" ]; then echo "Avisos de PHP:"; cat "$ENVF.log"; R=1; fi
exit $R
