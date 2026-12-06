#!/usr/bin/env bash
# Instalador de WhatsApp Tukán (Ubuntu con PHP, PostgreSQL, nginx y túnel de Cloudflare).
# Uso (como el usuario normal, NO como root), una sola línea:
#   curl -fsSL https://raw.githubusercontent.com/qfcorp/tuwhatsapp/main/deploy/instalar.sh -o /tmp/instalar_tuwhatsapp.sh && bash /tmp/instalar_tuwhatsapp.sh
# Se puede correr las veces que quieras: actualiza el programa y NUNCA borra mensajes ni la configuración.
# Los mensajes van sin tildes a proposito (se leen bien por SSH desde el celular).
set -u

APP="${APP:-/var/www/tuwhatsapp}"
DOMINIO="${DOMINIO:-whatsapp.tukanec.com}"
REPO="${REPO:-https://github.com/qfcorp/tuwhatsapp.git}"
YO="$(id -un)"
cd /tmp

if [ "$(id -u)" = "0" ]; then
  echo "ERROR: no lo corras como root ni con sudo. Pega la linea tal cual (el script pide sudo cuando lo necesita)."; exit 1
fi

# Version de PHP: la que ya usa el servidor (TuSalon usa 8.5); si no hay, 8.3
if [ -z "${PHPV:-}" ]; then
  PHPV="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || true)"
  [ -n "$PHPV" ] || PHPV=8.3
fi

echo "== 1. Programas (PHP $PHPV, PostgreSQL, nginx)"
sudo apt-get install -y "php$PHPV-fpm" "php$PHPV-pgsql" "php$PHPV-curl" "php$PHPV-mbstring" "php$PHPV-gd" postgresql nginx git curl openssl ffmpeg < /dev/null > /dev/null \
  && echo "   listo" || echo "   AVISO: no se pudieron instalar algunos programas (revisa el mensaje de arriba)"

echo "== 2. Bajar o actualizar el programa"
if [ -d "$APP/.git" ]; then
  sudo chown -R "$YO":www-data "$APP"
  git -C "$APP" pull -q && echo "   actualizado"
else
  sudo git clone -q "$REPO" "$APP" && echo "   bajado"
fi
sudo mkdir -p "$APP/config" "$APP/archivos" "$APP/datos/avisos"
sudo chown -R "$YO":www-data "$APP"
sudo chmod 2770 "$APP/datos" "$APP/datos/avisos"   # Avisos de Tukan: copia de los avisos y cola de eventos (la escribe www-data)
sudo chmod 2770 "$APP/archivos"   # fotos y audios de los chats: los escribe el programa (www-data)
# Las carpetas de cada cuenta las crea el programa; el chown -R de arriba las deja de qf, asi que www-data
# tiene que poder seguir escribiendo por el grupo (si no: "No se pudo crear la carpeta de archivos" al adjuntar)
sudo find "$APP/archivos" -type d -exec chmod 2770 {} +
sudo find "$APP/archivos" -type f -exec chmod 660 {} +

echo "== 2b. Sesiones en carpeta propia (la app no vuelve a pedir entrar a cada rato)"
# Ubuntu borra las sesiones de /var/lib/php/sessions a los 24 minutos; las de WhatsApp Tukan viven aqui 30 dias
sudo mkdir -p /var/lib/tuwhatsapp/sesiones && sudo chown www-data:www-data /var/lib/tuwhatsapp/sesiones && sudo chmod 700 /var/lib/tuwhatsapp/sesiones \
  && echo "   listo" || echo "   AVISO: no se pudo crear /var/lib/tuwhatsapp/sesiones"
LINEA_SES="17 4 * * * find /var/lib/tuwhatsapp/sesiones -type f -name 'sess_*' -mtime +30 -delete"
(sudo crontab -l 2>/dev/null | grep -v "tuwhatsapp/sesiones"; echo "$LINEA_SES") | sudo crontab - && echo "   limpieza diaria de sesiones viejas: lista"

echo "== 3. Base de datos"
ENVF="$APP/config/.env"
viejo() { [ -f "$ENVF" ] && grep -E "^$1=" "$ENVF" | head -1 | cut -d= -f2- || true; }
CLAVE="$(viejo TUWA_DB_PASS)"
[ -n "$CLAVE" ] || CLAVE="$(openssl rand -hex 16)"
sudo -u postgres psql -qc "CREATE ROLE tuwhatsapp LOGIN" < /dev/null 2>/dev/null
sudo -u postgres psql -qc "ALTER ROLE tuwhatsapp LOGIN PASSWORD '$CLAVE'" < /dev/null
if [ "$(sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='tuwhatsapp'" < /dev/null)" != "1" ]; then
  sudo -u postgres createdb -O tuwhatsapp tuwhatsapp < /dev/null && echo "   base creada"
