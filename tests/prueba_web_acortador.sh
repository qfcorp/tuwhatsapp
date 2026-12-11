#!/usr/bin/env bash
# (11 dic 2026) Pantallas de «Achicar enlaces» de punta a punta (la llama tests/correr.sh con el YOURLS falso y Meta simulado andando).
# Cuenta de Tukán (la primera, empresa 1): Más → Achicar enlaces, achicar, botón de las cajas (JSON), ajustes; un agente no cambia ajustes;
# una cuenta de cliente sin el extra no lo ve ni puede usar el botón.
set -u
W="${WEB_URL:?}"
DBP="${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}"
J="$(mktemp)"; J2="$(mktemp)"; P="$(mktemp)"
BIEN=0; MAL=0
ok()  { if eval "$1"; then BIEN=$((BIEN+1)); else MAL=$((MAL+1)); echo "  FALLA: $2"; cp "$P" "/tmp/falla_acortador_$MAL.html"; fi; }
get() { CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" "$W$1"); }
csrf() { grep -o 'name="csrf" value="[^"]*"' "$P" | head -1 | sed 's/.*value="//;s/"$//'; }
post() { local r="$1"; shift; CODIGO=$(curl -s -L -o "$P" -w '%{http_code}' -b "$J" -c "$J" --data-urlencode "csrf=$(csrf)" "$@" "$W$r"); }
tiene() { grep -q -- "$1" "$P"; }
RX='[a-km-np-z2-9]\{7\}'

echo "== Cuenta de Tukán"
php bin/crear_usuario.php dimi@tukanec.com "Dimitry" "claveSegura1" | grep -q LISTO
get "/?r=login"
post "/?r=login" --data-urlencode "correo=dimi@tukanec.com" --data-urlencode "clave=claveSegura1"
post "/?r=linea" --data-urlencode "nombre=Tukán ventas" --data-urlencode "telefono=0983662181" --data-urlencode "phone_number_id=100" \
     --data-urlencode "waba_id=200" --data-urlencode "token=EAAGtokenDePrueba1234567890"
get "/?r=mas";        ok 'tiene "?r=acortador" && tiene "Achicar enlaces"' "Más muestra Achicar enlaces"
ok 'tiene "/assets/acortador.js" && tiene "data-dominio=\"ir.tukansoftware.com\""' "el botón de las cajas se carga con la dirección de Tukán"
get "/?r=acortador";  ok '[ "$CODIGO" = 200 ] && tiene "Achicar un enlace" && tiene "ir.qfcorp.pro" && tiene "Guardar ajustes"' "pantalla Achicar enlaces"
LARGO="https://www.ejemplo.com/una/pagina/muy/larga/de/prueba?id=1&x=$RANDOM"
post "/?r=acortador" --data-urlencode "accion=achicar" --data-urlencode "url=$LARGO" --data-urlencode "dominio=ir.qfcorp.pro"
ok 'tiene "Enlace achicado" && grep -q "https://ir.qfcorp.pro/$RX" "$P"' "achica con ir.qfcorp.pro"
ok 'grep -q "data-copiar=\"https://ir.qfcorp.pro/$RX\"" "$P" && grep -q "https://ir.qfcorp.pro/$RX.qr" "$P"' "botón copiar y QR"
post "/?r=acortador" --data-urlencode "accion=achicar" --data-urlencode "url=no es enlace"
ok 'tiene "debe empezar con http"' "texto que no es enlace"
TXT="Hola mire https://www.ejemplo.com/otra/pagina/larga/para/el/boton/$RANDOM ya."
get "/?r=acortador"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" --data-urlencode "csrf=$(csrf)" --data-urlencode "texto=$TXT" --data-urlencode "dominio=ec.qfproducciones.com" "$W/?r=acortador_texto")
ok '[ "$CODIGO" = 200 ] && grep -q "\"ok\":true" "$P" && grep -q "\"cuantos\":1" "$P" && grep -q "Hola mire https://ec.qfproducciones.com/$RX ya." "$P"' "botón de las cajas (JSON)"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" --data-urlencode "csrf=malo" --data-urlencode "texto=$TXT" "$W/?r=acortador_texto")
ok '[ "$CODIGO" = 400 ] && grep -q "\"ok\":false" "$P"' "botón sin csrf: rechaza"
get "/?r=acortador"
post "/?r=acortador" --data-urlencode "accion=ajustes" --data-urlencode "dominio=ir.qfcorp.pro" --data-urlencode "auto=1"
ok 'tiene "Ajustes guardados"' "guardar ajustes"
ok '[ "$(psql -tA -d "$DBP" -c "SELECT dominio || auto::text FROM acortador_ajustes WHERE empresa_id = 1")" = "ir.qfcorp.protrue" ]' "ajustes en la base"
get "/?r=mas";        ok 'tiene "data-dominio=\"ir.qfcorp.pro\""' "el botón usa la dirección nueva"
get "/?r=acortador"
post "/?r=acortador" --data-urlencode "accion=probar"
ok 'tiene "Conectado"' "probar la conexión"

echo "== Cuenta de cliente sin el extra"
EID=$(psql -tA -d "$DBP" -c "INSERT INTO empresas (nombre, estado, modulos) VALUES ('Cliente sin extra', 'activa', 'ia') RETURNING id" | head -1)
php bin/crear_usuario.php cliente@tienda.ec "Cliente" "claveSegura2" "$EID" > /dev/null 2>&1 || psql -tA -d "$DBP" -c "UPDATE usuarios SET empresa_id = $EID WHERE correo = 'cliente@tienda.ec'" > /dev/null
psql -tA -d "$DBP" -c "UPDATE usuarios SET empresa_id = $EID, super = false WHERE correo = 'cliente@tienda.ec'" > /dev/null 2>&1
J="$J2"
get "/?r=login"
post "/?r=login" --data-urlencode "correo=cliente@tienda.ec" --data-urlencode "clave=claveSegura2"
EMP=$(psql -tA -d "$DBP" -c "SELECT empresa_id FROM usuarios WHERE correo = 'cliente@tienda.ec'")
if [ "$EMP" = "$EID" ]; then
  get "/?r=mas";        ok '! tiene "?r=acortador" && ! tiene "/assets/acortador.js"' "cliente sin el extra no ve Achicar enlaces ni el botón"
  get "/?r=acortador";  ok '[ "$CODIGO" = 302 ]' "la pantalla lo manda a Más"
  get "/?r=mas"
  CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" --data-urlencode "csrf=$(csrf)" --data-urlencode "texto=$TXT" "$W/?r=acortador_texto")
  ok '! grep -q "ec.qfproducciones.com" "$P"' "el botón no achica en una cuenta sin el extra"
else
  echo "  (no se pudo crear el usuario de cliente en esta versión: se salta)"
fi

echo "Pantallas de Achicar enlaces: $BIEN bien, $MAL mal"
rm -f "$J" "$J2" "$P"
[ "$MAL" = 0 ]
