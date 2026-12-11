#!/usr/bin/env bash
# (11 dic 2026) Conecta WhatsApp Tukan con el acortador propio (ec.qfproducciones.com) para «Achicar enlaces».
#   - Guarda en config/.env la direccion del acortador y su token (el token NO se ve al escribir ni se muestra).
#   - Prueba la conexion. Despues: la cuenta de Tukan ya lo tiene; a otra cuenta se le enciende el extra «Achicar enlaces».
# El token esta en el panel del acortador (https://ec.qfproducciones.com/admin/) -> Herramientas -> «Su token de firma secreto».
# Uso (como el usuario normal):  bash /var/www/tuwhatsapp/deploy/conectar_acortador.sh
# Variables para pruebas: APP, AC_URL, AC_TOKEN, SIN_REINICIAR=1
set -u
APP="${APP:-/var/www/tuwhatsapp}"
ENVF="$APP/config/.env"
[ -f "$ENVF" ] || { echo "ERROR: primero corre el instalador"; exit 1; }
guardar() {   # guardar NOMBRE VALOR
  grep -v -E "^$1=" "$ENVF" > "$ENVF.nuevo"; echo "$1=$2" >> "$ENVF.nuevo"; cat "$ENVF.nuevo" > "$ENVF"; rm -f "$ENVF.nuevo"
}
actual() { grep -E "^$1=" "$ENVF" | head -1 | cut -d= -f2- || true; }
limpio() { printf '%s' "$1" | tr -d ' \r\n\t'; }

U="$(limpio "${AC_URL:-}")"
if [ -z "$U" ]; then
  A="$(actual TUWA_ACORTADOR_URL)"
  printf 'Direccion del acortador [%s]: ' "${A:-https://ec.qfproducciones.com}"
  read -r U; U="$(limpio "$U")"; U="${U:-${A:-https://ec.qfproducciones.com}}"
fi
U="${U%/}"
echo "$U" | grep -qE '^(https://[A-Za-z0-9.-]+|http://(127\.0\.0\.1|localhost))(:[0-9]{1,5})?$' || { echo "ERROR: la direccion debe ser como https://ec.qfproducciones.com. No se guardo nada."; exit 1; }

T="$(limpio "${AC_TOKEN:-}")"
if [ -z "$T" ]; then
  YA=""; [ -n "$(actual TUWA_ACORTADOR_TOKEN)" ] && YA=" (ya hay uno guardado: Enter para dejarlo)"
  printf 'Token del acortador (Herramientas -> Su token de firma secreto; no se ve al escribir)%s: ' "$YA"
  stty -echo 2>/dev/null; read -r T; stty echo 2>/dev/null; echo
  T="$(limpio "$T")"
fi
if [ -n "$T" ]; then
  echo "$T" | grep -qE '^[A-Za-z0-9]{8,64}$' || { echo "ERROR: el token son solo letras y numeros. No se guardo nada."; exit 1; }
fi
guardar TUWA_ACORTADOR_URL "$U"
[ -n "$T" ] && guardar TUWA_ACORTADOR_TOKEN "$T"
unset T
[ -n "$(actual TUWA_ACORTADOR_TOKEN)" ] || { echo "ERROR: falta el token. Vuelve a correr este script."; exit 1; }
echo "   guardado en config/.env"

TUWA_ENV="$ENVF" php -r 'define("TUWA_SIN_SESION", true); require $argv[1] . "/app/bootstrap.php"; [$ok, $t] = \TuWhatsApp\Acortador::probar(); echo "   " . $t . PHP_EOL; exit($ok ? 0 : 1);' "$APP" \
  || { echo "ERROR: el acortador no acepta la conexion (revisa el token)."; exit 1; }
if [ -z "${SIN_REINICIAR:-}" ]; then
  chmod 640 "$ENVF"; sudo chgrp www-data "$ENVF"
  PHPV="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
  sudo systemctl restart "php$PHPV-fpm"
fi
echo "LISTO: Mas -> Achicar enlaces (la cuenta de Tukan ya lo tiene; a otra cuenta se le enciende el extra «Achicar enlaces»)."