fi
PGPASSWORD="$CLAVE" psql -h 127.0.0.1 -U tuwhatsapp -d tuwhatsapp -q -v ON_ERROR_STOP=1 -f "$APP/db/schema.sql" < /dev/null 2>/dev/null \
  && echo "   tablas listas (no se borra nada)" || echo "   ERROR al preparar las tablas"

echo "== 4. Configuracion (config/.env)"
LLAVE="$(viejo TUWA_LLAVE)";        [ -n "$LLAVE" ]  || LLAVE="$(openssl rand -hex 32)"
VERIFY="$(viejo META_VERIFY_TOKEN)"; [ -n "$VERIFY" ] || VERIFY="tukan$(openssl rand -hex 12)"
API="$(viejo TUWA_API_TOKEN)";       [ -n "$API" ]    || API="$(openssl rand -hex 24)"
EXTRA=""
[ -f "$ENVF" ] && EXTRA="$(grep -E '^(TUKAN_CENTRAL_ID|TUKAN_CENTRAL_SECRET|TUKAN_CENTRAL_URL|TUKAN_SOLO_CENTRAL|SOPORTE_ACTIVO|META_APP_SECRET|TUWA_STT_CLAVE|TUWA_STT_URL|TUWA_STT_MODELO|TUWA_STT_TOPE_MIN|TUWA_WEB_ESPERA|META_APP_ID|META_ES_CONFIG_ID|META_GRAPH_VERSION|META_GRAPH_URL|TELEGRAM_BOT_TOKEN|TELEGRAM_CHAT_ID|TUWA_GOOGLE_PLAY_COBRO|SMTP_HOST|SMTP_PORT|SMTP_USUARIO|SMTP_CLAVE|SMTP_DE|SMTP_DE_NOMBRE|SMTP_SEGURIDAD|SMTP_SIN_VERIFICAR|SMTP_MODO|TUWA_TELEGRAM_TOKEN|TUWA_TELEGRAM_SECRETO|TUWA_TELEGRAM_BOT|TUWA_TELEGRAM_API_URL)=' "$ENVF" || true)"
{
  echo "TUWA_DB_HOST=127.0.0.1"
  echo "TUWA_DB_NAME=tuwhatsapp"
  echo "TUWA_DB_USER=tuwhatsapp"
  echo "TUWA_DB_PASS=$CLAVE"
  echo "TUWA_URL=https://$DOMINIO"
  echo "TUWA_LLAVE=$LLAVE"
  echo "TUWA_API_TOKEN=$API"
  echo "META_VERIFY_TOKEN=$VERIFY"
  [ -n "$EXTRA" ] && echo "$EXTRA"
} > "$ENVF.nuevo"
mv "$ENVF.nuevo" "$ENVF"
chmod 640 "$ENVF" && sudo chgrp www-data "$ENVF" && echo "   listo"

echo "== 5. nginx ($DOMINIO)"
sudo tee /etc/nginx/sites-available/tuwhatsapp > /dev/null <<NGINX
server {
    listen 80;
    server_name $DOMINIO;
    root $APP/public;
    index index.php;
    client_max_body_size 32M;

    location / {
        try_files \$uri /index.php\$is_args\$args;
    }
    location /assets/ {
        expires 7d;
        try_files \$uri =404;
    }
    # tuwhatsapp-app-android: la app de Android (Google Play) verifica este archivo para abrir sin barra de navegador (no borrar)
    location = /.well-known/assetlinks.json {
        types { }
        default_type application/json;
        alias $APP/public/.well-known/assetlinks.json;
        allow all;
    }
    location ~ /\. { deny all; }
    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php$PHPV-fpm.sock;
        fastcgi_read_timeout 90;
    }
}
NGINX
sudo ln -sf /etc/nginx/sites-available/tuwhatsapp /etc/nginx/sites-enabled/tuwhatsapp
sudo nginx -t -q && sudo systemctl reload nginx && sudo systemctl restart "php$PHPV-fpm" && echo "   listo" || echo "   ERROR en nginx (revisa: sudo nginx -t)"

echo "== 6. Respaldo diario de la base (3:40 am, guarda 14 dias)"
sudo mkdir -p /var/backups/tuwhatsapp && sudo chmod 700 /var/backups/tuwhatsapp
LINEA="40 3 * * * sudo -u postgres pg_dump -Fc tuwhatsapp > /var/backups/tuwhatsapp/tuwhatsapp_\$(date +\\%F).dump && find /var/backups/tuwhatsapp -name '*.dump' -mtime +14 -delete"
(sudo crontab -l 2>/dev/null | grep -v "backups/tuwhatsapp"; echo "$LINEA") | sudo crontab - && echo "   listo"

echo "== 7. Envio automatico: campanias y seguimientos (cada minuto, como www-data)"
sudo touch /var/log/tuwhatsapp-campanias.log && sudo chown www-data:www-data /var/log/tuwhatsapp-campanias.log
(sudo crontab -u www-data -l 2>/dev/null | grep -v "tuwhatsapp/bin/campanias"; echo "* * * * * php $APP/bin/campanias.php >> /var/log/tuwhatsapp-campanias.log 2>&1") | sudo crontab -u www-data - && echo "   listo"
# (29 nov 2026) Transcripcion de notas de voz: atrapa los audios que no se pudieron transcribir al llegar (solo hace algo si hay TUWA_STT_CLAVE)
sudo touch /var/log/tuwhatsapp-transcribir.log && sudo chown www-data:www-data /var/log/tuwhatsapp-transcribir.log
(sudo crontab -u www-data -l 2>/dev/null | grep -v "tuwhatsapp/bin/transcribir"; echo "* * * * * php $APP/bin/transcribir.php >> /var/log/tuwhatsapp-transcribir.log 2>&1") | sudo crontab -u www-data - && echo "   transcripcion: lista"

echo
echo "=========== RESULTADO ==========="
echo "1) Tablas: $(PGPASSWORD="$CLAVE" psql -h 127.0.0.1 -U tuwhatsapp -d tuwhatsapp -tAc "SELECT count(*) FROM information_schema.tables WHERE table_schema='public'" < /dev/null) (deben ser $(grep -c '^CREATE TABLE' "$APP/db/schema.sql"))"
echo "2) Extensiones de PHP: $(php -m | grep -E -c '^(pdo_pgsql|curl|mbstring|sodium)$') (deben ser 4)"
curl -s -o /dev/null -w "3) Pagina de entrar: %{http_code} (debe ser 200)\n" -H "Host: $DOMINIO" "http://127.0.0.1/?r=login"
curl -s -o /dev/null -w "4) Webhook: %{http_code} (debe ser 403 hasta conectar Meta)\n" -H "Host: $DOMINIO" "http://127.0.0.1/webhook.php"
echo "5) Usuarios del panel: $(PGPASSWORD="$CLAVE" psql -h 127.0.0.1 -U tuwhatsapp -d tuwhatsapp -tAc "SELECT count(*) FROM usuarios" < /dev/null)"
grep -q '^META_APP_SECRET=.' "$ENVF" && echo "6) Clave secreta de Meta: guardada" || echo "6) Clave secreta de Meta: FALTA (paso de Meta)"
grep -q '^META_ES_CONFIG_ID=.' "$ENVF" && grep -q '^META_APP_ID=.' "$ENVF" && echo "7) Boton QR de Meta: listo" || echo "7) Boton QR de Meta: FALTA (App ID y Configuration ID)"
echo "8) Envio automatico (campanias y seguimientos): $(sudo crontab -u www-data -l 2>/dev/null | grep -c tuwhatsapp/bin/campanias) (debe ser 1)"
sudo grep -q '^TUKAN_IA_CLAVE=.' /etc/tukan-ia.env 2>/dev/null && echo "9) Asistente con IA: usa la clave compartida de Tukan" || echo "9) Asistente con IA: apagado (se enciende una vez para todos en el Panel Tukan Central)"
curl -s -o /dev/null -w "10) Pagina de pago con tarjeta (Plux): %{http_code} (debe ser 404 sin pedido)\n" -H "Host: $DOMINIO" "http://127.0.0.1/pagar.php"
curl -s -o /dev/null -w "11) App de Android (assetlinks.json): %{http_code} (debe ser 200)\n" -H "Host: $DOMINIO" "http://127.0.0.1/.well-known/assetlinks.json"
curl -s -o /dev/null -w "12) Politica de privacidad: %{http_code} (debe ser 200)\n" -H "Host: $DOMINIO" "http://127.0.0.1/privacidad.php"
echo "13) Carpeta de sesiones (no pide entrar a cada rato): $(sudo -u www-data test -w /var/lib/tuwhatsapp/sesiones && echo lista || echo FALTA)"
grep -q '^TUWA_TELEGRAM_BOT=.' "$ENVF" && echo "14) Avisos por Telegram: bot conectado" || echo "14) Avisos por Telegram: apagado (se activa con bash $APP/deploy/configurar_telegram.sh)"
curl -s -o /dev/null -w "15) Registro de la app para avisos nativos (fcm.php): %{http_code} (debe ser 405)\n" -H "Host: $DOMINIO" "http://127.0.0.1/fcm.php"
echo "16) Avisos nativos de la app (Firebase): $(PGPASSWORD="$CLAVE" psql -h 127.0.0.1 -U tuwhatsapp -d tuwhatsapp -tAc "SELECT CASE WHEN count(*) > 0 THEN 'clave guardada' ELSE 'FALTA la clave (menu Tukan -> Avisos de la app, o deploy/configurar_firebase.sh)' END FROM ajustes WHERE clave = 'fcm_clave'" < /dev/null)"
echo "================================="
echo "Crear tu usuario:          php $APP/bin/crear_usuario.php"
echo "Guardar la clave de Meta:  bash $APP/deploy/clave_meta.sh"
