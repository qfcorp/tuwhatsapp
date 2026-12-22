#!/usr/bin/env bash
# Pruebas de pantallas de punta a punta (las llama tests/correr.sh con el servidor de PHP y Meta simulado ya andando).
set -u
W="${WEB_URL:?}"
J="$(mktemp)"            # cookies
P="$(mktemp)"            # última página
BIEN=0; MAL=0
ok()  { if eval "$1"; then BIEN=$((BIEN+1)); else MAL=$((MAL+1)); echo "  FALLA: $2"; cp "$P" "/tmp/falla_$MAL.html"; fi; }
get() { CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" "$W$1"); }
seguir() { CODIGO=$(curl -s -L -o "$P" -w '%{http_code}' -b "$J" -c "$J" "$W$1"); }
csrf() { grep -o 'name="csrf" value="[^"]*"' "$P" | head -1 | sed 's/.*value="//;s/"$//'; }
post() { local r="$1"; shift; CODIGO=$(curl -s -L -o "$P" -w '%{http_code}' -b "$J" -c "$J" --data-urlencode "csrf=$(csrf)" "$@" "$W$r"); }
tiene() { grep -q -- "$1" "$P"; }
# Ningún <textarea> ni <input> de la página tiene marcas <!--notr--> (el navegador las manda como texto al guardar)
sin_notr_en_campos() { php -r '$h = file_get_contents($argv[1]); preg_match_all("~<textarea.*?</textarea>|<input\\b[^>]*>~s", $h, $m); foreach ($m[0] as $x) { if (str_contains($x, "notr")) { exit(1); } } exit(0);' "$P"; }
firmar() { printf '%s' "$1" | openssl dgst -sha256 -hmac secreto_de_prueba | sed 's/^.* //'; }
webhook() { curl -s -o /dev/null -w '%{http_code}' -H "Content-Type: application/json" -H "X-Hub-Signature-256: sha256=$(firmar "$1")" --data-binary "$1" "$W/webhook.php"; }

echo "== Entrar"
get "/?r=bandeja";  ok '[ "$CODIGO" = 302 ]' "sin sesión manda a entrar"
get "/?r=login";    ok '[ "$CODIGO" = 200 ] && tiene "no hay usuarios"' "pantalla de entrar sin usuarios"
php bin/crear_usuario.php dimi@tukanec.com "Dimitry" "claveSegura1" | grep -q LISTO; ok '[ $? = 0 ]' "crear usuario"
php bin/crear_usuario.php malo "x" "claveSegura1" > /dev/null 2>&1; ok '[ $? = 1 ]' "correo malo rechazado"
get "/?r=login"
post "/?r=login" --data-urlencode "correo=dimi@tukanec.com" --data-urlencode "clave=otra"
ok 'tiene "incorrectos"' "contraseña mala"
post "/?r=login" --data-urlencode "correo=DIMI@tukanec.com" --data-urlencode "clave=claveSegura1"
ok 'tiene "Conectar número" && tiene "Primero conecta"' "entra y pide conectar el número"
ok 'tiene "id=\"btn-qr\"" && tiene "data-app=\"2592670637899782\"" && tiene "data-config=\"1112223334445\"" && tiene "recomendado"' "muestra el botón Conectar con WhatsApp Business"
ok 'tiene "Conectar a mano"' "conectar a mano sigue disponible"

echo "== Conectar número"
post "/?r=linea" --data-urlencode "nombre=Tukán ventas" --data-urlencode "telefono=0983662181" --data-urlencode "phone_number_id=100" \
     --data-urlencode "waba_id=200" --data-urlencode "token=EAAGtokenDePrueba1234567890"
ok 'tiene "Guardado y conectado con Meta" && tiene "Tukán Software"' "guarda y prueba la conexión"
ok 'grep -q "200.\{1,2\}subscribed_apps" "$SIM_LOG" && ! tiene "todavía no avisará"' "suscribe la app a la cuenta para recibir mensajes"
ok 'tiene "https://whatsapp.ejemplo.com/webhook.php" && tiene "verifica123"' "muestra los datos del webhook"
ok '! tiene "EAAGtokenDePrueba"' "el token no se muestra"
ok 'tiene "Registrar en la API"' "número a mano: opción para registrarlo en la API (agregado en WhatsApp Manager)"
LID100=$(psql -tA -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}" -c "SELECT id FROM lineas WHERE phone_number_id = '100'")
post "/?r=linea&id=$LID100" --data-urlencode "accion=registrar_api"
ok 'tiene "Número registrado en la API" && grep -qE "^[0-9]{6}$" <(grep -o "letter-spacing:2px\">[0-9]*" "$P" | grep -o "[0-9]*$")' "registra el número con un PIN de 6 dígitos y lo muestra una vez"
ok 'grep -q "100.\{1,2\}register" "$SIM_LOG"' "Meta recibió el registro del número"
get "/?r=lineas";   ok 'tiene "Tukán ventas" && tiene "098 366 2181"' "lista de números"
LIDX=$(psql -tA -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}" -c "INSERT INTO lineas (empresa_id, nombre, phone_number_id) SELECT empresa_id, 'Número de prueba viejo', '999' FROM lineas WHERE id = $LID100 RETURNING id" | head -1)
get "/?r=linea&id=$LIDX"; ok 'tiene "Quitar este número de WhatsApp Tukán"' "opción para quitar un número"
post "/?r=linea&id=$LIDX" --data-urlencode "accion=borrar_linea"
ok 'tiene "Marca la casilla"' "no quita el número sin confirmar"
post "/?r=linea&id=$LIDX" --data-urlencode "accion=borrar_linea" --data-urlencode "confirmo=1"
ok 'tiene "quitado de WhatsApp Tukán" && ! tiene "Número de prueba viejo</b>" && tiene "Tukán ventas"' "quita el número y deja los demás"
ok '[ "$(psql -tA -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}" -c "SELECT count(*) FROM lineas WHERE id = $LIDX")" = 0 ]' "el número ya no está en la base"

echo "== Webhook"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/webhook.php?hub.mode=subscribe&hub.verify_token=verifica123&hub.challenge=987654")
ok '[ "$CODIGO" = 200 ] && [ "$(cat "$P")" = 987654 ]' "verificación de Meta"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' "$W/webhook.php?hub.mode=subscribe&hub.verify_token=mal&hub.challenge=1")
ok '[ "$CODIGO" = 403 ]' "verificación con token malo"
T=$(date +%s)
MSG='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"messages","value":{"messaging_product":"whatsapp","metadata":{"display_phone_number":"593983662181","phone_number_id":"100"},"contacts":[{"profile":{"name":"Peluquería Ana"},"wa_id":"593991111111"}],"messages":[{"from":"593991111111","id":"wamid.WEB1","timestamp":"'$T'","type":"text","text":{"body":"Hola, quiero <b>precios</b>"}}]}}]}]}'
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -H "X-Hub-Signature-256: sha256=000" --data-binary "$MSG" "$W/webhook.php")
ok '[ "$CODIGO" = 401 ]' "sin firma correcta se rechaza"
ok '[ "$(PGPASSWORD="${PGPASSWORD:-}" psql -tAc "SELECT count(*) FROM webhook_log WHERE error LIKE '"'"'Firma no valida%'"'"'" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}")" = 1 ]' "la firma mala queda anotada para revisar"
ok '[ "$(webhook "$MSG")" = 200 ]' "mensaje firmado aceptado"
sleep 0.3

echo "== Bandeja y chat"
get "/?r=bandeja";  ok 'tiene "Peluquería Ana" && tiene "Automático: apagado" && tiene "id=\"activar-avisos\""' "aparece en la bandeja (con botón de avisos)"
ok '! tiene "<b>precios</b>" && tiene "&lt;b&gt;precios"' "el texto del cliente se escapa"
get "/?r=nuevos";   ok 'grep -q "\"sin_leer\":1" "$P"' "1 sin leer"
ok 'grep -q "\"aviso\":{\"id\":[0-9]*,\"nombre\":\"Peluquería Ana\",\"texto\":\"Hola, quiero <b>precios</b>\"" "$P" && grep -q "r=chat" "$P"' "datos para el aviso del navegador"
CODIGO=$(curl -s -o "$P" -w '%{http_code} %{content_type}' "$W/sw.js"); ok '[ "${CODIGO%% *}" = 200 ] && tiene "notificationclick"' "service worker de los avisos"
get "/?r=bandeja"
C=$(grep -o 'r=chat&amp;c=[0-9]*' "$P" | head -1 | grep -o '[0-9]*$')
get "/?r=chat&c=$C"
ok 'tiene "Respuestas automáticas apagadas" && ! tiene "Enviar desde el celular" && ! tiene "Guardar en Pendientes"' "número solo API: sin botón del celular"
PGPASSWORD="${PGPASSWORD:-}" psql -qc "UPDATE lineas SET coexistencia = true" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}"
get "/?r=chat&c=$C"
ok 'tiene "wa.me/593991111111" && tiene "Enviar desde el celular"' "con la app del celular (coexistencia): enlace gratis"
ok 'tiene "Enviar por el sistema"' "ventana abierta: se puede enviar"
get "/?r=nuevos";   ok 'grep -q "\"sin_leer\":0" "$P"' "al abrir queda leído"
get "/?r=chat&c=$C"
post "/?r=chat&c=$C" --data-urlencode "accion=tipo" --data-urlencode "tipo=cliente"
ok 'tiene "Ahora es: Cliente"' "marcar como cliente"
post "/?r=chat&c=$C" --data-urlencode "accion=enviar" --data-urlencode "texto=Hola Ana, te escribo desde el panel"
ok 'tiene "Enviado" && ! tiene "Enviado (\$" && tiene "Por el sistema"' "enviar por el sistema (respuesta dentro de 24 horas: gratis)"
post "/?r=chat&c=$C" --data-urlencode "accion=datos" --data-urlencode "nombre=Ana Salón Quito" --data-urlencode "notas=Quiere TuSalón"
ok 'tiene "Ana Salón Quito" && tiene "Quiere TuSalón"' "nombre y notas"
post "/?r=chat&c=$C" --data-urlencode "accion=silencio" --data-urlencode "horas=24"
ok 'tiene "Respuestas automáticas en pausa hasta"' "pausar automático"
post "/?r=chat&c=$C" --data-urlencode "accion=pendiente" --data-urlencode "texto=Recordar llamar"
ok 'tiene "Agregado a Pendientes"' "guardar en pendientes desde el chat"
get "/?r=chat&c=999999"; ok '[ "$CODIGO" = 302 ]' "chat que no existe"

echo "== Plantillas"
get "/?r=plantilla&c=$C"
ok 'tiene "recordatorio_pago" && tiene "promo_octubre" && ! tiene "en_revision"' "lista solo las aprobadas"
post "/?r=plantilla&c=$C" --data-urlencode "plantilla=recordatorio_pago|es" --data-urlencode "dato[]=Ana" --data-urlencode "dato[]=30/10"
ok 'tiene "Plantilla enviada (gratis)" && tiene "Hola Ana, tu plan vence el 30/10."' "plantilla de utilidad con la ventana abierta: gratis"

echo "== Crear plantillas desde el panel"
get "/?r=plantillas&c=$C"
ok 'tiene "Crear plantilla nueva" && tiene "Rechazada" && tiene "En revisión" && tiene "PROMOTIONAL"' "pantalla de plantillas con estados"
post "/?r=plantillas&c=$C" --data-urlencode "accion=crear" --data-urlencode "nombre=Demo Lista" --data-urlencode "categoria=UTILITY" --data-urlencode "idioma=es" \
     --data-urlencode "cuerpo=Hola {{1}}, tu demo de {{2}} ya está lista." --data-urlencode "ejemplo[1]=Ana" --data-urlencode "ejemplo[2]=TuSalón" \
     --data-urlencode "boton_tipo[0]=QUICK_REPLY" --data-urlencode "boton_texto[0]=Quiero verla"
ok 'tiene "Plantilla &quot;demo_lista&quot; enviada a Meta" && tiene "demo_lista"' "crear plantilla"
post "/?r=plantillas&c=$C" --data-urlencode "accion=crear" --data-urlencode "nombre=Mala" --data-urlencode "categoria=MARKETING" --data-urlencode "idioma=es" \
     --data-urlencode "cuerpo={{1}} oferta" --data-urlencode "ejemplo[1]=Ana"
ok 'tiene "no puede ir al principio" && tiene "{{1}} oferta"' "error explicado y el formulario no se borra"
post "/?r=plantillas&c=$C" --data-urlencode "accion=crear" --data-urlencode "nombre=auto prueba" --data-urlencode "categoria=MARKETING" --data-urlencode "idioma=es" \
     --data-urlencode "cuerpo=Promoción de octubre para tu negocio"
ok 'tiene "Ya está aprobada"' "plantilla aprobada al instante"
post "/?r=plantillas&c=$C" --data-urlencode "accion=borrar" --data-urlencode "nombre=demo_lista"
ok 'tiene "Plantilla &quot;demo_lista&quot; borrada"' "borrar plantilla"
get "/?r=plantilla&c=$C"
ok 'tiene "auto_prueba" && tiene "Crear o ver todas las plantillas"' "la aprobada ya se puede enviar"
get "/?r=bandeja"; ok 'tiene "r=plantillas"' "ícono de plantillas arriba"

echo "== Número nuevo y ventana cerrada"
get "/?r=bandeja"
post "/?r=nuevo_chat" --data-urlencode "telefono=0995555555" --data-urlencode "nombre=Pedro" --data-urlencode "tipo=cliente"
ok 'tiene "Pedro" && tiene "Enviar plantilla" && tiene "más de 24 horas"' "sin mensajes recientes pide plantilla"
post "/?r=nuevo_chat" --data-urlencode "telefono=12" --data-urlencode "tipo=cliente"
ok 'tiene "no es válido"' "número malo"

echo "== Pendientes"
get "/?r=pendientes"
ok 'tiene "Recordar llamar"' "el pendiente del chat"
post "/?r=pendientes" --data-urlencode "accion=agregar" --data-urlencode "telefono=0997777777" --data-urlencode "nombre=Carla" --data-urlencode "texto=Hola Carla, tu demo está lista"
ok 'tiene "Agregado a la lista" && tiene "wa.me/593997777777?text=Hola%20Carla%2C%20tu%20demo%20est%C3%A1%20lista"' "agregar con enlace listo"
ID=$(grep -o 'data-id="[0-9]*"' "$P" | tail -1 | grep -o '[0-9]*')
R=$(curl -s -b "$J" -c "$J" --data-urlencode "csrf=$(csrf)" -d "id=$ID&accion=enviado&ajax=1" "$W/?r=pendientes")
ok '[ "$R" = "{\"ok\":true}" ]' "marcar enviado (botón Sí, enviado)"
get "/?r=pendientes"
ok 'tiene "Últimos hechos" && tiene "Volver a pendientes"' "aparece en hechos"

echo "== Contactos"
get "/?r=contactos"
post "/?r=contactos" --data-urlencode "accion=importar" --data-urlencode $'lista=0992222222, Mamá\n0993333333, Papá\nnada' --data-urlencode "tipo=personal"
ok 'tiene "2 nuevos como Personal" && tiene "1 no son celulares" && tiene ": nada"' "pegar lista de personales"
get "/?r=contactos&t=personal"
ok 'tiene "Mamá" && tiene "Papá" && ! tiene "Pedro"' "filtro personales"
get "/?r=contactos"
ok 'tiene "Traer contactos del celular" && tiene "Elegir de la agenda del celular" && tiene "Todos los contactos"' "sección para traer del celular con la guía"
CODIGO=$(curl -s -L -o "$P" -w '%{http_code}' -b "$J" -c "$J" -F "csrf=$(csrf)" -F accion=importar -F tipo=personal -F solo_nuevos=1 -F "archivo=@tests/datos/android.vcf;type=text/vcard" "$W/?r=contactos")
ok 'tiene "Listo: 2 nuevos como Personal" && tiene "1 no son celulares"' "subir archivo .vcf de Android"
post "/?r=contactos" --data-urlencode "accion=importar" --data-urlencode "tipo=personal" --data-urlencode "solo_nuevos=1" \
     --data-urlencode "contenido@tests/datos/google.csv" --data-urlencode "nombre_archivo=contacts.csv"
ok 'tiene "3 nuevos como Personal"' "archivo leído en el celular (CSV de Google)"
post "/?r=contactos" --data-urlencode "accion=importar" --data-urlencode "tipo=personal" --data-urlencode "solo_nuevos=1" --data-urlencode "lista=0992222222, Mamá"
ok 'tiene "1 ya estaban y no se tocaron"' "no cambia los que ya están"
post "/?r=contactos" --data-urlencode "accion=importar" --data-urlencode "tipo=personal" --data-urlencode "contenido=hola mundo" --data-urlencode "nombre_archivo=x.vcf"
ok 'tiene "No se encontró ningún contacto"' "archivo sin contactos"
get "/?r=contactos&b=Pedro";  ok 'tiene "Pedro" && ! tiene "Mamá"' "buscar"

echo "== Reglas"
get "/?r=reglas"
ok 'tiene "Contactos personales: nunca" && tiene "1. Precios y planes"' "pantalla de reglas"
post "/?r=reglas" --data-urlencode "auto_activo=1" --data-urlencode "regla_solo_clientes=1" --data-urlencode "regla_palabras=1" \
   --data-urlencode "regla_una_vez=1" --data-urlencode "palabras=precio, precios, demo" --data-urlencode "max_auto=3" --data-urlencode "horas_silencio=12" \
   --data-urlencode "mensaje_menu=Hola, gracias por escribir a Tukán:" \
   --data-urlencode "op_titulo[0]=Precios" --data-urlencode "op_respuesta[0]=Te cotizamos" \
   --data-urlencode "op_titulo[1]=Persona" --data-urlencode "op_respuesta[1]=Ya te atiende alguien" --data-urlencode "op_humano[1]=1" \
   $(for d in 1 2 3 4 5 6 7; do printf -- '--data-urlencode abre[%s]=08:00 --data-urlencode cierra[%s]=18:00 ' $d $d; done)
ok 'tiene "Reglas guardadas" && tiene "2. Persona"' "guardar reglas"
get "/?r=reglas&p_texto=precio&p_tipo=cliente&p_ya=0&p_dia=2&p_hora=10:00"
ok 'tiene "Sí se contesta solo" && tiene "Se le envió el menú"' "probador: cliente (sin horario marcado)"
get "/?r=reglas&p_texto=precio&p_tipo=personal&p_ya=0&p_dia=2&p_hora=10:00"
ok 'tiene "No se contesta" && tiene "Contacto personal"' "probador: personal"
echo "== Contestar en el idioma del cliente (Automático)"
get "/?r=reglas"
ok 'tiene "Contestar en el idioma del cliente" && tiene "name=\"idiomas\[\]\"" && tiene "name=\"p_idioma\"" && (tiene "Traducir automáticamente a inglés" || tiene "se traducen solos")' "Automático: sección de idioma del cliente y probador con idioma"
post "/?r=reglas" --data-urlencode "auto_activo=1" --data-urlencode "regla_solo_clientes=1" --data-urlencode "regla_palabras=1" \
   --data-urlencode "regla_una_vez=1" --data-urlencode "palabras=precio, precios, demo" --data-urlencode "max_auto=3" --data-urlencode "horas_silencio=12" \
   --data-urlencode "mensaje_menu=Hola, gracias por escribir a Tukán:" \
   --data-urlencode "op_titulo[0]=Precios" --data-urlencode "op_respuesta[0]=Te cotizamos" \
   --data-urlencode "op_titulo[1]=Persona" --data-urlencode "op_respuesta[1]=Ya te atiende alguien" --data-urlencode "op_humano[1]=1" \
   --data-urlencode "idiomas_form=1" --data-urlencode "idioma_auto=1" --data-urlencode "idiomas[]=en" --data-urlencode "idiomas[]=pt" --data-urlencode "idiomas[]=fr" --data-urlencode "idiomas[]=it" \
   --data-urlencode "tr[en][saludo]=Hi, thanks for writing to Tukán:" --data-urlencode "tr[en][op_titulo][0]=Prices" --data-urlencode "tr[en][op_respuesta][0]=We will send you a quote" \
   --data-urlencode "tr[en][palabras]=price, pricing" \
   $(for d in 1 2 3 4 5 6 7; do printf -- '--data-urlencode abre[%s]=08:00 --data-urlencode cierra[%s]=18:00 ' $d $d; done)
ok 'tiene "Reglas guardadas" && tiene "Hi, thanks for writing to Tukán:" && tiene "(traducido)"' "guardar la traducción al inglés escrita a mano"
ok 'sin_notr_en_campos' "ningún textarea ni campo de Automático trae marcas <!--notr--> (se guardarían como texto)"
ok '! PGPASSWORD="${PGPASSWORD:-}" psql -tAc "SELECT traducciones FROM lineas" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}" | grep -q notr' "las traducciones guardadas no tienen marcas <!--notr-->"
get "/?r=reglas&p_texto=how%20much%20is%20the%20price&p_tipo=cliente&p_idioma=en&p_ya=0&p_dia=2&p_hora=10:00"
ok 'tiene "Sí se contesta solo" && tiene "(en English)" && tiene "1. Prices" && tiene "2. Persona"' "probador: cliente en inglés recibe el menú en inglés (lo que falta, en español)"
get "/?r=reglas&p_texto=Prices&p_tipo=cliente&p_idioma=en&p_ya=0&p_dia=2&p_hora=10:00"
ok 'tiene "We will send you a quote"' "probador: eligió la opción en inglés"
get "/?r=bandeja";  ok 'tiene "Automático: encendido"' "bandeja muestra encendido"

echo "== Contestar solo de verdad (webhook)"
MSG2='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"messages","value":{"metadata":{"phone_number_id":"100"},"contacts":[{"profile":{"name":"Pedro"},"wa_id":"593995555555"}],"messages":[{"from":"593995555555","id":"wamid.WEB2","timestamp":"'$(date +%s)'","type":"text","text":{"body":"precio de TuSalón"}}]}}]}]}'
webhook "$MSG2" > /dev/null; sleep 0.3
get "/?r=bandeja"
P2=$(grep -o 'r=chat&amp;c=[0-9]*' "$P" | head -1 | grep -o '[0-9]*$')
get "/?r=chat&c=$P2"
ok 'tiene "Contestado solo" && tiene "Automático" && tiene "Hola, gracias por escribir a Tukán"' "Pedro (cliente) recibe el menú solo"
MSG3='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"messages","value":{"metadata":{"phone_number_id":"100"},"contacts":[{"profile":{"name":"Mamá"}, "wa_id":"593992222222"}],"messages":[{"from":"593992222222","id":"wamid.WEB3","timestamp":"'$(date +%s)'","type":"text","text":{"body":"precio del arroz"}}]}}]}]}'
webhook "$MSG3" > /dev/null; sleep 0.3
get "/?r=bandeja&f=personal"
M=$(grep -o 'r=chat&amp;c=[0-9]*' "$P" | head -1 | grep -o '[0-9]*$')
get "/?r=chat&c=$M"
ok 'tiene "Contacto personal: no se contesta solo" && ! tiene "Contestado solo"' "a Mamá no se le contesta"

echo "== Gasto"
get "/?r=gasto"
ok 'tiene "Gasto en Meta" && tiene "Respuestas automáticas" && tiene "Enviados desde aquí"' "pantalla de gasto"
ok 'tiene "Es un cálculo aproximado" && tiene "billing_hub" && tiene "Facturación y pagos" && tiene "Las respuestas dentro de las 24 horas son gratis"' "el gasto dice que es aproximado y dónde ver el real en Meta"
post "/?r=gasto" --data-urlencode "accion=tope" --data-urlencode "tope=5,50" --data-urlencode "aviso_pct=70"
ok 'tiene "Tope guardado" && tiene "de \$5,50"' "cambiar tope"
post "/?r=gasto" --data-urlencode "accion=tope" --data-urlencode "tope=-1" --data-urlencode "aviso_pct=70"
ok 'tiene "entre \$0"' "tope negativo"
post "/?r=gasto" --data-urlencode "accion=tope" --data-urlencode "tope=0" --data-urlencode "aviso_pct=80"
get "/?r=chat&c=$C"
post "/?r=chat&c=$C" --data-urlencode "accion=enviar" --data-urlencode "texto=respuesta gratis aunque el tope sea 0"
ok 'tiene "Tope alcanzado: ya no se envían plantillas pagadas" && tiene "Enviado" && ! tiene "llegaste al tope"' "con tope 0: las plantillas pagadas se frenan, las respuestas siguen gratis"
post "/?r=gasto" --data-urlencode "accion=tope" --data-urlencode "tope=12" --data-urlencode "aviso_pct=80"
post "/?r=gasto" --data-urlencode "accion=precios" --data-urlencode "precio[servicio]=0.0113" --data-urlencode "precio[utilidad]=0.0113" \
     --data-urlencode "precio[marketing]=0.074" --data-urlencode "precio[autenticacion]=0.0113"
ok 'tiene "Precios guardados"' "guardar precios"

echo "== API para otros programas"
A="$W/api.php?accion=pendiente"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -X POST -d '{}' "$A");  ok '[ "$CODIGO" = 401 ]' "API sin token"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Authorization: Bearer api_token_de_prueba_0123456789abcdef" -H "Content-Type: application/json" \
         -d '{"telefono":"0998888888","nombre":"Salón Bella","texto":"Tu demo vence mañana","origen":"tusalon"}' "$A")
ok '[ "$CODIGO" = 200 ] && grep -q "\"ok\":true" "$P"' "API agrega pendiente"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Authorization: Bearer api_token_de_prueba_0123456789abcdef" -d '{"telefono":"x","texto":"a"}' "$A")
ok '[ "$CODIGO" = 422 ]' "API con número malo"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Authorization: Bearer api_token_de_prueba_0123456789abcdef" \
         -d '{"telefono":"0998888888","nombre":"Salón Bella","tipo":"cliente"}' "$W/api.php?accion=contacto")
ok '[ "$CODIGO" = 200 ] && grep -q "\"tipo\":\"cliente\"" "$P"' "API registra cliente"
get "/?r=pendientes";  ok 'tiene "Salón Bella" && tiene "tusalon"' "el pendiente de la API aparece"

echo "== Conectar con código QR"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" -d "code=codigo_bueno_1234567&evento=FINISH&waba_id=300&phone_number_id=301" "$W/?r=conectar_qr")
ok '[ "$CODIGO" = 400 ] && tiene "\"ok\":false"' "sin csrf se rechaza"
get "/?r=linea"
T=$(grep -o 'data-csrf="[^"]*"' "$P" | head -1 | sed 's/.*="//;s/"$//')
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" --data-urlencode "csrf=$T" --data-urlencode "code=codigo_vencido_99999" \
         --data-urlencode "evento=FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING" --data-urlencode "waba_id=300" --data-urlencode "phone_number_id=301" "$W/?r=conectar_qr")
ok '[ "$CODIGO" = 200 ] && tiene "\"ok\":false" && tiene "30 segundos"' "código vencido explica qué pasó"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" --data-urlencode "csrf=$T" --data-urlencode "code=codigo_bueno_1234567" \
         --data-urlencode "evento=FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING" --data-urlencode "waba_id=300" --data-urlencode "phone_number_id=301" \
         --data-urlencode "nombre=QF Producciones" "$W/?r=conectar_qr")
ok '[ "$CODIGO" = 200 ] && tiene "\"ok\":true" && tiene "\"coexistencia\":true" && tiene "r=linea"' "conecta con código QR"
ok '! tiene "EAAG" && ! tiene "pin"' "no devuelve el token ni el PIN al navegador"
IR=$(grep -o '"ir":"[^"]*"' "$P" | sed 's/"ir":"//;s/"$//;s#\\/#/#g')
get "$IR"
ok 'tiene "Número conectado con código QR" && tiene "Conectado con código QR" && tiene "sigue funcionando en la app WhatsApp Business"' "pantalla del número conectado"
ok 'tiene "Contactos del celular" && tiene "pedido a Meta" && ! tiene "Traer historial"' "contactos e historial ya pedidos"
get "/?r=lineas";  ok 'tiene "QF Producciones" && tiene "Tukán ventas"' "los dos números en la lista"
H='{"object":"whatsapp_business_account","entry":[{"id":"300","changes":[{"field":"history","value":{"messaging_product":"whatsapp","metadata":{"display_phone_number":"593983662181","phone_number_id":"301"},"history":[{"metadata":{"phase":0,"chunk_order":1,"progress":100},"threads":[{"id":"593987776655","messages":[{"from":"593987776655","id":"wamid.WEBH1","timestamp":"1760000000","type":"text","text":{"body":"Mensaje viejo del celular"}}]}]}]}}]}]}'
ok '[ "$(webhook "$H")" = 200 ]' "historial firmado aceptado"
sleep 0.3
get "/?r=bandeja"; ok 'tiene "Mensaje viejo del celular" || tiene "987 776 655"' "el historial aparece en la bandeja del número QR"
get "$IR"; ok 'tiene "completo"' "historial completo"
post "$IR" --data-urlencode "accion=sync_historial"
ok 'tiene "Meta solo lo permite una vez"' "no deja pedir el historial dos veces"
get "/?r=lineas"
L1=$(grep -o 'r=linea&amp;id=[0-9]*' "$P" | head -1 | grep -o '[0-9]*$')
post "/?r=cambiar_linea" --data-urlencode "linea_id=$L1"

echo "== Páginas públicas para Meta"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/privacidad.php")
ok '[ "$CODIGO" = 200 ] && tiene "Política de privacidad" && tiene "info@tukansoftware.com" && tiene "Protección de Datos"' "política de privacidad sin entrar"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/eliminar-datos.php")
ok '[ "$CODIGO" = 200 ] && tiene "Cómo eliminar tus datos" && tiene "15 días"' "eliminar datos sin entrar"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/terminos.php"); ok '[ "$CODIGO" = 200 ] && tiene "Términos y condiciones de WhatsApp Tukán" && tiene "Meta"' "términos públicos"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/tratamiento-datos.php"); ok '[ "$CODIGO" = 200 ] && tiene "Encargado del tratamiento" && tiene "LOPDP"' "acuerdo de datos público"

echo "== Seguridad"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" -L -d "accion=tipo&tipo=personal" "$W/?r=chat&c=$C")
ok 'tiene "Intenta de nuevo" && ! tiene "Ahora es: Personal"' "POST sin csrf se rechaza"
get "/?r=algo_raro";  ok '[ "$CODIGO" = 404 ]' "ruta desconocida 404"
get "/?r=salir"; get "/?r=gasto"; ok '[ "$CODIGO" = 302 ]' "después de salir no entra"

echo "== Recordar este celular (no vuelve a pedir entrar) y entrar con huella"
J_ANTES="$J"; J="$(mktemp)"
RP_H="127.0.0.1"; ORIGEN_H="$W"; HDIR="$(mktemp -d)"
DBH="${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}"
hpost() {   # hpost <página para sacar el csrf> <accion> [datos JSON] [más campos]
  local pag="$1" acc="$2" datos="${3:-}"; shift 3 2>/dev/null || shift $#
  curl -s -o "$P.pag" -b "$J" -c "$J" "$W$pag"
  local c; c=$(grep -o 'name="csrf" value="[^"]*"' "$P.pag" | head -1 | sed 's/.*value="//;s/"$//')
  CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" --data-urlencode "csrf=$c" --data-urlencode "accion=$acc" --data-urlencode "datos=$datos" "$@" "$W/?r=huella")
}
desafio() { php -r '$j = json_decode(file_get_contents($argv[1]), true); echo $j["opciones"]["challenge"] ?? "";' "$P"; }
get "/?r=login"
ok 'tiene "name=\"recordar\" value=\"1\" checked" && tiene "Recordar este celular" && tiene "id=\"entrar-huella\"" && tiene "huella.js"' "pantalla de entrar: «Recordar este celular» marcado y botón de huella"
post "/?r=login" --data-urlencode "correo=dimi@tukanec.com" --data-urlencode "clave=claveSegura1"
ok '! grep -q tuwa_recordar "$J"' "sin la casilla no se recuerda el celular"
get "/?r=salir"; J="$(mktemp)"; get "/?r=login"
post "/?r=login" --data-urlencode "correo=dimi@tukanec.com" --data-urlencode "clave=claveSegura1" --data-urlencode "recordar=1"
ok 'grep -q "tuwa_recordar" "$J" && tiene "id=\"ofrecer-huella\""' "con la casilla: guarda la cookie y ofrece la huella"
ok '[ "$(psql -tA -d "$DBH" -c "SELECT count(*) FROM sesiones_recordadas")" = 1 ]' "un celular recordado en la base"
sed -i '/[[:space:]]tuwhatsapp[[:space:]]/d' "$J"   # se pierde la sesión de PHP (servidor reiniciado, limpieza de sesiones…)
get "/?r=bandeja"; ok '[ "$CODIGO" = 200 ] && tiene "Salir"' "sesión perdida: la cookie la vuelve a abrir sola (no pide entrar)"
get "/?r=bandeja"; ok '! tiene "id=\"ofrecer-huella\""' "la oferta de la huella sale una sola vez"
get "/?r=cuenta"
ok 'tiene "Dispositivos con sesión abierta" && tiene "Este celular" && tiene "Activar huella en este celular"' "Mi cuenta: celulares con la sesión abierta y activar la huella"
# Activar la huella en este celular (celular simulado: tests/huella_celular.php)
ok 'tiene "id=\"huella-clave\""' "entró por la cookie (sin contraseña reciente): Mi cuenta pide la contraseña para activar la huella"
hpost "/?r=cuenta" opciones_registro ""
ok '[ "$CODIGO" = 403 ] && grep -q "pedir_clave" "$P"' "sin contraseña reciente no deja activar una huella (celular prestado o cookie robada)"
hpost "/?r=cuenta" registrar "{}"
ok '[ "$CODIGO" = 403 ]' "…ni registrarla directo"
hpost "/?r=cuenta" opciones_registro "" --data-urlencode "clave=claveMala99"
ok '[ "$CODIGO" = 403 ] && grep -q "no es correcta" "$P"' "contraseña equivocada: no deja activar la huella"
hpost "/?r=cuenta" opciones_registro "" --data-urlencode "clave=claveSegura1"
ok '[ "$CODIGO" = 200 ] && grep -q "\"userVerification\":\"required\"" "$P" && grep -q "\"rp\":{\"id\":\"127.0.0.1\"" "$P"' "con la contraseña: opciones para activar la huella"
DES=$(desafio)
hpost "/?r=cuenta" registrar "$(php tests/huella_celular.php registro "$HDIR" "$DES" "$RP_H" "$ORIGEN_H")"
ok '[ "$CODIGO" = 200 ] && grep -q "\"ok\":true" "$P"' "huella activada"
hpost "/?r=cuenta" registrar "$(php tests/huella_celular.php registro "$HDIR" "$DES" "$RP_H" "$ORIGEN_H")"
ok '[ "$CODIGO" = 400 ] && grep -q "venció" "$P"' "el mismo desafío no sirve dos veces"
get "/?r=cuenta"; ok 'tiene "Activada el"' "la huella aparece en Mi cuenta"
# Salir: se borra el recuerdo y la cookie
get "/?r=salir"
ok '[ "$(psql -tA -d "$DBH" -c "SELECT count(*) FROM sesiones_recordadas")" = 0 ]' "al salir se olvida este celular"
sed -i '/[[:space:]]tuwhatsapp[[:space:]]/d' "$J"; get "/?r=bandeja"; ok '[ "$CODIGO" = 302 ]' "después de salir pide entrar (la cookie ya no sirve)"
# Entrar con huella
J="$(mktemp)"
hpost "/?r=login" opciones_entrar ""
ok '[ "$CODIGO" = 200 ] && grep -q "\"allowCredentials\":\[\]" "$P"' "opciones para entrar con huella"
DES=$(desafio)
hpost "/?r=login" entrar "$(php tests/huella_celular.php mala "$HDIR" "$DES" "$RP_H" "$ORIGEN_H" 3)"
ok '[ "$CODIGO" = 400 ] && grep -q "no coincide" "$P"' "firma mala no entra"
get "/?r=bandeja"; ok '[ "$CODIGO" = 302 ]' "…y sigue sin sesión"
hpost "/?r=login" opciones_entrar ""; DES=$(desafio)
hpost "/?r=login" entrar "$(php tests/huella_celular.php entrar "$HDIR" "$DES" "http://otra.com" "http://otra.com" 4)"
ok '[ "$CODIGO" = 400 ]' "huella pedida desde otra página no entra"
hpost "/?r=login" opciones_entrar ""; DES=$(desafio)
hpost "/?r=login" entrar "$(php tests/huella_celular.php entrar "$HDIR" "$DES" "$RP_H" "$ORIGEN_H" 5)"
ok '[ "$CODIGO" = 200 ] && grep -q "\"ok\":true" "$P" && grep -q "tuwa_recordar" "$J"' "entra con la huella (y recuerda el celular)"
get "/?r=bandeja"; ok '[ "$CODIGO" = 200 ]' "con sesión después de la huella"
hpost "/?r=login" entrar "$(php tests/huella_celular.php entrar "$HDIR" "$DES" "$RP_H" "$ORIGEN_H" 6)"
ok '[ "$CODIGO" = 400 ]' "el desafío de entrar no se puede reusar"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" -d "accion=opciones_entrar" "$W/?r=huella"); ok '[ "$CODIGO" = 400 ]' "sin csrf se rechaza"
# (revisión) Cerrar la sesión en los otros celulares: también se corta la sesión de PHP que sigue viva en ese aparato
J_YO="$J"
nuevo_aparato() {   # nuevo_aparato <archivo de cookies> [recordar=1]: entra con contraseña en otro aparato
  J="$1"; : > "$J"; get "/?r=login"
  post "/?r=login" --data-urlencode "correo=dimi@tukanec.com" --data-urlencode "clave=${CLAVE_DIMI:-claveSegura1}" ${2:+--data-urlencode "recordar=1"}
}
J_OTRO="$(mktemp)"; nuevo_aparato "$J_OTRO" 1
J_SINREC="$(mktemp)"; nuevo_aparato "$J_SINREC"
J="$J_OTRO"; get "/?r=bandeja"; ok '[ "$CODIGO" = 200 ]' "el otro celular está dentro"
J="$J_YO"; get "/?r=cuenta"; post "/?r=cuenta" --data-urlencode "accion=cerrar_otros"
ok 'tiene "se cerró la sesión en tus otros celulares"' "cerrar en todos los demás"
J="$J_OTRO"; get "/?r=bandeja"; ok '[ "$CODIGO" = 302 ]' "el otro celular se sale aunque su sesión de PHP siga viva (sin borrar su cookie)"
get "/?r=bandeja"; ok '[ "$CODIGO" = 302 ]' "…y no vuelve a entrar con su cookie de recordar"
J="$J_SINREC"; get "/?r=bandeja"; ok '[ "$CODIGO" = 302 ]' "la computadora que entró sin «Recordar» también se sale"
J="$J_YO"; get "/?r=bandeja"; ok '[ "$CODIGO" = 200 ]' "el aparato que cerró los demás sigue dentro"
# Cerrar UN celular desde Mi cuenta
J_OTRO="$(mktemp)"; nuevo_aparato "$J_OTRO" 1
ID_OTRO=$(psql -tA -d "$DBH" -c "SELECT max(id) FROM sesiones_recordadas")
J="$J_YO"; get "/?r=cuenta"; post "/?r=cuenta" --data-urlencode "accion=cerrar_celular" --data-urlencode "id=$ID_OTRO"
ok 'tiene "ese celular tendrá que entrar de nuevo"' "cerrar un celular desde Mi cuenta"
J="$J_OTRO"; get "/?r=bandeja"; ok '[ "$CODIGO" = 302 ]' "ese celular se sale al momento (sesión viva incluida)"
J="$J_YO"; get "/?r=bandeja"; ok '[ "$CODIGO" = 200 ]' "…y este sigue dentro"
# Cambiar mi contraseña: los demás aparatos se salen, este sigue y las huellas se borran
J_OTRO="$(mktemp)"; nuevo_aparato "$J_OTRO" 1
J="$J_YO"; get "/?r=cuenta"
post "/?r=cuenta" --data-urlencode "accion=mi_clave" --data-urlencode "actual=claveSegura1" --data-urlencode "nueva=claveTemporal9" --data-urlencode "repetir=claveTemporal9"
ok 'tiene "Tu contraseña se cambió" && tiene "se quitaron tus huellas"' "cambiar mi contraseña (avisa que se quitaron las huellas)"
get "/?r=bandeja"; ok '[ "$CODIGO" = 200 ]' "el aparato que cambió la contraseña sigue dentro"
J="$J_OTRO"; get "/?r=bandeja"; ok '[ "$CODIGO" = 302 ]' "con la contraseña cambiada el otro celular se sale (sesión viva incluida)"
ok '[ "$(psql -tA -d "$DBH" -c "SELECT count(*) FROM huellas")" = 0 ]' "al cambiar la contraseña se borran las huellas"
J="$(mktemp)"; hpost "/?r=login" opciones_entrar ""; DES=$(desafio)
hpost "/?r=login" entrar "$(php tests/huella_celular.php entrar "$HDIR" "$DES" "$RP_H" "$ORIGEN_H" 7)"
ok '[ "$CODIGO" = 400 ]' "la huella de antes ya no entra después de cambiar la contraseña"
# Entrar con contraseña: sirve 5 minutos para activar la huella sin volver a escribirla
CLAVE_DIMI=claveTemporal9; J_NUEVO="$(mktemp)"; nuevo_aparato "$J_NUEVO" 1
get "/?r=cuenta"; ok '! tiene "id=\"huella-clave\""' "recién entrado con contraseña: no la vuelve a pedir"
hpost "/?r=cuenta" opciones_registro ""; ok '[ "$CODIGO" = 200 ]' "recién entrado con contraseña: deja activar la huella"
J="$J_YO"; get "/?r=cuenta"
post "/?r=cuenta" --data-urlencode "accion=mi_clave" --data-urlencode "actual=claveTemporal9" --data-urlencode "nueva=claveSegura1" --data-urlencode "repetir=claveSegura1"
ok 'tiene "Tu contraseña se cambió"' "vuelve a la contraseña de siempre"
unset CLAVE_DIMI
get "/?r=salir"; J="$J_ANTES"; rm -rf "$HDIR"


echo "== Cuentas por cliente"
entrar() { J="$(mktemp)"; get "/?r=login"; post "/?r=login" --data-urlencode "correo=$1" --data-urlencode "clave=$2"; }
claveMostrada() { grep -o '<code>[^<]*</code>' "$P" | sed -n 3p | sed 's/<[^>]*>//g'; }
entrar dimi@tukanec.com claveSegura1
TUKAN_J="$J"
get "/?r=clientes"
ok 'tiene "Clientes de Tukán" && tiene "Tukán Software (nosotros)"' "panel de clientes para el personal de Tukán"
VENCE=$(date -d '+7 days' +%F)
post "/?r=clientes" --data-urlencode "nombre=Salón Bella" --data-urlencode "estado=demo" --data-urlencode "vence=$VENCE" --data-urlencode "max_numeros=1" \
     --data-urlencode "max_usuarios=2" --data-urlencode "contacto=Bella" --data-urlencode "telefono=0991112222" \
     --data-urlencode "admin_nombre=Bella" --data-urlencode "admin_correo=bella@salon.com"
ok 'tiene "Cliente creado" && tiene "bella@salon.com" && tiene "Entrar a su cuenta (soporte)"' "crear cliente y ver su contraseña"
CLAVE_BELLA="$(claveMostrada)"
EMP=$(grep -o 'name="empresa_id" value="[0-9]*"' "$P" | head -1 | grep -o '[0-9]*')
get "/?r=cliente&id=$EMP"; ok '! tiene "$CLAVE_BELLA"' "la contraseña se muestra una sola vez"

entrar bella@salon.com "$CLAVE_BELLA"
BELLA_J="$J"
ok 'tiene "Antes de empezar" && tiene "terminos.php" && tiene "tratamiento-datos.php"' "el cliente debe aceptar los términos al entrar"
get "/?r=contactos"; ok '[ "$CODIGO" = 302 ]' "sin aceptar no entra a nada"
get "/?r=aceptar"
post "/?r=aceptar"
ok 'tiene "Marca la casilla"' "sin marcar la casilla no acepta"
post "/?r=aceptar" --data-urlencode "acepto=1"
ok 'tiene "Conectar número" && tiene "Primero conecta"' "el cliente entra y le pide conectar su número"
ok '! tiene "r=clientes"' "el cliente no ve el panel de Tukán"
get "/?r=clientes"; ok '[ "$CODIGO" = 302 ] || ! tiene "Clientes de Tukán"' "no puede abrir Clientes"
get "/?r=chat&c=$C"; ok '[ "$CODIGO" = 302 ]' "no puede abrir chats de Tukán"
seguir "/?r=linea&id=1"; ok 'tiene "no existe en tu cuenta"' "no puede abrir el número de Tukán"
get "/?r=cuenta"
post "/?r=linea" --data-urlencode "nombre=Robado" --data-urlencode "phone_number_id=100" --data-urlencode "token=EAAGtokenDePrueba1234567890"
ok 'tiene "otra cuenta"' "no puede conectar el número de otro"
get "/?r=cuenta"
ok 'tiene "Salón Bella" && tiene "Demo" && tiene "Números: 0 de 1"' "Mi cuenta con su plan"
ok 'tiene "Tu plan: Todo incluido" && tiene "Estás en la <b>demo</b>" && tiene "Qué incluye" && tiene "Campañas masivas" && ! tiene "Cancelar mi plan"' "en la prueba: plan, lo que incluye y sin botón de cancelar"
post "/?r=cuenta" --data-urlencode "accion=agregar_usuario" --data-urlencode "nombre=Agente Uno" --data-urlencode "correo=agente@salon.com" --data-urlencode "rol=agente"
ok 'tiene "Usuario creado" && tiene "agente@salon.com"' "el cliente agrega a su agente"
CLAVE_AG="$(claveMostrada)"
ok '! tiene "Agregar una persona" && tiene "permite 2 usuarios"' "llegó al límite de usuarios"
post "/?r=cuenta" --data-urlencode "accion=token_api"
TOKEN_BELLA=$(grep -o 'tw_[0-9]*_[0-9a-f]*' "$P" | head -1)
ok '[ -n "$TOKEN_BELLA" ]' "crea su token de API"
post "/?r=cuenta" --data-urlencode "accion=mi_clave" --data-urlencode "actual=$CLAVE_BELLA" --data-urlencode "nueva=BellaNueva1" --data-urlencode "repetir=BellaNueva1"
ok 'tiene "Tu contraseña se cambió"' "cambia su contraseña"

entrar agente@salon.com "$CLAVE_AG"
ok 'tiene "todavía no conecta el número" && tiene "Mi cuenta" && ! tiene "Agregar una persona"' "el agente entra (sin número) y no administra"
get "/?r=reglas"; ok '[ "$CODIGO" = 302 ]' "el agente no abre las reglas"

CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Authorization: Bearer $TOKEN_BELLA" -d '{"telefono":"0991234567","texto":"hola"}' "$W/api.php?accion=pendiente")
ok '[ "$CODIGO" = 404 ] && grep -q "No existe ese número" "$P"' "API con token del cliente usa solo sus números"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Authorization: Bearer $TOKEN_BELLA" -d '{"telefono":"0991234567","texto":"hola","linea":1}' "$W/api.php?accion=pendiente")
ok '[ "$CODIGO" = 404 ]' "API del cliente no puede usar el número de Tukán"

J="$TUKAN_J"
get "/?r=cliente&id=$EMP"
ok 'tiene "Términos: aceptados el"' "Tukán ve cuándo aceptó los términos"
post "/?r=cliente&id=$EMP" --data-urlencode "accion=datos" --data-urlencode "nombre=Salón Bella" --data-urlencode "estado=suspendida" --data-urlencode "vence=$VENCE" \
     --data-urlencode "motivo_suspension=Falta el pago de noviembre" --data-urlencode "max_numeros=1" --data-urlencode "max_usuarios=2"
ok 'tiene "Datos del cliente guardados" && tiene "Falta el pago de noviembre"' "Tukán suspende al cliente"
J="$BELLA_J"
seguir "/?r=bandeja"; ok 'tiene "Cuenta no disponible" && tiene "Falta el pago de noviembre" && tiene "wa.me/593983662181"' "cliente suspendido ve el aviso"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Authorization: Bearer $TOKEN_BELLA" -d '{"telefono":"0991234567","texto":"hola"}' "$W/api.php?accion=pendiente")
ok '[ "$CODIGO" = 403 ]' "API de cuenta suspendida"

J="$TUKAN_J"
get "/?r=cliente&id=$EMP"
post "/?r=ver_cuenta" --data-urlencode "empresa_id=$EMP"
ok 'tiene "Soporte: estás en la cuenta de" && tiene "Salón Bella" && tiene "no está al día" && tiene "Conectar número"' "Tukán entra a la cuenta del cliente para soporte"
post "/?r=volver_tukan"
ok 'tiene "Clientes de Tukán" && ! tiene "Soporte: estás"' "volver a Tukán"
get "/?r=bandeja"; ok 'tiene "Peluquería Ana\|Ana Salón Quito"' "Tukán sigue viendo lo suyo"


echo "== Campañas"
J="$TUKAN_J"
get "/?r=campanias"
ok 'tiene "Nueva campaña" && tiene "recordatorio_pago" && tiene "aceptó"' "pantalla de campañas"
get "/?r=chat&c=$C"
post "/?r=chat&c=$C" --data-urlencode "accion=marketing" --data-urlencode "marketing=acepta"
ok 'tiene "Guardado" && tiene "aria-pressed=\"true\">Aceptó"' "marcar que aceptó promociones"
post "/?r=chat&c=$C" --data-urlencode "accion=datos" --data-urlencode "nombre=Ana Salón Quito" --data-urlencode "notas=" --data-urlencode "etiquetas=VIP, quito"
ok 'tiene "vip, quito"' "etiquetas del contacto"
get "/?r=campanias"
post "/?r=campanias" --data-urlencode "accion=revisar" --data-urlencode "nombre=Recordatorio web" --data-urlencode "plantilla=recordatorio_pago|es" \
     --data-urlencode "dato_tipo[1]=nombre" --data-urlencode "dato_valor[1]=amigo" --data-urlencode "dato_tipo[2]=fijo" --data-urlencode "dato_valor[2]=30 de noviembre" \
     --data-urlencode "filtro_tipo=cliente" --data-urlencode "filtro_etiqueta=vip" --data-urlencode "solo_acepta=1" --data-urlencode "por_minuto=30"
ok 'tiene "Revisar campaña" && tiene "Enviar a 1 contactos" && tiene "Hola Ana, tu plan vence el 30 de noviembre."' "revisar antes de enviar"
post "/?r=campanias" --data-urlencode "accion=lanzar" --data-urlencode "total=1"
ok 'tiene "Campaña creada para 1 contactos" && tiene "Enviando"' "campaña creada"
php bin/campanias.php | grep -q "enviados 1"; ok '[ $? = 0 ]' "el envío por minuto (cron) la manda"
get "/?r=campanias"
ok 'tiene "Terminada" && tiene "<b>1</b> de 1 enviados"' "campaña terminada"
post "/?r=campanias" --data-urlencode "accion=revisar" --data-urlencode "plantilla=promo_octubre|es" --data-urlencode "filtro_tipo=cliente" --data-urlencode "filtro_etiqueta=nadie" --data-urlencode "solo_acepta=1"
ok 'tiene "No hay contactos con esas condiciones" && ! tiene "Enviar a 0"' "sin contactos no deja enviar"
BAJA='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"messages","value":{"metadata":{"phone_number_id":"100"},"contacts":[{"profile":{"name":"Ana"},"wa_id":"593991111111"}],"messages":[{"from":"593991111111","id":"wamid.WEBBAJA","timestamp":"'$(date +%s)'","type":"text","text":{"body":"STOP"}}]}}]}]}'
webhook "$BAJA" > /dev/null; sleep 0.3
get "/?r=chat&c=$C"
ok 'tiene "no quiere promociones" && tiene "Pidió no recibir más promociones"' "STOP la saca de las campañas"


echo "== Varios agentes y respuestas rápidas"
J="$TUKAN_J"
get "/?r=cuenta"
post "/?r=cuenta" --data-urlencode "accion=agregar_usuario" --data-urlencode "nombre=Luis Agente" --data-urlencode "correo=luis@tukan.com" --data-urlencode "rol=agente"
CLAVE_LUIS="$(claveMostrada)"
get "/?r=chat&c=$C"
ok 'tiene "Atiende" && tiene "Luis Agente" && tiene "(yo)</option>"' "en el chat se elige quién atiende"
ok 'grep -q "selected>Dimitry (yo)" "$P"' "al responder desde el panel, la conversación pasó a mí"
get "/?r=bandeja&f=mios"; ok 'tiene "Ana Salón Quito" && tiene "chip-asignado"' "filtro Míos"
get "/?r=bandeja&f=sin_asignar"; ok '! tiene "Ana Salón Quito"' "ya no está en Sin asignar"
get "/?r=chat&c=$C"
LUIS_ID=$(grep -o '<option value="[0-9]*"[^>]*>Luis Agente' "$P" | grep -o 'value="[0-9]*"' | grep -o '[0-9]*' | head -1)
post "/?r=chat&c=$C" --data-urlencode "accion=asignar" --data-urlencode "usuario_id=$LUIS_ID"
ok 'tiene "Conversación asignada" && tiene "Atender yo"' "pasarla a Luis"
get "/?r=bandeja&f=mios"; ok '! tiene "Ana Salón Quito"' "ya no está en mis chats"
get "/?r=respuestas"
post "/?r=respuestas" --data-urlencode "atajo=cuenta" --data-urlencode "texto=Banco Pichincha cuenta 123"
ok 'tiene "Respuesta guardada" && tiene "/cuenta"' "crear respuesta rápida"
get "/?r=chat&c=$C"; ok 'tiene "Respuesta rápida…" && tiene "Banco Pichincha cuenta 123"' "elegir respuesta rápida en el chat"
entrar luis@tukan.com "$CLAVE_LUIS"
seguir "/?r=chat&c=$C"; ok 'tiene "Respuesta rápida…" && ! tiene ">Editar<"' "el agente usa respuestas pero no las edita"
get "/?r=respuestas"; ok '[ "$CODIGO" = 302 ]' "el agente no abre la administración de respuestas"
get "/?r=campanias"; ok '[ "$CODIGO" = 302 ]' "el agente no abre campañas"
get "/?r=bandeja"; ok '! tiene "r=campanias" && ! tiene "r=reglas"' "el menú del agente no muestra Campañas ni Automático"


echo "== Módulos, fotos y audios"
J="$TUKAN_J"
get "/?r=mas"
ok '[ "$CODIGO" = 200 ] && tiene "Plantillas" && tiene "Gasto" && tiene "Catálogo" && tiene "Chatbots" && tiene "Equipo y reparto" && ! tiene "Pedir a Tukán"' "Más: Tukán tiene todo"
get "/?r=bandeja"; ok 'tiene "r=embudo" && tiene "class=\"tk-boton-menu\"" && tiene "class=\"tk-menu-titulo\">Vender<" && tiene "r=catalogo"' "menú de la izquierda (kit común) con Embudo y los grupos de Más; ☰ en el celular"
ok 'tiene "<header class=\"tk-arriba\">" && tiene "--tk-color:#F28C28" && tiene "tukan-ui.js" && ! tiene "class=\"menu\""' "barra de arriba naranja del kit y sin la barra de abajo vieja"
get "/?r=cliente&id=$EMP"
ok 'tiene "Plan y extras" && tiene "Todo incluido" && tiene "Asistente con IA y agente que contesta solo"' "Tukán ve el plan y el extra de IA del cliente"
post "/?r=cliente&id=$EMP" --data-urlencode "accion=plan:todo_ia"
ok 'tiene "Plan Todo incluido + IA aplicado" && tiene "Usuarios permitidos<input type=\"number\" name=\"max_usuarios\" min=\"1\" max=\"500\" value=\"50\""' "aplicar el plan Todo incluido + IA con un toque"
post "/?r=cliente&id=$EMP" --data-urlencode "accion=modulos" --data-urlencode "modulos[]=reportes" --data-urlencode "modulos[]=inventado"
ok 'tiene "Módulos guardados"' "guardar extras del cliente (sin IA)"
post "/?r=cliente&id=$EMP" --data-urlencode "accion=datos" --data-urlencode "nombre=Salón Bella" --data-urlencode "estado=activa" --data-urlencode "vence=" \
     --data-urlencode "motivo_suspension=" --data-urlencode "max_numeros=1" --data-urlencode "max_usuarios=2"
J="$BELLA_J"
seguir "/?r=campanias"
ok '! tiene "no está incluido en tu plan"' "todo incluido: campañas abiertas sin pagar aparte"
seguir "/?r=ia"
ok 'tiene "no está incluido en tu plan" && tiene "Extra" && tiene "Pedir a Tukán"' "sin el extra de IA: bloqueada y se puede pedir"
seguir "/?r=embudo"; ok '! tiene "no está incluido en tu plan"' "embudo abierto (todo incluido)"

J="$TUKAN_J"
T=$(date +%s)
FOTO='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"messages","value":{"messaging_product":"whatsapp","metadata":{"phone_number_id":"100"},"contacts":[{"profile":{"name":"Ana"},"wa_id":"593991111111"}],"messages":[{"from":"593991111111","id":"wamid.WEBFOTO","timestamp":"'$T'","type":"image","image":{"id":"777444555","mime_type":"image/jpeg","caption":"mi local"}}]}}]}]}'
ok '[ "$(webhook "$FOTO")" = 200 ]' "llega una foto"
get "/?r=chat&c=$C"
ok 'tiene "class=\"adjunto-foto\"" && tiene "mi local"' "la foto se ve en el chat"
AID=$(grep -o 'r=archivo&amp;id=[0-9]*' "$P" | tail -1 | grep -o '[0-9]*$')
TIPO=$(curl -s -o "$P" -w '%{content_type}' -b "$J" "$W/?r=archivo&id=$AID")
ok '[ "$TIPO" = "image/jpeg" ] && head -c 3 "$P" | od -An -tx1 | grep -q "ff d8 ff"' "abrir la foto desde el panel"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' "$W/?r=archivo&id=$AID")
ok '[ "$CODIGO" = 302 ]' "sin sesión no se ve la foto"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -b "$BELLA_J" "$W/?r=archivo&id=$AID")
ok '[ "$CODIGO" = 404 ]' "otro cliente no puede ver la foto"
get "/?r=chat&c=$C"
ok 'tiene "enctype=\"multipart/form-data\"" && tiene "id=\"archivo\"" && tiene "id=\"grabar\""' "botones de adjuntar y nota de voz"
F="$(mktemp --suffix=.jpg)"; printf '\xff\xd8\xff\xe0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00' > "$F"; head -c 300 /dev/zero >> "$F"
CODIGO=$(curl -s -L -o "$P.2" -w '%{http_code}' -b "$J" -c "$J" -F "csrf=$(csrf)" -F "accion=enviar" -F "texto=Te mando el catálogo" -F "archivo=@$F;filename=catalogo.jpg" "$W/?r=chat&c=$C"); mv "$P.2" "$P"
ok 'tiene "Enviado" && tiene "Te mando el catálogo"' "enviar una foto desde el chat"
ok 'grep -q "\"type\":\"image\"" "$SIM_LOG"' "Meta recibió la foto"
X="$(mktemp --suffix=.exe)"; printf 'MZ\x90\x00programa' > "$X"
CODIGO=$(curl -s -L -o "$P.2" -w '%{http_code}' -b "$J" -c "$J" -F "csrf=$(csrf)" -F "accion=enviar" -F "texto=" -F "archivo=@$X;filename=virus.exe" "$W/?r=chat&c=$C"); mv "$P.2" "$P"
ok 'tiene "no se puede enviar por WhatsApp"' "un programa .exe no se envía"
get "/?r=reglas"; ok 'tiene "name=\"menu_botones\""' "opción de menú con botones en Automático"

echo "== Embudo, seguimientos, reportes, IA, enlaces e integraciones"
J="$TUKAN_J"
get "/?r=embudo"
ok '[ "$CODIGO" = 200 ] && tiene "Embudo de ventas" && tiene "Interesado" && tiene "Ganado" && tiene "r=chat&amp;c=$C"' "embudo con Ana en Nuevo"
post "/?r=embudo" --data-urlencode "c=$C" --data-urlencode "etapa=cotizado"
ok 'tiene "Movido a Cotizado"' "mover en el embudo"
get "/?r=chat&c=$C"
ok 'tiene "Etapa de la venta" && tiene "value=\"cotizado\" selected"' "el chat muestra la etapa"
post "/?r=chat&c=$C" --data-urlencode "accion=etapa" --data-urlencode "etapa=ganado" --data-urlencode "valor=1.200,50"
ok 'tiene "Embudo actualizado" && tiene "1.200,50"' "etapa y valor desde el chat"
get "/?r=embudo"; ok 'tiene "Ganado: <b>\$1.200,50"' "el embudo suma lo ganado"
get "/?r=chat&c=$C"
post "/?r=chat&c=$C" --data-urlencode "accion=seguimiento" --data-urlencode "texto_seguimiento=¿Pudiste revisar la propuesta?" --data-urlencode "cuando=2d" --data-urlencode "solo_sin_respuesta=1"
ok 'tiene "Seguimiento programado para el" && tiene "Pudiste revisar la propuesta"' "programar seguimiento desde el chat"
post "/?r=chat&c=$C" --data-urlencode "accion=seguimiento" --data-urlencode "texto_seguimiento=x" --data-urlencode "cuando=fecha" --data-urlencode "fecha=2020-01-01T10:00"
ok 'tiene "La fecha ya pasó"' "no deja programar en el pasado"
get "/?r=seguimientos"
ok 'tiene "1 programados" && tiene "Pudiste revisar la propuesta" && tiene "solo si no responde"' "lista de seguimientos"
SID=$(grep -o 'name="id" value="[0-9]*"' "$P" | head -1 | grep -o '[0-9]*')
post "/?r=seguimientos" --data-urlencode "id=$SID"
ok 'tiene "Seguimiento cancelado" && tiene "0 programados"' "cancelar seguimiento"
get "/?r=reportes"
ok '[ "$CODIGO" = 200 ] && tiene "personas escribieron" && tiene "Mensajes por día" && tiene "Por persona del equipo" && tiene "Dimitry"' "reportes"
get "/?r=reportes&d=30"; ok 'tiene "Últimos 30 días" && tiene "class=\"activo\">Últimos 30"' "reportes de 30 días"
get "/?r=ia"
post "/?r=ia" --data-urlencode "conocimiento=Plan Pro: \$45 al mes"
ok 'tiene "Guardado. La IA usará" && tiene "Plan Pro: \$45 al mes"' "guardar lo que sabe la IA"
get "/?r=chat&c=$C"
ok 'tiene "Sugerir respuesta" && tiene "value=\"ia_resumir\""' "botones de IA en el chat"
post "/?r=chat&c=$C" --data-urlencode "accion=ia_sugerir"
ok 'tiene "La IA dejó un borrador" && tiene "El plan Pro cuesta"' "la IA deja el borrador en la caja"
post "/?r=chat&c=$C" --data-urlencode "accion=ia_resumir"
ok 'tiene "Resumen (IA)" && tiene "Siguiente paso"' "resumen de la IA"
get "/?r=ia"; ok 'tiene "Solo lo ve Tukán" && tiene "\$0,0004 de IA este mes" && tiene "Usa la IA compartida"' "Tukán ve el gasto de IA de la cuenta"

echo "== Idioma del cliente y traductor del chat (extra de IA)"
sqli() { PGPASSWORD="${PGPASSWORD:-}" psql -qtAc "$1" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}"; }
traducciones() { grep -c "TRADUCTOR_TUKAN_CHAT" "$SIM_LOG"; }
MSGEN='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"messages","value":{"messaging_product":"whatsapp","metadata":{"phone_number_id":"100"},"contacts":[{"profile":{"name":"Tom Smith"},"wa_id":"14155550123"}],"messages":[{"from":"14155550123","id":"wamid.WEBEN1","timestamp":"'$(date +%s)'","type":"text","text":{"body":"Hello, how much is the Pro plan please?"}}]}}]}]}'
ok '[ "$(webhook "$MSGEN")" = 200 ]' "escribe un cliente en inglés"
CT=$(sqli "SELECT id FROM contactos WHERE telefono = '14155550123'")
MT=$(sqli "SELECT id FROM mensajes WHERE contacto_id = $CT AND direccion = 'entra' ORDER BY id LIMIT 1")
ok '[ -n "$CT" ] && [ "$(sqli "SELECT idioma FROM contactos WHERE id = $CT")" = en ]' "queda guardado que habla inglés"
get "/?r=bandeja"
ok 'tiene "Tom Smith" && tiene "title=\"🇬🇧 Habla inglés\"" && tiene "id=\"filtro-idioma\""' "bandeja: bandera pequeña y filtro por idioma"
get "/?r=bandeja&i=en"; ok 'tiene "Tom Smith" && ! tiene "Ana Salón Quito"' "bandeja filtrada por inglés"
get "/?r=bandeja&i=es"; ok '! tiene "Tom Smith"' "bandeja filtrada por español"
N0=$(traducciones)
get "/?r=chat&c=$CT"
ok 'tiene "id=\"idioma-cliente\">🇬🇧 Habla inglés" && tiene "id=\"idioma-sel\"" && tiene "Detectar solo"' "chat: idioma en la cabecera y selector en la ficha"
ok 'tiene "Escribo en español, se envía en" && tiene "<option value=\"en\" selected>🇬🇧 inglés" && grep -q "name=\"traducir\" value=\"1\" id=\"traducir\" checked" "$P"' "chat: casilla activada (el cliente habla otro idioma)"
ok 'tiene "Traducción:" && tiene "\[ES\] Hello, how much is the Pro plan please?"' "al abrir el chat, el mensaje del cliente ya sale traducido (sin tocar Traducir)"
ok '[ "$(traducciones)" = $((N0+1)) ] && [ "$(sqli "SELECT traduccion_idioma FROM mensajes WHERE id = $MT")" = es ]' "una llamada a la IA y la traducción queda guardada"
get "/?r=chat&c=$CT"; ok '[ "$(traducciones)" = $((N0+1)) ]' "abrir el chat otra vez no vuelve a pagar la traducción"
post "/?r=chat&c=$CT" --data-urlencode "accion=traducir_mensaje" --data-urlencode "mensaje_id=$MT"
ok 'tiene "Traducción:" && tiene "\[ES\] Hello, how much is the Pro plan please?"' "tocar Traducir sigue funcionando"
post "/?r=chat&c=$CT" --data-urlencode "accion=traducir_mensaje" --data-urlencode "mensaje_id=$MT"
ok '[ "$(traducciones)" = $((N0+1)) ] && tiene "\[ES\] Hello"' "la segunda vez no vuelve a llamar a la IA"
ENV0=$(grep -c "/v24.0/100/messages" "$SIM_LOG")
post "/?r=chat&c=$CT" --data-urlencode "accion=enviar" --data-urlencode "texto=Hola, el plan Pro cuesta 45 al mes" --data-urlencode "traducir_hay=1" --data-urlencode "traducir=1"
ok 'tiene "Revisa la traducción" && tiene "Enviar traducción" && tiene "Enviar sin traducir" && tiene "\[EN\] Hola, el plan Pro cuesta 45 al mes"' "antes de enviar muestra la traducción para confirmar"
ok '[ "$(grep -c "/v24.0/100/messages" "$SIM_LOG")" = "$ENV0" ]' "todavía no se envió nada a Meta"
post "/?r=chat&c=$CT" --data-urlencode "accion=enviar_traducido" --data-urlencode "como=editar"
ok 'tiene "Cambia tu mensaje" && grep -q ">Hola, el plan Pro cuesta 45 al mes</textarea>" "$P"' "Editar: vuelve el texto original a la caja"
post "/?r=chat&c=$CT" --data-urlencode "accion=enviar" --data-urlencode "texto=Hola, el plan Pro cuesta 45 al mes" --data-urlencode "traducir_hay=1" --data-urlencode "traducir=1"
post "/?r=chat&c=$CT" --data-urlencode "accion=enviar_traducido" --data-urlencode "como=traduccion" --data-urlencode "traducido=[EN] Hi, the Pro plan is 45 a month"
ok 'tiene "Enviado" && tiene "Escrito en español:" && tiene "Hola, el plan Pro cuesta 45 al mes"' "envía la traducción y en el chat se ve lo que escribiste"
ok 'grep -q "\[EN\] Hi, the Pro plan is 45 a month" "$SIM_LOG" && ! grep -q "\"body\":\"Hola, el plan Pro cuesta 45" "$SIM_LOG"' "a Meta (al cliente) le llega el texto traducido"
ok '[ "$(sqli "SELECT original || '"'"'|'"'"' || original_idioma FROM mensajes WHERE contacto_id = $CT AND direccion = '"'"'sale'"'"' ORDER BY id DESC LIMIT 1")" = "Hola, el plan Pro cuesta 45 al mes|es" ]' "el mensaje enviado guarda el original"
post "/?r=chat&c=$CT" --data-urlencode "accion=enviar" --data-urlencode "texto=Hello, thank you for your message" --data-urlencode "traducir_hay=1" --data-urlencode "traducir=1"
ok 'tiene "Enviado" && ! tiene "Revisa la traducción"' "si ya está en su idioma (p. ej. la sugerencia de la IA) se envía sin gastar en traducir"
post "/?r=chat&c=$CT" --data-urlencode "accion=enviar" --data-urlencode "texto=Gracias, quedo atento" --data-urlencode "traducir_hay=1"
ok 'tiene "Enviado" && ! grep -q "name=\"traducir\" value=\"1\" id=\"traducir\" checked" "$P"' "sin la casilla se envía tal cual y se recuerda para este chat"
post "/?r=chat&c=$CT" --data-urlencode "accion=idioma" --data-urlencode "idioma=fr"
ok 'tiene "Idioma guardado" && tiene "Habla francés" && tiene "elegido a mano"' "cambiar el idioma a mano"
MSGEN2="${MSGEN//wamid.WEBEN1/wamid.WEBEN2}"
webhook "$MSGEN2" > /dev/null
ok '[ "$(sqli "SELECT idioma FROM contactos WHERE id = $CT")" = fr ]' "elegido a mano: no se cambia solo aunque escriba en inglés"
post "/?r=chat&c=$CT" --data-urlencode "accion=idioma" --data-urlencode "idioma="
ok 'tiene "se detectará solo" && [ "$(sqli "SELECT idioma_fijo FROM contactos WHERE id = $CT")" = f ]' "volver a Detectar solo"
sqli "UPDATE contactos SET idioma = 'en' WHERE id = $CT"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" -L -d "accion=idioma&idioma=it" "$W/?r=chat&c=$CT")
ok 'tiene "Intenta de nuevo" && [ "$(sqli "SELECT idioma FROM contactos WHERE id = $CT")" = en ]' "cambiar idioma sin csrf se rechaza"
N1=$(traducciones)
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" -L -d "accion=traducir_mensaje&mensaje_id=$MT" "$W/?r=chat&c=$CT")
ok 'tiene "Intenta de nuevo" && [ "$(traducciones)" = "$N1" ]' "traducir sin csrf se rechaza"
# (21 dic 2026) Kreyòl ayisyen: cliente de Haití que escribe en kreyòl
MSGHT='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"messages","value":{"messaging_product":"whatsapp","metadata":{"phone_number_id":"100"},"contacts":[{"profile":{"name":"Jean Ayiti"},"wa_id":"50956826994"}],"messages":[{"from":"50956826994","id":"wamid.WEBHT1","timestamp":"'$(date +%s)'","type":"text","text":{"body":"Bonjou! Mwen wè grafik pou live espò yo (tablo mak). Mwen ta renmen plis enfòmasyon"}}]}}]}]}'
ok '[ "$(webhook "$MSGHT")" = 200 ]' "escribe un cliente de Haití en kreyòl"
CH=$(sqli "SELECT id FROM contactos WHERE telefono = '50956826994'")
MH=$(sqli "SELECT id FROM mensajes WHERE contacto_id = $CH AND direccion = 'entra' ORDER BY id LIMIT 1")
ok '[ -n "$CH" ] && [ "$(sqli "SELECT idioma FROM contactos WHERE id = $CH")" = ht ]' "kreyòl: queda guardado que habla kreyòl"
get "/?r=chat&c=$CH"
ok 'tiene "🇭🇹 Habla criollo haitiano" && tiene "\[ES\] Bonjou" && tiene "<option value=\"ht\" selected>🇭🇹 kreyòl"' "kreyòl: al abrir el chat sale traducido y se envía en kreyòl"
post "/?r=chat&c=$CH" --data-urlencode "accion=traducir_mensaje" --data-urlencode "mensaje_id=$MH"
ok 'tiene "Traducción:" && tiene "\[ES\] Bonjou"' "kreyòl: traduce lo que escribe al español"
# (22 dic) kreyòl abreviado de chat: se traduce solo (antes la IA se quedaba sin margen y devolvía vacío)
MSGHT2="${MSGHT//wamid.WEBHT1/wamid.WEBHT2}"
MSGHT2="${MSGHT2//Bonjou! Mwen wè grafik pou live espò yo (tablo mak). Mwen ta renmen plis enfòmasyon/Mw bzwen kek bgy ki donk mw wèw tap ple de bgy football}"
webhook "$MSGHT2" > /dev/null
get "/?r=chat&c=$CH"
ok 'tiene "\[ES\] Mw bzwen kek bgy" && [ "$(sqli "SELECT idioma FROM contactos WHERE id = $CH")" = ht ]' "kreyòl abreviado: sale traducido solo al abrir el chat"
post "/?r=chat&c=$CH" --data-urlencode "accion=enviar" --data-urlencode "texto=Hola, con gusto te ayudo" --data-urlencode "traducir_hay=1" --data-urlencode "traducir=1" --data-urlencode "idioma_envio=ht"
ok 'tiene "Revisa la traducción" && tiene "Traducción al kreyòl" && tiene "\[HT\] Hola, con gusto te ayudo"' "kreyòl: contesta traducido al kreyòl"
ok 'grep -q "criollo haitiano" "$SIM_LOG"' "kreyòl: a la IA se le pide criollo haitiano"
post "/?r=chat&c=$CH" --data-urlencode "accion=enviar_traducido" --data-urlencode "como=traduccion" --data-urlencode "traducido=[HT] Bonjou, avek plezi"
ok 'tiene "Enviado" && grep -q "\[HT\] Bonjou, avek plezi" "$SIM_LOG"' "kreyòl: al cliente le llega en kreyòl"
# Elegir francés al enviar aunque se haya detectado español: se traduce y queda guardado
sqli "UPDATE contactos SET idioma = 'es', idioma_fijo = false WHERE id = $CH"
post "/?r=chat&c=$CH" --data-urlencode "accion=enviar" --data-urlencode "texto=Gracias por escribirnos" --data-urlencode "traducir_hay=1" --data-urlencode "traducir=1" --data-urlencode "idioma_envio=fr"
ok 'tiene "Traducción al francés" && tiene "\[FR\] Gracias por escribirnos" && [ "$(sqli "SELECT idioma || idioma_fijo::int FROM contactos WHERE id = $CH")" = fr1 ]' "elegir francés al enviar: traduce y queda guardado en el contacto"
post "/?r=chat&c=$CH" --data-urlencode "accion=enviar_traducido" --data-urlencode "como=original"
N1=$(traducciones)   # las traducciones de arriba (kreyòl y francés) no cuentan para la prueba de otra cuenta
get "/?r=reportes"; ok 'tiene "Conversaciones por idioma del cliente" && tiene "🇬🇧 Habla inglés" && tiene "traducir sus mensajes"' "reportes: conversaciones por idioma"
get "/?r=contactos&i=en"; ok 'tiene "Tom Smith" && tiene "🇬🇧 EN" && ! tiene "Ana Salón Quito"' "contactos: filtro e idioma de cada uno"
TIPO=$(curl -s -o "$P" -w '%{content_type}' -b "$J" "$W/?r=integraciones&bajar=contactos")
ok 'tiene "Idioma" && grep -q "14155550123;.*;en" "$P"' "exportar contactos con la columna Idioma"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Authorization: Bearer api_token_de_prueba_0123456789abcdef" -d '{"telefono":"0998888888","nombre":"Salón Bella","idioma":"pt"}' "$W/api.php?accion=contacto")
ok '[ "$CODIGO" = 200 ] && grep -q "\"idioma\":\"pt\"" "$P"' "API: guardar el idioma del contacto"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Authorization: Bearer api_token_de_prueba_0123456789abcdef" -d '{"telefono":"0998888888","idioma":"xx"}' "$W/api.php?accion=contacto")
ok '[ "$CODIGO" = 422 ] && grep -q "Idioma no válido" "$P"' "API: idioma no válido"
sqli "UPDATE contactos SET idioma = '', idioma_fijo = false WHERE telefono = '593998888888' OR telefono = '0998888888'"
# Otra cuenta (Salón Bella, sin el extra de IA): ve el idioma pero no traduce, y no toca los chats de Tukán
LBE=$(sqli "INSERT INTO lineas (empresa_id, nombre, phone_number_id) VALUES ($EMP, 'Bella prueba idioma', '777') RETURNING id" | head -1)
CBE=$(sqli "INSERT INTO contactos (linea_id, telefono, nombre, tipo, idioma) VALUES ($LBE, '14155550999', 'John Bella', 'cliente', 'en') RETURNING id" | head -1)
sqli "INSERT INTO mensajes (linea_id, contacto_id, direccion, tipo, texto, origen, estado) VALUES ($LBE, $CBE, 'entra', 'texto', 'Hello, do you have time today?', 'cliente', 'recibido')" > /dev/null
J="$BELLA_J"
seguir "/?r=chat&c=$CBE"
ok 'tiene "🇬🇧 Habla inglés" && tiene "Con el extra de IA traduces los mensajes con un toque" && ! tiene "value=\"traducir_mensaje\"" && ! tiene "name=\"traducir\""' "sin el extra de IA: se ve el idioma, pero sin botones de traducir"
post "/?r=chat&c=$CBE" --data-urlencode "accion=traducir_mensaje" --data-urlencode "mensaje_id=$MT"
ok 'tiene "Con el extra de IA traduces" && [ "$(sqli "SELECT count(*) FROM mensajes WHERE contacto_id = $CBE AND traduccion <> '"'"''"'"'")" = 0 ]' "sin el extra de IA no se puede traducir"
get "/?r=chat&c=$CBE"
post "/?r=chat&c=$CT" --data-urlencode "accion=idioma" --data-urlencode "idioma=it"
ok '[ "$(sqli "SELECT idioma || idioma_fijo::int FROM contactos WHERE id = $CT")" = en0 ]' "otra cuenta no puede cambiar el idioma de un contacto de Tukán"
get "/?r=chat&c=$CBE"
post "/?r=chat&c=$CT" --data-urlencode "accion=traducir_mensaje" --data-urlencode "mensaje_id=$MT"
ok '[ "$(sqli "SELECT traduccion_idioma FROM mensajes WHERE id = $MT")" = es ] && [ "$(traducciones)" = "$N1" ]' "otra cuenta no puede traducir mensajes de Tukán"
J="$TUKAN_J"
sqli "DELETE FROM lineas WHERE id = $LBE; DELETE FROM contactos WHERE id = $CT" > /dev/null
get "/?r=enlaces"
post "/?r=enlaces" --data-urlencode "accion=crear" --data-urlencode "nombre=Volante" --data-urlencode "texto=Hola, vi el volante"
ok 'tiene "Enlace creado" && tiene "w.php?c=" && tiene "data-qr=" && tiene "boton.js" && tiene "qrcode.js"' "crear enlace con QR y botón web"
COD=$(grep -o 'w.php?c=[a-z2-9]*' "$P" | head -1 | sed 's/.*c=//')
DESTINO=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$W/w.php?c=$COD")
ok '[ "$DESTINO" = "302 https://wa.me/593983662181?text=Hola%2C%20vi%20el%20volante" ]' "el enlace corto abre WhatsApp"
get "/?r=enlaces"; ok 'tiene ">1 clic<"' "cuenta el clic"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' "$W/w.php?c=noexis")
ok '[ "$CODIGO" = 404 ]' "enlace que no existe"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/boton.js"); ok '[ "$CODIGO" = 200 ] && tiene "data-enlace"' "botón para la web"
TIPO=$(curl -s -o "$P" -w '%{content_type}' -b "$J" "$W/?r=integraciones&bajar=contactos")
ok '[ "$TIPO" = "text/csv; charset=utf-8" ] && tiene "Teléfono;Nombre" && tiene "593991111111"' "descargar contactos para Excel"
TIPO=$(curl -s -o "$P" -w '%{content_type}' -b "$J" "$W/?r=integraciones&bajar=mensajes&d=30")
ok '[ "$TIPO" = "text/csv; charset=utf-8" ] && tiene "Fecha;Teléfono"' "descargar mensajes"
get "/?r=integraciones"
post "/?r=integraciones" --data-urlencode "accion=guardar" --data-urlencode "url=https://127.0.0.1/robar"
ok 'tiene "red interna"' "no deja avisar a la red interna del servidor"
post "/?r=integraciones" --data-urlencode "accion=guardar" --data-urlencode "url=http://hook.ejemplo.com/x"
ok 'tiene "debe empezar con https"' "solo https"
get "/?r=mas"; ok 'tiene "r=embudo" && tiene "r=seguimientos" && tiene "r=reportes" && tiene "r=ia" && tiene "r=enlaces" && tiene "r=integraciones" && tiene "r=conexiones"' "Más con todos los módulos"
echo "== Conexiones salientes (módulo E)"
get "/?r=conexiones"; ok '[ "$CODIGO" = 200 ] && tiene "Conexiones salientes" && tiene "Nuevo destino"' "pantalla de conexiones salientes"
post "/?r=conexiones" --data-urlencode "accion=crear" --data-urlencode "nombre=Malo" --data-urlencode "url=https://127.0.0.1/robar" --data-urlencode "eventos[]=llamada"
ok 'tiene "red interna"' "conexiones: no deja avisar a la red interna"
post "/?r=conexiones" --data-urlencode "accion=crear" --data-urlencode "nombre=Malo" --data-urlencode "url=http://8.8.8.8/x" --data-urlencode "eventos[]=llamada"
ok 'tiene "debe empezar con https"' "conexiones: solo https"
post "/?r=conexiones" --data-urlencode "accion=crear" --data-urlencode "nombre=Make pedidos" --data-urlencode "url=https://8.8.8.8/hook" --data-urlencode "eventos[]=pedido_pagado" --data-urlencode "eventos[]=llamada"
ok 'tiene "Make pedidos" && tiene "whsec_" && tiene "no se vuelve a mostrar"' "conexiones: crea un destino y muestra la clave una vez"
get "/?r=conexiones"; ok 'tiene "Make pedidos" && ! tiene "whsec_" && tiene "Enviar prueba"' "conexiones: la clave no se vuelve a ver"
entrar luis@tukan.com "$CLAVE_LUIS"
get "/?r=conexiones"; ok '[ "$CODIGO" = 302 ]' "el agente no abre conexiones salientes"
get "/?r=reportes"; ok '[ "$CODIGO" = 302 ]' "el agente no abre reportes"
get "/?r=integraciones&bajar=contactos"; ok '[ "$CODIGO" = 302 ]' "el agente no descarga los contactos"
seguir "/?r=embudo"; ok 'tiene "Embudo de ventas"' "el agente sí usa el embudo"
get "/?r=mas"; ok 'tiene "r=seguimientos" && ! tiene "r=reportes" && ! tiene "r=integraciones"' "Más del agente sin lo de administrador"
J="$TUKAN_J"

echo "== Panel Tukán Central"
tokenCentral() { TIPO="$1" php -r '$b = fn($s) => rtrim(strtr(base64_encode($s), "+/", "-_"), "="); $n = time();
  $p = $b(json_encode(["v"=>1,"tipo"=>getenv("TIPO"),"inst"=>"tuwhatsapp","email"=>"dimi@tukanec.com","nombre"=>"Dimitry","iat"=>$n,"exp"=>$n+60,"nonce"=>bin2hex(random_bytes(16))]));
  echo $p . "." . $b(hash_hmac("sha256", $p, str_repeat("a1", 32), true));'; }
T=$(tokenCentral estado)
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/tukan_central.php?accion=estado&t=$T")
ok '[ "$CODIGO" = 200 ] && grep -q "\"producto\":\"tuwhatsapp\"" "$P" && grep -q "\"negocios\":{\"total\":1" "$P"' "estado para el panel central"
ok 'grep -q "\"protocolo_max\":2" "$P"' "estado dice que ya habla el protocolo v2"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/tukan_central.php?accion=estado&t=$T")
ok '[ "$CODIGO" = 401 ] && grep -q "ya se usó" "$P" && grep -q "\"codigo\":\"nonce\"" "$P"' "el mismo enlace no sirve dos veces (con codigo)"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/tukan_central.php?accion=capacidades")
ok '[ "$CODIGO" = 405 ] && grep -q "\"codigo\":\"invalido\"" "$P"' "acción v2 por GET -> 405 invalido"
# Pedido v2 como lo hace el panel: POST, JSON y el token (con bh) en la cabecera X-Tukan-Token
pedirV2() { CUERPO="$2" TIPO="$1" php -r '$b = fn($s) => rtrim(strtr(base64_encode($s), "+/", "-_"), "="); $n = time(); $t = getenv("TIPO");
  $p = $b(json_encode(["v"=>2,"tipo"=>$t,"inst"=>"tuwhatsapp","email"=>"dimi@tukanec.com","nombre"=>"Dimitry","rol"=>"dueno","iat"=>$n,"exp"=>$n+($t==="ejecutar"?30:60),
       "nonce"=>bin2hex(random_bytes(16)),"bh"=>$b(hash("sha256", getenv("CUERPO"), true))]));
  echo $p . "." . $b(hash_hmac("sha256", $p, str_repeat("a1", 32), true));' > "$P.t"
  CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Content-Type: application/json; charset=utf-8" -H "X-Tukan-Token: $(cat "$P.t")" --data-binary "$2" "$W/tukan_central.php?accion=$1"); }
pedirV2 capacidades '{}'
ok '[ "$CODIGO" = 200 ] && grep -q "\"protocolo\":2" "$P" && grep -q "\"crear_demo\"" "$P" && grep -q "\"dias_prueba_max\":90" "$P"' "capacidades v2 por HTTP"
DEMO='{"operacion_id":"0123456789abcdef0123456789abcdef","accion":"crear_demo","datos":{"nombre":"Demo Web","contacto_nombre":"Rosa Web","email":"rosa@demoweb.ec","telefono":"0991112233","plan":null,"dias":7,"enviar_correo":false,"extra":{}}}'
pedirV2 ejecutar "$DEMO"
ok '[ "$CODIGO" = 200 ] && grep -q "\"clave\":\"[a-z0-9-]\{14\}\"" "$P" && grep -q "\"origen\":\"central\"" "$P"' "crear demo desde el panel (HTTP)"
DEMO_ID=$(grep -o '"cliente_id":"[0-9]*"' "$P" | head -1 | grep -o '[0-9]*')
pedirV2 ejecutar "$DEMO"
ok '[ "$CODIGO" = 200 ] && grep -q "\"repetida\":true" "$P" && grep -q "\"clave\":null" "$P"' "crear demo repetido: sin clave"
pedirV2 clientes '{"estados":["prueba"]}'
ok '[ "$CODIGO" = 200 ] && grep -q "Demo Web" "$P"' "la demo sale en clientes"
J="$(mktemp)"
T=$(tokenCentral sso)
seguir "/tukan_central.php?accion=sso&t=$T"
ok 'tiene "Clientes de Tukán" && tiene "← Panel Tukán" && tiene "Entraste desde el Panel Tukán Central"' "entrar con un toque desde el panel central"
seguir "/tukan_central.php?accion=sso&t=$T"
ok 'tiene "No se pudo entrar" && tiene "ya se usó"' "enlace de entrada repetido"
CODIGO=$(curl -s -D - -o /dev/null "$W/tukan_central.php?accion=sso&t=$T" | grep -i -c "X-Tukan-Codigo: nonce")
ok '[ "$CODIGO" = 1 ]' "el SSO repetido trae la cabecera X-Tukan-Codigo"
tokenIr() { IR="$1" php -r '$b = fn($s) => rtrim(strtr(base64_encode($s), "+/", "-_"), "="); $n = time();
  $p = $b(json_encode(["v"=>1,"tipo"=>"sso","inst"=>"tuwhatsapp","email"=>"dimi@tukanec.com","nombre"=>"Dimitry","iat"=>$n,"exp"=>$n+60,"nonce"=>bin2hex(random_bytes(16)),"ir"=>getenv("IR")]));
  echo $p . "." . $b(hash_hmac("sha256", $p, str_repeat("a1", 32), true));'; }
J="$(mktemp)"
seguir "/tukan_central.php?accion=sso&t=$(tokenIr "/?r=cliente&id=$DEMO_ID")"
ok 'tiene "Demo Web" && tiene "Plan y extras"' "SSO con enlace directo a la ficha del cliente"
ok 'tiene "Desde el Panel Tukán Central" && tiene "Demo creada: Demo Web" && tiene "Dimitry &lt;dimi@tukanec.com&gt;"' "la ficha muestra lo que hizo el panel"
J="$(mktemp)"
CODIGO=$(curl -s -D - -o /dev/null -b "$J" -c "$J" "$W/tukan_central.php?accion=sso&t=$(tokenIr "//malo.com")" | grep -i "^Location:" | tr -d '\r')
ok '[ "$CODIGO" = "Location: /?r=clientes" ]' "SSO con ir malo va al inicio"
seguir "/?r=clientes"; ok 'tiene "El enlace directo no era válido"' "y avisa que el enlace no era válido"

echo "== Catálogo, cobros, carrito y cotización"
J="$TUKAN_J"
get "/?r=catalogo"
ok '[ "$CODIGO" = 200 ] && tiene "Todavía no hay productos" && tiene "Subir muchos productos con Excel"' "catálogo vacío"
F="$(mktemp --suffix=.jpg)"; printf '\xff\xd8\xff\xe0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00' > "$F"; head -c 300 /dev/zero >> "$F"
CODIGO=$(curl -s -L -o "$P.2" -w '%{http_code}' -b "$J" -c "$J" -F "csrf=$(csrf)" -F "accion=guardar" -F "nombre=Plan TuSalón" -F "precio=29,90" -F "stock=" \
         -F "codigo=TS-1" -F "descripcion=Agenda y caja para peluquerías" -F "activo=1" -F "foto=@$F;filename=tusalon.jpg" "$W/?r=catalogo"); mv "$P.2" "$P"
ok 'tiene "Producto guardado" && tiene "Plan TuSalón" && tiene "\$29,90" && tiene "r=foto_producto"' "crear producto con foto"
FID=$(grep -o 'r=foto_producto&amp;id=[0-9]*' "$P" | head -1 | grep -o '[0-9]*$')
TIPO=$(curl -s -o /dev/null -w '%{content_type}' -b "$J" "$W/?r=foto_producto&id=$FID"); ok '[ "$TIPO" = "image/jpeg" ]' "se ve la foto del producto"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -b "$BELLA_J" "$W/?r=foto_producto&id=$FID"); ok '[ "$CODIGO" != 200 ]' "otro cliente no ve la foto"
post "/?r=catalogo" --data-urlencode "accion=guardar" --data-urlencode "nombre=Plan TuGuardería" --data-urlencode "precio=abc"
ok 'tiene "no es un número"' "precio con letras no se acepta"
CSV="$(mktemp --suffix=.csv)"; printf 'nombre;precio;stock;codigo;descripcion\nPlan TuEvento;35;2;TE-1;Salones de eventos\n' > "$CSV"
get "/?r=catalogo"
CODIGO=$(curl -s -L -o "$P.2" -w '%{http_code}' -b "$J" -c "$J" -F "csrf=$(csrf)" -F "accion=importar" -F "archivo=@$CSV;filename=productos.csv" "$W/?r=catalogo"); mv "$P.2" "$P"
ok 'tiene "1 productos nuevos" && tiene "Plan TuEvento" && tiene "stock 2"' "subir productos con CSV"
PID=$(grep -o 'r=catalogo&amp;editar=[0-9]*' "$P" | head -1 | grep -o '[0-9]*$')
get "/?r=catalogo&editar=$PID"; ok 'tiene "Cambiar producto"' "editar producto"
get "/?r=cobros"
post "/?r=cobros" --data-urlencode "negocio_ruc=1793135099001" --data-urlencode "iva_pct=15" --data-urlencode "negocio_direccion=Quito" --data-urlencode "cotizacion_dias=10" \
     --data-urlencode "pago_transferencia=Banco Pichincha 2201" --data-urlencode "pago_enlace=https://pay.ejemplo.com/{total}" --data-urlencode "payphone_token=" --data-urlencode "payphone_store="
ok 'tiene "Guardado" && tiene "value=\"1793135099001\"" && tiene "Banco Pichincha 2201"' "guardar cobros"
post "/?r=cobros" --data-urlencode "pago_enlace=http://malo.com" --data-urlencode "iva_pct=0"
ok 'tiene "debe empezar con https"' "el enlace de pago debe ser https"
get "/?r=chat&c=$C"
ok 'tiene "Carrito y cotización" && tiene "Plan TuSalón"' "el chat tiene carrito con los productos"
TS=$(grep -o '<option value="[0-9]*">Plan TuSalón' "$P" | head -1 | grep -o '[0-9]*')
post "/?r=chat&c=$C" --data-urlencode "accion=carrito_agregar" --data-urlencode "producto_id=$TS" --data-urlencode "cantidad=2"
ok 'tiene "Agregado al carrito. Total \$68,77" && tiene "2 x <!--notr-->Plan TuSalón"' "agregar al carrito desde el chat (con IVA)"
post "/?r=chat&c=$C" --data-urlencode "accion=carrito_resumen"
ok 'tiene "Resumen enviado"' "mandar resumen del pedido"
ok 'grep -q "pay.ejemplo.com.\{1,2\}68.77" "$SIM_LOG"' "el resumen lleva el enlace de pago con el total"
post "/?r=chat&c=$C" --data-urlencode "accion=carrito_cotizacion"
ok 'tiene "Cotización enviada"' "mandar cotización en PDF"
ok 'grep -q "Cotizacion-0000[0-9].pdf" "$SIM_LOG" && grep -q "application.\{1,2\}pdf" "$SIM_LOG"' "Meta recibió el PDF"
post "/?r=chat&c=$C" --data-urlencode "accion=enviar_producto" --data-urlencode "producto_id=$TS"
ok 'tiene "Producto enviado" && tiene "Plan TuSalón"' "mandar un producto con foto"
post "/?r=chat&c=$C" --data-urlencode "accion=enviar_catalogo"
ok 'tiene "Catálogo enviado"' "mandar el catálogo para elegir"
get "/?r=pedidos"
ok 'tiene "Pedidos" && tiene "Carrito" && tiene "\$68,77"' "lista de pedidos"
PED=$(grep -o 'r=pedido&amp;id=[0-9]*' "$P" | head -1 | grep -o '[0-9]*$')
get "/?r=pedido&id=$PED"
ok 'tiene "Pedido #" && tiene "Confirmar (pendiente de pago)" && tiene "Descargar PDF"' "ficha del pedido"
post "/?r=pedido&id=$PED" --data-urlencode "accion=libre" --data-urlencode "nombre=Instalación" --data-urlencode "precio=10"
ok 'tiene "Agregado" && tiene "Instalación"' "agregar algo fuera del catálogo"
post "/?r=pedido&id=$PED" --data-urlencode "accion=estado" --data-urlencode "estado=pendiente"
ok 'tiene "Pendiente de pago" && tiene "Marcar pagado"' "confirmar el pedido"
post "/?r=pedido&id=$PED" --data-urlencode "accion=estado" --data-urlencode "estado=pagado"
ok 'tiene "Pedido: Pagado" && tiene "Pagado el"' "marcar pagado"
get "/?r=chat&c=$C"; ok 'tiene "value=\"ganado\" selected"' "pagado: el embudo pasa a Ganado"

echo "== Factura electrónica con TuFactura (extra facturacion, con TuFactura SIMULADO)"
TFDIR="$(mktemp -d)"
TF_SIM_DIR="$TFDIR" php -S 127.0.0.1:${TF_PUERTO:-8291} tests/tufactura_simulado.php > /dev/null 2>&1 & TFSIM=$!
sleep 0.4
get "/?r=pedido&id=$PED"; ok 'tiene "Conoce TuFactura" && ! tiene "facturar_origen"' "pedido pagado con el extra apagado: solo el enlace para conocer TuFactura"
get "/?r=tufactura"; ok '[ "$CODIGO" = 200 ] && tiene "TuFactura" && ! tiene "value=\"conectar\""' "pantalla apagada: explica TuFactura, sin conectar"
get "/?r=mas"; ok 'tiene "r=tufactura" && tiene "Factura electrónica"' "Más: enlace a la factura electrónica"
psql -qtAc "UPDATE empresas SET modulos = 'facturacion' WHERE id = 1" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}" > /dev/null
get "/?r=tufactura"; ok 'tiene "value=\"conectar\""' "encendido: el administrador puede conectar la clave"
post "/?r=tufactura" --data-urlencode "tf_accion=conectar" --data-urlencode "clave=tf_$(printf 'd4%.0s' $(seq 20))" --data-urlencode "url=http://127.0.0.1:${TF_PUERTO:-8291}"
ok 'tiene "Conectado con TuFactura" && tiene "EMPRESA DE PRUEBA" && ! tiene "d4d4d4d4d4d4d4d4"' "conecta con TuFactura y la clave no se muestra"
get "/?r=pedido&id=$PED"; ok 'tiene "facturar_origen"' "pedido pagado: botón Facturar"
post "/?r=tufactura&volver=$PED" --data-urlencode "tf_accion=facturar_origen" --data-urlencode "origen=pedido" --data-urlencode "origen_id=$PED"
ok 'tiene "Pedido #" && tiene "autorizada" && tiene "001-002-"' "facturar desde el pedido: vuelve al pedido con la factura autorizada"
FID=$(grep -o 'r=tufactura&amp;pdf=[0-9]*' "$P" | head -1 | grep -o '[0-9]*$')
TIPO=$(curl -s -o "$P" -w '%{content_type}' -b "$J" "$W/?r=tufactura&pdf=$FID")
ok '[ "$TIPO" = "application/pdf" ] && head -c 5 "$P" | grep -q "%PDF"' "baja el PDF de la factura"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -b "$BELLA_J" "$W/?r=tufactura&pdf=$FID"); ok '[ "$CODIGO" != 200 ]' "otro cliente no baja esa factura"
psql -qtAc "UPDATE empresas SET modulos = '' WHERE id = 1" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}" > /dev/null
kill $TFSIM 2>/dev/null; rm -rf "$TFDIR"
TIPO=$(curl -s -o "$P" -w '%{content_type}' -b "$J" "$W/?r=cotizacion&id=$PED")
ok '[ "$TIPO" = "application/pdf" ] && head -c 8 "$P" | grep -q "%PDF-1.4"' "descargar la cotización en PDF"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -b "$BELLA_J" "$W/?r=cotizacion&id=$PED"); ok '[ "$CODIGO" = 302 ]' "otro cliente no descarga la cotización"
post "/?r=cobros" --data-urlencode "iva_pct=0" --data-urlencode "pago_enlace=" --data-urlencode "pago_transferencia="

echo "== Cobro con tarjeta (Plux)"
SQL() { PGPASSWORD="${PGPASSWORD:-}" psql -tAc "$1" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}"; }
LID=$(SQL "SELECT id FROM lineas ORDER BY id LIMIT 1")
get "/?r=cobros"
ok 'tiene "Cómo inscribirte en Plux" && tiene "plux.ec/contactos" && tiene "Datos para darle a Plux"' "guía para inscribirse en Plux"
ok 'tiene "https://whatsapp.ejemplo.com/plux.php" && tiene "tukan$LID" && tiene "https://whatsapp.ejemplo.com/pagar.php</code> (una por pedido)\|https://whatsapp.ejemplo.com/pagar.php?p=" && tiene "<b>sin parámetros</b>: <code>https://whatsapp.ejemplo.com/pagar.php</code>"' "datos técnicos para Plux (aviso de pago y regreso 3DS)"
CLAVE_AVISO=$(SQL "SELECT plux_aviso FROM lineas WHERE id = $LID")
ok 'tiene "$CLAVE_AVISO" && [ ${#CLAVE_AVISO} = 32 ]' "clave del aviso de pago creada"
post "/?r=cobros" --data-urlencode "iva_pct=0" --data-urlencode "plux_llave=no sirve"
ok 'tiene "llave pública de Plux no es válida"' "llave pública mala: avisa y no guarda"
get "/?r=cobros"
post "/?r=cobros" --data-urlencode "iva_pct=0" --data-urlencode "pago_transferencia=Banco Pichincha 2201" --data-urlencode "cobro_tarjeta=plux" \
     --data-urlencode "plux_establecimiento=EST-123" --data-urlencode "plux_cliente=cliente_plux_prueba" --data-urlencode "plux_clave=clave_plux_prueba" \
     --data-urlencode "plux_llave=$(cat "$PLUX_PUB")" --data-urlencode "plux_ambiente=sandbox"
ok 'tiene "Guardado" && tiene "Plux conectado en <b>pruebas</b>" && tiene "value=\"plux\" selected" && ! tiene "clave_plux_prueba"' "conectar Plux (en pruebas), la clave no se muestra"
get "/?r=chat&c=$C"
post "/?r=chat&c=$C" --data-urlencode "accion=carrito_agregar" --data-urlencode "producto_id=$TS" --data-urlencode "cantidad=1"
post "/?r=chat&c=$C" --data-urlencode "accion=carrito_resumen"
ok 'tiene "Resumen enviado" && grep -q "whatsapp.ejemplo.com.\{1,2\}pagar.php?p=[a-f0-9]\{32\}" "$SIM_LOG"' "el resumen lleva la página de pago de Plux"
TOK=$(SQL "SELECT pago_token FROM pedidos WHERE metodo = 'plux' ORDER BY id DESC LIMIT 1")
PG=$(SQL "SELECT id FROM pedidos WHERE pago_token = '$TOK'")
PJ="$(mktemp)"   # cookies del comprador (otro navegador)
pagina() { CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$PJ" -c "$PJ" "$W/pagar.php?$1"); }
pagar() { CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$PJ" -c "$PJ" -H "Content-Type: application/json" --data-binary "$1" "$W/pagar.php"); }
csrfp() { grep -o 'data-csrf="[a-f0-9]*"' "$P" | head -1 | sed 's/.*="//;s/"$//'; }
pagina "p=$TOK"
ok '[ "$CODIGO" = 200 ] && tiene "Pagar pedido #" && tiene "Total a pagar" && tiene "\$29,90" && tiene "Modo de pruebas de Plux" && tiene "BEGIN PUBLIC KEY" && tiene "crypto-js.min.js"' "página de pago con el valor exacto y el formulario"
ok '! tiene "Recordar llamar" && ! tiene "593991111111"' "la página de pago no muestra datos del chat"
pagina "p=00000000000000000000000000000000"; ok '[ "$CODIGO" = 404 ] && tiene "no existe"' "enlace de pago que no existe"
pagina "p=$TOK"; CS=$(csrfp)
pagar "$(php tests/plux_tarjeta.php "$PLUX_PUB" "$TOK" malo 4540639936908783)"
ok '[ "$CODIGO" = 400 ] && tiene "Recárgala"' "sin la clave de la página (csrf) no cobra"
pagar "$(php tests/plux_tarjeta.php "$PLUX_PUB" "$TOK" "$CS" 4111111111111111)"
ok 'tiene "\"status\":\"failed\"" && tiene "Tu banco no aprobó el pago"' "tarjeta rechazada: mensaje claro"
ok '[ "$(SQL "SELECT estado || plux_paso FROM pedidos WHERE id = $PG")" = carritofallido ]' "rechazada: el pedido sigue abierto"
pagar "$(php tests/plux_tarjeta.php "$PLUX_PUB" "$TOK" "$CS" 36417200103608)"
ok 'tiene "\"status\":\"otp_required\"" && tiene "OTP-1"' "el banco pide el código (OTP)"
pagar "$(php tests/plux_tarjeta.php "$PLUX_PUB" "$TOK" "$CS" 36417200103608 999999)"
ok 'tiene "otp_incorrecto"' "código OTP incorrecto"
pagar "$(php tests/plux_tarjeta.php "$PLUX_PUB" "$TOK" "$CS" 36417200103608 123456)"
ok 'tiene "\"status\":\"success\"" && tiene "r=ok"' "con el código OTP correcto: aprobado"
ok '[ "$(SQL "SELECT estado || '"'"' '"'"' || metodo || '"'"' '"'"' || plux_paso FROM pedidos WHERE id = $PG")" = "pagado plux pagado" ]' "el pedido queda Pagado con Plux"
ok 'grep -q "Recibimos tu pago de \$29,90" "$SIM_LOG"' "al cliente le llega la confirmación por WhatsApp"
U=$(tail -1 "$PLUX_LOG")
ok 'echo "$U" | grep -q "\"auth_ok\":true" && echo "$U" | grep -q "\"clave_ok\":true" && echo "$U" | grep -q "\"tarjeta_ok\":true" && echo "$U" | grep -q "\"establecimiento_ok\":true"' "Plux recibió la tarjeta bien cifrada y las credenciales del negocio"
ok 'echo "$U" | grep -q "\"retorno_limpio\":true" && echo "$U" | grep -q "\"monto\":29.9" && echo "$U" | grep -q "\"con_iva\":false" && echo "$U" | grep -q "\"descripcion\":\"WT-$PG Pedido #"' "regreso 3DS sin parámetros, valor final y referencia del pedido"
ok '[ "$(SQL "SELECT count(*) FROM pedidos WHERE plux_respuesta LIKE '"'"'%36417200103608%'"'"' OR plux_respuesta LIKE '"'"'%4540639936908783%'"'"'")" = 0 ] && ! grep -q "36417200103608" /tmp/tuwa_err.log 2>/dev/null' "el número de la tarjeta no se guarda"
pagina "p=$TOK"; ok 'tiene "ya está pagado" && ! tiene "plux-caja"' "pagado: la página ya no pide la tarjeta"
pagar "$(php tests/plux_tarjeta.php "$PLUX_PUB" "$TOK" "$CS" 4540639936908783)"
ok 'tiene "\"status\":\"success\""' "pagar dos veces no cobra otra vez"
ok '[ "$(grep -c "\"ruta\":\"pago\"" "$PLUX_LOG")" = 4 ]' "a Plux solo llegaron los 4 cobros de verdad"
get "/?r=pedido&id=$PG"; ok 'tiene "Pagado con tarjeta por Plux" && tiene "transacción FALSO-"' "en la ficha del pedido se ve el pago con tarjeta"
ok '! grep -q "<textarea[^>]*><!--notr" "$P"' "las notas no muestran marcas raras"
get "/?r=chat&c=$C"; ok '! grep -q "<textarea[^>]*><!--notr" "$P" && grep -q "<textarea name=\"notas\" rows=\"3\"" "$P"' "notas del chat sin marcas raras"

echo "== Plux: validación 3D Secure del banco"
get "/?r=chat&c=$C"
post "/?r=chat&c=$C" --data-urlencode "accion=carrito_agregar" --data-urlencode "producto_id=$TS" --data-urlencode "cantidad=1"
post "/?r=chat&c=$C" --data-urlencode "accion=carrito_resumen"
TOK2=$(SQL "SELECT pago_token FROM pedidos WHERE metodo = 'plux' AND estado = 'carrito' ORDER BY id DESC LIMIT 1")
pagina "p=$TOK2"; CS=$(csrfp)
pagar "$(php tests/plux_tarjeta.php "$PLUX_PUB" "$TOK2" "$CS" 5555555555554444)"
ok 'tiene "3ds_required" && tiene "/banco?ref="' "el banco pide validación 3DS"
BANCO=$(php -r '$j = json_decode(file_get_contents($argv[1]), true); echo $j["detail"]["url"];' "$P")
VUELTA=$(curl -s -o /dev/null -w '%{redirect_url}' "$BANCO")
ok 'echo "$VUELTA" | grep -q "^https://whatsapp.ejemplo.com/pagar.php?pti="' "el banco vuelve a la página de pago sin nuestros parámetros"
CODIGO=$(curl -s -o "$P" -w '%{http_code} %{redirect_url}' "$W/pagar.php?${VUELTA#*\?}")
ok 'echo "$CODIGO" | grep -q "^400" && tiene "No pudimos reconocer tu pedido"' "volver del banco en otro navegador: no se aplica a ciegas"
CODIGO=$(curl -s -o "$P" -w '%{http_code} %{redirect_url}' -b "$PJ" -c "$PJ" "$W/pagar.php?${VUELTA#*\?}")
ok 'echo "$CODIGO" | grep -q "^303 .*p=$TOK2.*r=ok"' "volver del banco: aprobado"
ok '[ "$(SQL "SELECT estado FROM pedidos WHERE pago_token = '"'"'$TOK2'"'"'")" = pagado ]' "pagado después de la validación 3DS"

echo "== Plux: aviso de pago (webhook)"
get "/?r=chat&c=$C"
post "/?r=chat&c=$C" --data-urlencode "accion=carrito_agregar" --data-urlencode "producto_id=$TS" --data-urlencode "cantidad=2"
post "/?r=chat&c=$C" --data-urlencode "accion=carrito_resumen"
PG3=$(SQL "SELECT id FROM pedidos WHERE metodo = 'plux' AND estado = 'carrito' ORDER BY id DESC LIMIT 1")
TOT3=$(SQL "SELECT total FROM pedidos WHERE id = $PG3")
avisoplux() { curl -s -o "$P" -w '%{http_code}' -u "$1" -H "Content-Type: application/json" --data-binary "$2" "$W/plux.php"; }
ok '[ "$(curl -s -o /dev/null -w "%{http_code}" "$W/plux.php")" = 405 ]' "el aviso de pago solo acepta POST"
ok '[ "$(avisoplux "tukan$LID:mala" "{\"state\":\"PAGADO\",\"description\":\"WT-$PG3\"}")" = 401 ]' "aviso de pago con clave mala"
ok '[ "$(avisoplux "tukan$LID:$CLAVE_AVISO" "{\"state\":\"PAGADO\",\"description\":\"WT-$PG3\",\"amount\":\"1.00\"}")" = 409 ]' "aviso con otro valor: no se aplica"
ok '[ "$(avisoplux "tukan$LID:$CLAVE_AVISO" "{\"state\":\"PAGADO\",\"description\":\"WT-$PG3 Pedido\",\"amount\":\"$TOT3\",\"id_transaccion\":\"PX-77\"}")" = 200 ] && tiene "\"resultado\":\"pagado\""' "aviso PAGADO: el pedido pasa a Pagado"
ok '[ "$(SQL "SELECT estado || '"'"' '"'"' || plux_transaccion FROM pedidos WHERE id = $PG3")" = "pagado PX-77" ]' "queda con el número de transacción de Plux"
ok '[ "$(avisoplux "cliente_plux_prueba:clave_plux_prueba" "{\"state\":\"PAGADO\",\"id_transaccion\":\"PX-77\"}")" = 200 ] && tiene "ya_estaba_pagado"' "aviso repetido (con las credenciales de Plux): no hace nada"
pagina "p=$(SQL "SELECT pago_token FROM pedidos WHERE id = $PG3")"; ok 'tiene "ya está pagado"' "la página dice que ya está pagado"
get "/?r=cobros"
post "/?r=cobros" --data-urlencode "iva_pct=0" --data-urlencode "pago_transferencia=" --data-urlencode "quitar_plux=1" --data-urlencode "cobro_tarjeta="
ok 'tiene "Guardado" && ! tiene "Plux conectado"' "quitar Plux"

echo "== Chatbots"
get "/?r=flujos"; ok 'tiene "Todavía no tienes chatbots"' "chatbots vacío"
post "/?r=flujos" --data-urlencode "nombre=Bienvenida" --data-urlencode "disparador=palabras" --data-urlencode "palabras=hola, info"
ok 'tiene "Chatbot creado con un ejemplo" && tiene "Paso 1" && tiene "Paso 3" && tiene "Ver productos"' "crear chatbot con ejemplo"
FL=$(grep -o 'name="csrf"' "$P" | head -1 >/dev/null; PGPASSWORD="${PGPASSWORD:-}" psql -tAc "SELECT id FROM flujos ORDER BY id DESC LIMIT 1" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}")
post "/?r=flujo&id=$FL" --data-urlencode "accion=probar" --data-urlencode "entradas=$(printf 'hola\n2')"
ok 'tiene "Soy el asistente de Tukán ventas" && tiene "en un momento te atiende una persona" && tiene "Aquí pasa a una persona"' "probar el chatbot sin mandar nada"
get "/?r=flujo&id=$FL"
ok 'tiene "En otros idiomas" && tiene "(sale en español)" && sin_notr_en_campos' "el chatbot de ejemplo viene sin traducciones (se escriben o se traducen cuando está listo) y sin marcas en los campos"
post "/?r=flujo&id=$FL" --data-urlencode "accion=probar" --data-urlencode "p_idioma=en" --data-urlencode "entradas=$(printf 'hola\n2')"
ok 'tiene "Soy el asistente de Tukán ventas" && tiene "Aquí pasa a una persona"' "probar como cliente en inglés sin traducción: sale en español"
post "/?r=flujo&id=$FL" --data-urlencode "accion=agregar_paso" --data-urlencode "nombre=Bienvenida" --data-urlencode "disparador=palabras" --data-urlencode "palabras=hola, info" \
     --data-urlencode "paso[0][id]=p1" --data-urlencode "paso[0][tipo]=botones" --data-urlencode "paso[0][texto]=¿En qué te ayudo?" \
     --data-urlencode "paso[0][op_titulo][0]=Precios" --data-urlencode "paso[0][op_ir][0]=p2" --data-urlencode "paso[0][op_titulo][1]=Asesor" --data-urlencode "paso[0][op_ir][1]=p3" \
     --data-urlencode "paso[1][id]=p2" --data-urlencode "paso[1][tipo]=fin" --data-urlencode "paso[1][texto]=Te mando precios" \
     --data-urlencode "paso[2][id]=p3" --data-urlencode "paso[2][tipo]=persona" --data-urlencode "paso[2][texto]=Ya te atienden"
ok 'tiene "Paso agregado al final" && tiene "Paso 4"' "agregar un paso"
post "/?r=flujo&id=$FL" --data-urlencode "accion=guardar" --data-urlencode "nombre=Bienvenida" --data-urlencode "disparador=palabras" --data-urlencode "palabras=" --data-urlencode "activo=1" \
     --data-urlencode "paso[0][id]=p1" --data-urlencode "paso[0][tipo]=mensaje" --data-urlencode "paso[0][texto]=Hola"
ok 'tiene "al menos una palabra"' "encender sin palabras: avisa"
post "/?r=flujo&id=$FL" --data-urlencode "accion=guardar" --data-urlencode "nombre=Bienvenida" --data-urlencode "disparador=palabras" --data-urlencode "palabras=hola" --data-urlencode "activo=1" \
     --data-urlencode "paso[0][id]=p1" --data-urlencode "paso[0][tipo]=mensaje" --data-urlencode "paso[0][texto]=Hola desde el chatbot" --data-urlencode "paso[0][siguiente]=fin"
ok 'tiene "Chatbot guardado" && tiene "Encendido"' "guardar y encender"
get "/?r=flujos"; ok 'tiene "Bienvenida" && tiene "Encendido" && tiene "1 paso"' "lista de chatbots"
get "/?r=reglas"; ok 'tiene "Qué contesta primero" && tiene "r=flujos" && tiene "name=\"callar_al_atender\""' "Automático explica el orden"
post "/?r=flujo&id=$FL" --data-urlencode "accion=borrar"
ok 'tiene "Chatbot borrado"' "borrar chatbot"

echo "== Equipo, reparto y campos"
get "/?r=equipo"
ok '[ "$CODIGO" = 200 ] && tiene "Reparto automático" && tiene "Esperando respuesta" && tiene "Luis"' "vista del supervisor"
post "/?r=equipo" --data-urlencode "accion=reparto" --data-urlencode "reparto=turnos" --data-urlencode "regla_palabras[0]=factura" --data-urlencode "regla_usuario[0]=0"
ok 'tiene "Reparto guardado" && tiene "value=\"turnos\" checked"' "guardar reparto por turnos"
LU=$(PGPASSWORD="${PGPASSWORD:-}" psql -tAc "SELECT id FROM usuarios WHERE correo = 'luis@tukan.com'" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}")
post "/?r=equipo" --data-urlencode "accion=persona" --data-urlencode "id=$LU" --data-urlencode "que=disponible" --data-urlencode "valor=0"
ok 'tiene "Ausente"' "marcar ausente"
post "/?r=equipo" --data-urlencode "accion=persona" --data-urlencode "id=$LU" --data-urlencode "que=disponible" --data-urlencode "valor=1"
post "/?r=equipo" --data-urlencode "accion=reparto" --data-urlencode "reparto=manual"
get "/?r=campos"
post "/?r=campos" --data-urlencode "accion=crear" --data-urlencode "nombre=Ciudad" --data-urlencode "tipo=lista" --data-urlencode "opciones=Quito, Guayaquil"
ok 'tiene "Campo agregado" && tiene "Quito, Guayaquil"' "crear campo personalizado"
get "/?r=chat&c=$C"; ok 'tiene "name=\"campo\[ciudad\]\""' "el campo sale en el chat"
post "/?r=chat&c=$C" --data-urlencode "accion=datos" --data-urlencode "nombre=Ana Salón Quito" --data-urlencode "notas=Quiere TuSalón" --data-urlencode "etiquetas=" --data-urlencode "campo[ciudad]=quito"
ok 'tiene "Datos guardados" && tiene "<option selected>Quito</option>"' "guardar el valor del campo"
post "/?r=chat&c=$C" --data-urlencode "accion=datos" --data-urlencode "nombre=Ana" --data-urlencode "campo[ciudad]=Lima"
ok 'tiene "debe ser una de estas opciones"' "valor que no está en la lista"
TIPO=$(curl -s -o "$P" -w '%{content_type}' -b "$J" "$W/?r=integraciones&bajar=contactos")
ok 'tiene "Llegó del anuncio\";Ciudad" && tiene ";Quito"' "los campos personalizados salen en la descarga a Excel"

echo "== Agente con IA, anuncios y reportes"
get "/?r=ia"
post "/?r=ia" --data-urlencode "accion=bot" --data-urlencode "bot_activo=1" --data-urlencode "bot_cuando=fuera_horario" --data-urlencode "bot_nombre=Sofía" --data-urlencode "bot_max_dia=10" --data-urlencode "bot_vende=1"
ok 'tiene "Agente con IA encendido" && tiene "value=\"Sofía\"" && tiene "value=\"fuera_horario\" selected"' "encender el agente con IA"
post "/?r=ia" --data-urlencode "accion=bot"
ok 'tiene "Agente con IA guardado (apagado)"' "apagar el agente"
T=$(date +%s)
AD='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"messages","value":{"messaging_product":"whatsapp","metadata":{"phone_number_id":"100"},"contacts":[{"profile":{"name":"Vino del anuncio"},"wa_id":"593993330001"}],"messages":[{"from":"593993330001","id":"wamid.WEBAD","timestamp":"'$T'","type":"text","text":{"body":"Hola, vi su anuncio"},"referral":{"source_id":"120200001","source_type":"ad","source_url":"https://fb.me/x","headline":"Prueba gratis 7 días"}}]}}]}]}'
ok '[ "$(webhook "$AD")" = 200 ]' "llega alguien desde un anuncio"
get "/?r=reportes"
ok 'tiene "De qué anuncio llegaron" && tiene "Prueba gratis 7 días" && tiene "Pedidos pagados en el período"' "reporte de anuncios y pedidos"
get "/?r=bandeja"
CA=$(grep -o 'r=chat&amp;c=[0-9]*' "$P" | head -1 | grep -o '[0-9]*$')
get "/?r=chat&c=$CA"; ok 'tiene "Llegó desde el anuncio" && tiene "Prueba gratis 7 días"' "el chat muestra de qué anuncio llegó"

echo "== Tienda en línea"
get "/?r=tienda"
ok '[ "$CODIGO" = 200 ] && tiene "Shopify" && tiene "recordatorio_pago (es)"' "pantalla de tienda con las plantillas aprobadas"
post "/?r=tienda" --data-urlencode "tienda_tipo=shopify" --data-urlencode "tienda_secreto=secreto_shopify" --data-urlencode "tienda_plantilla_pedido=recordatorio_pago|es" --data-urlencode "tienda_carrito_horas=2"
ok 'tiene "Ahora pega la dirección" && tiene "/tienda.php?c=" && tiene "Configuración → Notificaciones → Webhooks"' "conectar Shopify muestra la dirección y los pasos"
CT=$(grep -o 'tienda.php?c=[a-f0-9]*' "$P" | head -1 | sed 's/.*c=//')
PEDIDO='{"id":9001,"name":"#2001","total_price":"40.00","total_tax":"0","financial_status":"paid","phone":"+593981234500","customer":{"first_name":"Carla","last_name":"Mora"},"line_items":[{"title":"Gorra","price":"20.00","quantity":2}]}'
FIRMA=$(printf '%s' "$PEDIDO" | openssl dgst -sha256 -hmac secreto_shopify -binary | base64)
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -H "Content-Type: application/json" -H "X-Shopify-Topic: orders/create" -H "X-Shopify-Hmac-Sha256: $FIRMA" --data-binary "$PEDIDO" "$W/tienda.php?c=$CT")
ok '[ "$CODIGO" = 200 ]' "Shopify manda un pedido firmado"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -H "X-Shopify-Topic: orders/create" -H "X-Shopify-Hmac-Sha256: malo" --data-binary "$PEDIDO" "$W/tienda.php?c=$CT")
ok '[ "$CODIGO" = 401 ]' "firma mala: rechazado"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' --data-binary "$PEDIDO" "$W/tienda.php?c=000000000000000000000000"); ok '[ "$CODIGO" = 404 ]' "clave que no existe"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' "$W/tienda.php?c=$CT"); ok '[ "$CODIGO" = 405 ]' "solo acepta POST"
get "/?r=tienda"; ok 'tiene "Últimos pedidos de la tienda" && tiene "Carla Mora" && tiene "\$40,00" && tiene "firma mal"' "el pedido aparece y se avisa la firma mala"
get "/?r=pedidos"; ok 'tiene "Shopify" && tiene "Carla Mora"' "el pedido de Shopify está en Pedidos"
ok 'grep -q "\"to\":\"593981234500\"" "$SIM_LOG" && grep -q "recordatorio_pago" "$SIM_LOG"' "al comprador le llega la plantilla por WhatsApp"
post "/?r=tienda" --data-urlencode "tienda_tipo=woocommerce" --data-urlencode "tienda_secreto="
CODIGO=$(curl -s -o "$P" -w '%{http_code}' --data-binary "webhook_id=55" "$W/tienda.php?c=$CT"); ok '[ "$CODIGO" = 200 ]' "WooCommerce: el ping al crear el webhook responde bien"
post "/?r=tienda" --data-urlencode "tienda_tipo="

echo "== App en el celular"
get "/?r=app"
ok '[ "$CODIGO" = 200 ] && tiene "Instalar la app" && tiene "data-vapid=\"B" && tiene "Activar avisos"' "pantalla de la app con la clave de avisos"
CODIGO=$(curl -s -o "$P" -w '%{http_code} %{content_type}' "$W/manifest.json"); ok '[ "${CODIGO%% *}" = 200 ] && tiene "\"display\": \"standalone\"" && tiene "icono-512.png"' "manifiesto para instalar"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' "$W/assets/icono-192.png"); ok '[ "$CODIGO" = 200 ]' "ícono de la app"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/sw.js"); ok 'tiene "addEventListener('"'"'push'"'"'"' "el service worker recibe los avisos"
get "/?r=bandeja"; ok 'tiene "rel=\"manifest\""' "todas las páginas enlazan el manifiesto"
ok 'tiene "No te van a llegar avisos de mensajes nuevos" && tiene "cinta-avisos"' "sin avisos ni correo de respaldo: cinta amarilla en la bandeja"
get "/?r=gasto"; ok '! tiene "cinta-avisos"' "la cinta solo sale en Inicio y Bandeja"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" "$W/?r=inicio&app=play")
ok '[ "$CODIGO" = 200 ] && tiene "id=\"tarjeta-avisos-app\"" && tiene "Activa los avisos en este celular" && tiene "activar-push-app"' "dentro de la app de Android: tarjeta para activar los avisos en ese celular"
get "/?r=inicio"; ok '! tiene "tarjeta-avisos-app"' "en el navegador normal no sale esa tarjeta"
get "/?r=app"
SUB=$(php -r '$k = openssl_pkey_new(["curve_name" => "prime256v1", "private_key_type" => OPENSSL_KEYTYPE_EC]); $d = openssl_pkey_get_details($k);
  $b = fn($s) => rtrim(strtr(base64_encode($s), "+/", "-_"), "=");
  echo json_encode(["endpoint" => getenv("SIM_URL") . "/push/ok/web1", "keys" => ["p256dh" => $b("\x04" . str_pad($d["ec"]["x"], 32, "\0", STR_PAD_LEFT) . str_pad($d["ec"]["y"], 32, "\0", STR_PAD_LEFT)), "auth" => $b(random_bytes(16))]]);')
post "/?r=push" --data-urlencode "accion=suscribir" --data-urlencode "datos=$SUB"
ok 'tiene "\"ok\":true" && tiene "te llegarán avisos"' "activar avisos en este celular"
get "/?r=app"
post "/?r=push" --data-urlencode "accion=probar"
ok 'tiene "Aviso de prueba enviado" && grep -q "push.\{1,2\}ok.\{1,2\}web1" "$SIM_LOG"' "aviso de prueba"
get "/?r=app"
post "/?r=push" --data-urlencode "accion=suscribir" --data-urlencode "datos={\"endpoint\":\"https://evil.com/x\",\"keys\":{\"p256dh\":\"x\",\"auth\":\"y\"}}"
ok 'tiene "\"ok\":false" && tiene "no es compatible"' "dirección de avisos rara: rechazada"
get "/?r=inicio"; ok '! tiene "cinta-avisos"' "con un celular con avisos ya no sale la cinta"
get "/?r=app"
ok 'tiene "Dispositivos que reciben avisos" && tiene "Respaldo por correo" && tiene "todavía no tiene configurado el envío de correos" && tiene "Sin restricciones" && tiene "Copia para la empresa"' "App en el celular: dispositivos, batería y respaldo por correo"
post "/?r=app" --data-urlencode "accion=correo" --data-urlencode "minutos=30" --data-urlencode "correo=yo.otro@gmail.com"
ok 'tiene "Guardado" && [ "$(SQL "SELECT aviso_correo_min || '"'"' '"'"' || aviso_correo FROM usuarios WHERE aviso_correo = '"'"'yo.otro@gmail.com'"'"'")" = "30 yo.otro@gmail.com" ]' "guardar cuándo y a qué correo llega el respaldo"
post "/?r=app" --data-urlencode "accion=correo" --data-urlencode "minutos=5" --data-urlencode "correo=esto no es correo"
ok 'tiene "no es válido"' "correo de respaldo no válido: se rechaza"
post "/?r=app" --data-urlencode "accion=copia" --data-urlencode "copia=ventas@prueba.ec" --data-urlencode "copia_min=30"
ok '[ "$(SQL "SELECT aviso_copia || '"'"' '"'"' || aviso_copia_min FROM empresas WHERE aviso_copia <> '"'"''"'"'")" = "ventas@prueba.ec 30" ]' "el administrador pone el correo de copia de la empresa"
ID_DISP=$(SQL "SELECT id FROM push_suscripciones WHERE endpoint LIKE '%/push/ok/web1' LIMIT 1")
get "/?r=app"
post "/?r=app" --data-urlencode "accion=quitar_dispositivo" --data-urlencode "id=$ID_DISP"
ok 'tiene "ya no recibe avisos" && [ "$(SQL "SELECT count(*) FROM push_suscripciones WHERE id = 0$ID_DISP")" = 0 ]' "quitar un dispositivo de la lista"

echo "== Avisos por Telegram (bot propio, Telegram SIMULADO)"
get "/?r=app"
ok 'tiene "4. Avisos por Telegram" && tiene "Conectar mi Telegram" && tiene "@TukanMensajesBot"' "App en el celular: sección de Telegram con el botón para conectar"
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$J" -c "$J" --data-urlencode "csrf=$(csrf)" --data-urlencode "accion=tg_conectar" "$W/?r=app")
ok '[[ "$LOC" =~ ^https://t\.me/TukanMensajesBot\?start=[0-9a-f]{32}$ ]]' "Conectar mi Telegram abre el bot con un código de un solo uso"
COD="${LOC##*start=}"
UID_TG=$(SQL "SELECT id FROM usuarios WHERE tg_codigo = encode(sha256('$COD'::bytea), 'hex')")
tg() { curl -s -o "$P" -w '%{http_code}' -H "Content-Type: application/json" -H "X-Telegram-Bot-Api-Secret-Token: $1" --data-binary "$2" "$W/telegram.php"; }
TGS=secreto_telegram_de_prueba_0123456789
START='{"update_id":1,"message":{"message_id":1,"from":{"id":880001,"username":"yo_tg"},"chat":{"id":880001,"type":"private"},"text":"/start '"$COD"'"}}'
CODIGO=$(tg "secreto-malo" "$START"); ok '[ "$CODIGO" = 403 ] && [ "$(SQL "SELECT count(*) FROM usuarios WHERE tg_chat_id = 880001")" = 0 ]' "webhook de Telegram con secreto malo: 403 y no conecta nada"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -H "Content-Type: application/json" --data-binary "$START" "$W/telegram.php"); ok '[ "$CODIGO" = 403 ]' "webhook de Telegram sin secreto: 403"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' "$W/telegram.php"); ok '[ "$CODIGO" = 405 ]' "webhook de Telegram por GET: 405"
CODIGO=$(tg "$TGS" "$START")
ok '[ "$CODIGO" = 200 ] && tiene "\"method\":\"sendMessage\"" && tiene "Listo" && [ -n "$UID_TG" ] && [ "$(SQL "SELECT id FROM usuarios WHERE tg_chat_id = 880001")" = "$UID_TG" ]' "/start con el código: conecta y el bot contesta «Listo»"
CODIGO=$(tg "$TGS" "$START"); ok '[ "$CODIGO" = 200 ] && tiene "ya no sirve"' "el mismo código no sirve dos veces"
CODIGO=$(tg "$TGS" '{"update_id":2,"edited_message":{"chat":{"id":880001,"type":"private"}}}'); ok '[ "$CODIGO" = 200 ] && [ "$(cat "$P")" = ok ]' "otras cosas de Telegram: 200 sin hacer nada"
get "/?r=app"; ok 'tiene "Conectado ✅" && tiene "@yo_tg" && tiene "Cada mensaje nuevo al momento" && tiene "Desconectar" && ! tiene "id=\"conectar-telegram\""' "la pantalla dice Conectado"
: > "$TG_LOG"
post "/?r=app" --data-urlencode "accion=tg_prueba"
ok 'tiene "Aviso de prueba enviado a tu Telegram" && grep -q "\"chat_id\":880001" "$TG_LOG"' "aviso de prueba a Telegram"
NPUSH=$(SQL "SELECT count(*) FROM push_suscripciones WHERE usuario_id = $UID_TG")
get "/?r=bandeja"; ok '[ "$NPUSH" != 0 ] || ! tiene "cinta-avisos"' "con Telegram conectado no sale la cinta amarilla"
get "/?r=app"; post "/?r=app" --data-urlencode "accion=tg_modo" --data-urlencode "modo=0"
get "/?r=bandeja"; ok '[ "$NPUSH" != 0 ] || tiene "cinta-avisos"' "Telegram apagado (y sin otros avisos): vuelve la cinta"
get "/?r=app"; post "/?r=app" --data-urlencode "accion=tg_modo" --data-urlencode "modo=15"
ok 'tiene "Guardado" && [ "$(SQL "SELECT tg_modo FROM usuarios WHERE id = $UID_TG")" = 15 ]' "elegir «solo si nadie contesta en 15 minutos»"
get "/?r=app"; post "/?r=app" --data-urlencode "accion=tg_modo" --data-urlencode "modo=-1"
# Un cliente escribe por WhatsApp (webhook de Meta) a un chat que atiende esta persona → aviso al momento a su Telegram
LID_TG=$(SQL "SELECT id FROM lineas WHERE empresa_id = (SELECT empresa_id FROM usuarios WHERE id = $UID_TG) ORDER BY id LIMIT 1")
PNI_TG=$(SQL "SELECT phone_number_id FROM lineas WHERE id = 0$LID_TG")
L="$LID_TG" U="$UID_TG" php -r 'require "app/bootstrap.php"; $c = \TuWhatsApp\Contactos::guardar(db(), (int) getenv("L"), "593995550123", "Cliente <Telegram>", "cliente");
  db()->exec("UPDATE contactos SET asignado_a = " . (int) getenv("U") . " WHERE id = " . (int) $c["id"]);'
: > "$TG_LOG"
MSG_TG='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"messages","value":{"messaging_product":"whatsapp","metadata":{"display_phone_number":"593983662181","phone_number_id":"'"$PNI_TG"'"},"contacts":[{"profile":{"name":"Cliente Telegram"},"wa_id":"593995550123"}],"messages":[{"from":"593995550123","id":"wamid.TG1","timestamp":"'$(date +%s)'","type":"text","text":{"body":"Quiero <precios> & envío"}}]}}]}]}'
CODIGO=$(webhook "$MSG_TG")
ok '[ "$CODIGO" = 200 ] && grep -q "\"chat_id\":880001" "$TG_LOG" && grep -q "Cliente &lt;Telegram&gt;" "$TG_LOG" && grep -q "&lt;precios&gt; &amp; envío" "$TG_LOG"' "mensaje de un cliente por WhatsApp: le llega al momento a su Telegram (escapado)"
ORDEN=$(SIM_LOG="$SIM_LOG" TG_LOG="$TG_LOG" php -r '
  $meta = 0; foreach (file(getenv("SIM_LOG")) as $l) { $j = json_decode($l, true); if (str_ends_with((string) ($j["ruta"] ?? ""), "/messages") && (($j["cuerpo"]["to"] ?? "") === "593995550123")) $meta = max($meta, (float) ($j["t"] ?? 0)); }
  $tg = 0; foreach (file(getenv("TG_LOG")) as $l) { $j = json_decode($l, true); if (($j["metodo"] ?? "") === "sendMessage" && (int) ($j["datos"]["chat_id"] ?? 0) === 880001) $tg = (float) $j["t"]; }
  echo $meta > 0 && $tg > $meta ? "bien" : "mal meta=$meta tg=$tg";')
ok '[ "$ORDEN" = bien ]' "el aviso a Telegram sale DESPUÉS de la respuesta automática al cliente ($ORDEN)"
CODIGO=$(tg "$TGS" '{"update_id":3,"message":{"message_id":3,"from":{"id":880001},"chat":{"id":880001,"type":"private"},"text":"/parar"}}')
ok 'tiene "ya no te llegarán" && [ "$(SQL "SELECT count(*) FROM usuarios WHERE tg_chat_id = 880001")" = 0 ]' "/parar en Telegram desconecta"
get "/?r=app"; ok 'tiene "id=\"conectar-telegram\""' "después de /parar vuelve el botón para conectar"

echo "== Llamadas de WhatsApp"
SQLW() { PGPASSWORD="${PGPASSWORD:-}" psql -tAc "$1" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}"; }
get "/?r=llamadas"
ok '[ "$CODIGO" = 200 ] && tiene "Llamadas de WhatsApp" && tiene "Apagadas" && tiene "Encender llamadas en mi número" && tiene "2.000 personas al día"' "pantalla de llamadas (apagadas, con lo que pide Meta)"
ok 'tiene "Tu número también está en la app WhatsApp Business del celular" && tiene "Eliminar mi cuenta" && tiene "agregar tu número"' "explica cómo pasar el número a solo API (coexistencia)"
post "/?r=llamadas" --data-urlencode "accion=encender"
ok 'tiene "Llamadas encendidas" && tiene "Encendidas" && grep -q "100.\{1,2\}settings" "$SIM_LOG"' "encender las llamadas en Meta"
ok 'tiene "Horario para llamadas:" && tiene "Cambiar horario" && tiene "Si llaman fuera de horario" && tiene "WhatsApp con tu horario"' "muestra el horario de llamadas y qué pasa fuera de horario"
post "/?r=llamadas" --data-urlencode "accion=guardar" --data-urlencode "llamadas_fuera=mensaje" --data-urlencode "llamadas_fuera_texto=Ahora estamos cerrados. Atendemos {horario}."
ok 'tiene "Guardado" && tiene "Así le llega hoy" && tiene "Ahora estamos cerrados. Atendemos " && ! tiene "{horario}»"' "guardar el mensaje de fuera de horario (con el horario en palabras)"
post "/?r=llamadas" --data-urlencode "accion=guardar" --data-urlencode "llamadas_fuera=meta" --data-urlencode "llamadas_fuera_texto="
ok 'tiene "Guardado" && tiene "value=\"meta\" checked"' "cambiar a que Meta bloquee fuera de horario (se avisa a Meta)"
post "/?r=llamadas" --data-urlencode "accion=guardar" --data-urlencode "llamadas_fuera=mensaje"
SDP='v=0\r\no=- 1 2 IN IP4 157.240.1.1\r\ns=-\r\nt=0 0\r\nm=audio 3480 UDP/TLS/RTP/SAVPF 111\r\nc=IN IP4 157.240.1.1\r\na=rtpmap:111 opus/48000/2\r\n'
T=$(date +%s)
LLAM='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"calls","value":{"messaging_product":"whatsapp","metadata":{"display_phone_number":"593983662181","phone_number_id":"100"},"contacts":[{"profile":{"name":"Peluquería Ana"},"wa_id":"593991111111"}],"calls":[{"id":"wacid.WEB1","from":"593991111111","to":"593983662181","event":"connect","direction":"USER_INITIATED","timestamp":"'$T'","session":{"sdp_type":"offer","sdp":"'$SDP'"}}]}}]}]}'
ok '[ "$(webhook "$LLAM")" = 200 ]' "Meta avisa una llamada entrante"
get "/?r=bandeja"; ok 'tiene "data-llamadas=\"1\"" && tiene "llamadas.js"' "el panel escucha las llamadas"
get "/?r=llamada&accion=sonando"
ok 'tiene "\"llamada\":{\"id\":" && tiene "\"nombre\":\"Ana"' "suena en el panel con el nombre del cliente"
LLID=$(SQLW "SELECT id FROM llamadas WHERE call_id = 'wacid.WEB1'")
get "/?r=llamar&id=$LLID&contestar=1"
ok '[ "$CODIGO" = 200 ] && tiene "Llamada entrante" && tiene "id=\"ll-contestar\"" && tiene "llamar.js" && tiene "data-csrf=" && ! tiene "class=\"menu\""' "ventanita de la llamada"
CS=$(grep -o 'data-csrf="[^"]*"' "$P" | head -1 | sed 's/.*="//;s/"$//')
llam() { CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" --data-urlencode "csrf=$CS" "$@" "$W/?r=llamada"); }
llam --data-urlencode "accion=tomar" --data-urlencode "id=$LLID"
ok 'tiene "\"ok\":true" && tiene "m=audio"' "contestar: recibe la oferta de Meta"
llam --data-urlencode "accion=contestar" --data-urlencode "id=$LLID" --data-urlencode "sdp=$(printf 'v=0\r\no=- 9 2 IN IP4 10.0.0.2\r\ns=-\r\nt=0 0\r\nm=audio 9 UDP/TLS/RTP/SAVPF 111\r\na=rtpmap:111 opus/48000/2\r\n')"
ok 'tiene "\"ok\":true" && grep -q "pre_accept" "$SIM_LOG"' "pre_accept con la respuesta del navegador"
llam --data-urlencode "accion=aceptar" --data-urlencode "id=$LLID"
ok 'tiene "\"ok\":true" && [ "$(SQLW "SELECT estado FROM llamadas WHERE id = $LLID")" = en_curso ]' "accept: en llamada"
get "/?r=llamada&accion=estado&id=$LLID"; ok 'tiene "\"estado\":\"en_curso\""' "el navegador ve el estado"
get "/?r=llamada&accion=sonando"; ok 'tiene "\"llamada\":null"' "contestada: ya no suena"
llam --data-urlencode "accion=colgar" --data-urlencode "id=$LLID"
ok '[ "$(SQLW "SELECT estado FROM llamadas WHERE id = $LLID")" = terminada ] && grep -q "terminate" "$SIM_LOG"' "colgar"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" --data-urlencode "csrf=malo" --data-urlencode "accion=colgar" --data-urlencode "id=$LLID" "$W/?r=llamada")
ok '[ "$CODIGO" = 302 ]' "sin la clave de la página (csrf) no hace nada"
get "/?r=llamadas"; ok 'tiene "Te llamó" && tiene "Terminada" && tiene "r=chat&amp;c=$C"' "historial de llamadas"
get "/?r=chat&c=$C"; ok 'tiene "Pedir permiso para llamar" && tiene "Te llamó"' "en el chat: pedir permiso y últimas llamadas"
post "/?r=chat&c=$C" --data-urlencode "accion=pedir_llamada"
ok 'tiene "Pedido de permiso para llamar enviado" && grep -q "call_permission_request" "$SIM_LOG"' "pedir permiso para llamar"
PERM='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"messages","value":{"messaging_product":"whatsapp","metadata":{"display_phone_number":"593983662181","phone_number_id":"100"},"contacts":[{"profile":{"name":"Peluquería Ana"},"wa_id":"593991111111"}],"messages":[{"from":"593991111111","id":"wamid.PERMWEB","timestamp":"'$T'","type":"interactive","interactive":{"type":"call_permission_reply","call_permission_reply":{"response":"accept","is_permanent":true,"response_source":"user_action"}}}]}}]}]}'
ok '[ "$(webhook "$PERM")" = 200 ]' "el cliente acepta que lo llamen"
get "/?r=chat&c=$C"; ok 'tiene "📞 Llamar" && tiene "(siempre)" && tiene "Aceptó que lo llamen"' "ya se le puede llamar"
get "/?r=llamar&c=$C"; ok 'tiene "id=\"ll-llamar\"" && tiene "Lista para llamar"' "ventanita para llamar"
llam --data-urlencode "accion=llamar" --data-urlencode "c=$C" --data-urlencode "sdp=$(printf 'v=0\r\no=- 9 2 IN IP4 10.0.0.2\r\ns=-\r\nt=0 0\r\nm=audio 9 UDP/TLS/RTP/SAVPF 111\r\na=rtpmap:111 opus/48000/2\r\n')"
ok 'tiene "\"ok\":true" && tiene "\"id\":" && grep -q "\"action\":\"connect\"" "$SIM_LOG"' "llamar al cliente"
echo "== Pregúntale a la IA (como Wati AI)"
get "/?r=asistente"
ok '[ "$CODIGO" = 200 ] && tiene "Pregúntale a la IA" && tiene "¿Quiénes están listos para comprar?" && tiene "Resumen de hoy"' "pantalla para preguntarle a la IA"
post "/?r=asistente" --data-urlencode "accion=preguntar" --data-urlencode "pregunta=¿Quiénes están listos para comprar?"
ok 'tiene "Estos clientes preguntaron precios" && tiene "Guardar etiqueta" && tiene "value=\"listos-para-comprar\"" && ! tiene "inventado"' "responde con clientes y propone la etiqueta"
Q=$(PGPASSWORD="${PGPASSWORD:-}" psql -tAc "SELECT id FROM ia_consultas ORDER BY id DESC LIMIT 1" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}")
post "/?r=asistente" --data-urlencode "accion=etiqueta" --data-urlencode "q=$Q" --data-urlencode "etiqueta=listos-para-comprar"
ok 'tiene "clientes guardados con la etiqueta &quot;listos-para-comprar&quot;"' "guardar a esos clientes con una etiqueta"
post "/?r=asistente" --data-urlencode "accion=preguntar" --data-urlencode "pregunta=Arma una campaña para los que no escriben hace un mes"
ok 'tiene "Campaña propuesta" && tiene "te extrañamos" && tiene "vuelve_pronto"' "arma una campaña"
Q=$(PGPASSWORD="${PGPASSWORD:-}" psql -tAc "SELECT id FROM ia_consultas ORDER BY id DESC LIMIT 1" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}")
post "/?r=asistente" --data-urlencode "accion=campania" --data-urlencode "q=$Q"
ok 'tiene "La IA dejó lista la plantilla" && tiene "value=\"vuelve_pronto\"" && tiene "te extrañamos" && tiene "reactivar"' "crear la campaña: la plantilla queda escrita en Plantillas"
get "/?r=campanias"; ok 'tiene "value=\"reactivar\""' "en Campañas ya está elegida la etiqueta"
post "/?r=asistente" --data-urlencode "accion=resumen"
ok 'tiene "Resumen de hoy listo" && tiene "Para hoy"' "hacer el resumen de hoy"
post "/?r=asistente" --data-urlencode "accion=ajustes" --data-urlencode "resumen_diario=1" --data-urlencode "resumen_hora=25:00"
ok 'tiene "Escribe la hora así"' "hora mala"
post "/?r=asistente" --data-urlencode "accion=ajustes" --data-urlencode "resumen_diario=1" --data-urlencode "resumen_hora=07:15"
ok 'tiene "cada día a las 07:15"' "resumen al celular cada mañana"
get "/?r=ia"; ok 'tiene "Tono de tu marca" && tiene "Pregúntale a la IA"' "tono de la marca en Agente con IA"
post "/?r=ia" --data-urlencode "accion=conocimiento" --data-urlencode "conocimiento=Vendemos programas" --data-urlencode "ia_tono=Cercano y de tú"
ok 'tiene "value=\"Cercano y de tú\""' "guardar el tono"
get "/?r=mas"; ok 'tiene "r=asistente" && tiene "r=llamadas"' "Más tiene Pregúntale a la IA y Llamadas"
echo "== Inicio, probar la IA y cancelar el plan"
get "/?r=inicio"
ok '[ "$CODIGO" = 200 ] && tiene "Te escribieron hoy" && tiene "Esperan respuesta" && tiene "Ir a la bandeja" && tiene "Buen"' "pantalla de Inicio con las cifras de hoy"
get "/?r=bandeja"; ok 'tiene "col-lista-bandeja" && tiene "Elige una conversación"' "bandeja con espacio para el chat en computadora"
get "/?r=chat&c=$C"; ok 'tiene "tres-paneles" && tiene "col-ficha" && tiene "conv-lado"' "chat en tres paneles: lista, conversación y ficha del cliente"
get "/?r=embudo"; ok 'tiene "data-arrastrar" && tiene "class=\"ayuda\""' "embudo para arrastrar tarjetas, con ayuda ?"
get "/?r=contactos"; ok 'tiene "class=\"ayuda\"" && tiene "nunca se le contesta solo"' "la explicación larga quedó en el botón ?"
get "/?r=ia"; ok 'tiene "Pruébalo aquí" && tiene "No se manda nada por WhatsApp"' "Agente con IA: chat de prueba"
post "/?r=ia" --data-urlencode "accion=probar" --data-urlencode "texto=quiero hablar con una persona"
ok 'tiene "en un momento te atiende una persona" && tiene "Pasaría el chat a una persona" && tiene "Nota para el equipo"' "probar: muestra lo que contestaría y que pasaría a una persona"
post "/?r=ia" --data-urlencode "accion=probar_borrar"; ok '! tiene "Pasaría el chat a una persona"' "empezar la prueba de nuevo"
# (6 dic 2026, redes) Pantalla «Redes»: plan con la IA simulada, imagen, copiar y conexión
get "/?r=mas"; ok 'tiene "r=redes"' "Redes: sale en Más con el módulo encendido"
get "/?r=redes"; ok '[ "$CODIGO" = 200 ] && tiene "Armar el plan de la semana" && tiene "Una publicación desde una idea" && tiene "Probar conexión"' "Redes: la pantalla abre"
post "/?r=redes" --data-urlencode "accion=plan" --data-urlencode "cantidad=3"
ok 'tiene "Listo: 3 publicaciones en borrador" && tiene "Copiar texto" && tiene "Descargar imagen" && tiene "Aprobar"' "Redes: arma el plan de la semana con la IA simulada y muestra las publicaciones"
RPUB=$(PGPASSWORD="${PGPASSWORD:-}" psql -qtAc "SELECT max(id) FROM redes_publicaciones" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}")
get "/?r=redes&imagen=$RPUB"; ok '[ "$CODIGO" = 200 ] && [ "$(file -b --mime-type "$P")" = "image/jpeg" ]' "Redes: la imagen se ve con sesión (JPG)"
get "/?r=redes&imagen=999999"; ok '[ "$CODIGO" = 404 ]' "Redes: imagen que no existe, 404"
get "/redes_imagen.php?i=$RPUB&t=basura"; ok '[ "$CODIGO" = 404 ]' "Redes: la dirección pública no entrega nada con un token malo"
get "/?r=redes"
post "/?r=redes" --data-urlencode "accion=aprobar" --data-urlencode "id=$RPUB"
ok 'tiene "Aprobada" && tiene "Volver a borrador"' "Redes: aprobar sin conexión la deja aprobada"
post "/?r=redes" --data-urlencode "accion=conexion" --data-urlencode "fb_pagina_id=1000111222" --data-urlencode "ig_id=1784140000111" --data-urlencode "token=EAAPaginaTokenBueno0123456789abcdef"
ok 'tiene "Conexión guardada" && ! tiene "EAAPaginaTokenBueno"' "Redes: guarda la conexión y el token no se muestra"
post "/?r=redes" --data-urlencode "accion=probar"
ok 'tiene "Tienda de prueba" && tiene "@tienda_prueba"' "Redes: probar conexión con Meta simulado"
PGPASSWORD="${PGPASSWORD:-}" psql -q -c "UPDATE empresas SET estado = 'activa', vence = current_date + 20 WHERE id = $EMP" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}"
entrar bella@salon.com BellaNueva1
get "/?r=cuenta"; ok 'tiene "Tu plan: Todo incluido" && tiene "Próxima renovación" && tiene "Cancelar mi plan"' "cuenta activa: próxima renovación y botón para cancelar"
post "/?r=cuenta" --data-urlencode "accion=cancelar_plan" --data-urlencode "motivo=prueba"
ok 'tiene "Marca la casilla"' "cancelar pide confirmar"
post "/?r=cuenta" --data-urlencode "accion=cancelar_plan" --data-urlencode "motivo=prueba" --data-urlencode "confirmo=1"
ok 'tiene "tu plan no se renovará" && tiene "Pediste cancelar" && tiene "Seguir con mi plan"' "cancelar: sigue hasta el fin del período"
post "/?r=cuenta" --data-urlencode "accion=seguir_plan"; ok 'tiene "Tu plan sigue como siempre" && tiene "Cancelar mi plan"' "se arrepiente y sigue"
echo "== Pagar el plan solo, con tarjeta (Panel Tukán Central SIMULADO, tests/panel_simulado.php)"
panel() { php tests/panel_simulado.php "$@"; }
sqlp() { PGPASSWORD="${PGPASSWORD:-}" psql -qtAc "$1" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}"; }
enlog() { grep -c -- "$1" "$PANEL_LOG"; }
registrarPago() { pedirV2 ejecutar '{"operacion_id":"'"$1"'","accion":"registrar_pago","cliente_id":"'"$EMP"'","datos":{"plan":"'"$2"'","periodo":"mensual","metodo":"plux","monto":'"$3"',"fecha":"'"$(date +%F)"'","nota":"Pagado con Plux · Tukán Pagos #7"}}'; }
sqlp "CREATE TABLE _emp_antes AS SELECT * FROM empresas WHERE id = $EMP"
VENCE0=$(sqlp "SELECT vence FROM empresas WHERE id = $EMP")
# 1. Apagado en el Panel (como está hoy) y Panel caído: Mi cuenta queda igual
get "/?r=cuenta"; ok '! tiene "Pagar con tarjeta" && ! tiene "pago-tarjeta" && tiene "Cancelar mi plan" && tiene "Próxima renovación"' "tarjeta apagada en el Panel: Mi cuenta queda como siempre"
ok '[ "$(enlog "\"accion\":\"estado\",\"cliente_id\":\"$EMP\"")" -ge 1 ]' "Mi cuenta le pregunta al Panel (pedido firmado que el Panel acepta)"
post "/?r=cuenta" --data-urlencode "accion=pagar_tarjeta" --data-urlencode "plan=todo"
ok 'tiene "no está disponible por ahora" && [ "$(enlog "\"accion\":\"crear\"")" = 0 ]' "apagado: no se puede crear un cobro ni forzando el formulario"
panel modo caido
get "/?r=cuenta"; ok '[ "$CODIGO" = 200 ] && ! tiene "Pagar con tarjeta" && tiene "Cancelar mi plan"' "Panel caído: Mi cuenta queda como siempre"
post "/?r=cuenta" --data-urlencode "accion=cancelar_plan" --data-urlencode "confirmo=1"; ok 'tiene "tu plan no se renovará"' "Panel caído: cancelar el plan sigue funcionando como hoy"
post "/?r=cuenta" --data-urlencode "accion=seguir_plan"; ok 'tiene "Tu plan sigue como siempre"' "Panel caído: seguir con el plan también"
# 2. Activo: planes, precio sin IVA y botón
panel modo activo
get "/?r=cuenta"
ok 'tiene "Pagar con tarjeta" && tiene "Paga tu plan con tarjeta" && tiene "value=\"todo\"" && tiene "value=\"todo_ia\""' "activo: aparecen los dos planes y el botón Pagar con tarjeta"
ELEGIDO=$(sqlp "SELECT CASE WHEN modulos LIKE '%ia%' THEN 'todo_ia' ELSE 'todo' END FROM empresas WHERE id = $EMP")
ok 'tiene "value=\"$ELEGIDO\" checked"' "viene marcado el plan que ya usa ($ELEGIDO)"
ok 'tiene "\$15,00 al mes + IVA" && tiene "\$17,25 con IVA" && tiene "\$20,00 al mes + IVA" && tiene "\$23,00 con IVA"' "precios de hoy sin IVA y con IVA"
ok 'tiene "suscripción mensual" && tiene "se cobra sola a tu tarjeta cada mes" && ! tiene "6 meses" && ! tiene "anual"' "dice claro que es suscripción mensual (sin 6 meses ni año)"
ok 'tiene "modo de prueba" && tiene "no se cobra de verdad" && tiene "Cancelar mi plan"' "modo de prueba avisado; sigue el botón de cancelar"
panel pruebas no
get "/?r=cuenta"; ok '! tiene "modo de prueba"' "en producción no sale el aviso de prueba"
panel pruebas si
post "/?r=cuenta" --data-urlencode "accion=pagar_tarjeta" --data-urlencode "plan=oro"
ok 'tiene "Elige un plan" && [ "$(enlog "\"accion\":\"crear\"")" = 0 ]' "plan que no existe: no se crea nada"
# 3. Paga: va a la página de pago; el Panel recibe la suscripción mensual con el precio sin IVA
post "/?r=cuenta" --data-urlencode "accion=pagar_tarjeta" --data-urlencode "plan=todo_ia"
ok 'tiene "PAGINA DE PAGO SIMULADA"' "Pagar con tarjeta lleva a la página de pago"
ok 'grep -q "\"accion\":\"crear\",\"tipo\":\"suscripcion\",\"cliente_id\":\"$EMP\",\"nombre\":\"Salón Bella\",\"plan\":\"todo_ia\",\"plan_nombre\":\"Todo incluido + IA\",\"periodo\":\"mensual\",\"meses\":1,\"subtotal\":20" "$PANEL_LOG"' "el Panel recibe: suscripción mensual, plan y valor sin IVA"
ok 'grep -q "\"volver\":\"https://whatsapp.ejemplo.com/?r=cuenta\"" "$PANEL_LOG" && grep -q "\"correo\":\"bella@salon.com\"" "$PANEL_LOG" && grep -q "\"_email\":\"bella@salon.com\"" "$PANEL_LOG"' "con a dónde volver y quién paga"
get "/?r=cuenta"
ok 'tiene "Esperando el pago" && tiene "Terminar el pago" && tiene "/pagar/1" && tiene "Quitar este cobro" && ! tiene "Pagar con tarjeta"' "con un cobro esperando: se muestra y NO se ofrece crear otro"
post "/?r=cuenta" --data-urlencode "accion=pagar_tarjeta" --data-urlencode "plan=todo"
ok 'tiene "Ya tiene una suscripción con tarjeta"' "forzar otra suscripción: el Panel contesta que ya tiene una (409)"
seguir "/?r=cuenta&plux=rechazado"; ok 'tiene "El pago no se completó" && ! tiene "Pago recibido"' "regreso sin completar el pago: aviso claro"
post "/?r=cuenta" --data-urlencode "accion=cancelar_tarjeta" --data-urlencode "id=1"
ok 'tiene "quedó cancelado" && tiene "Pagar con tarjeta" && ! tiene "Esperando el pago"' "quitar el cobro que no se pagó: vuelve el botón"
post "/?r=cuenta" --data-urlencode "accion=cancelar_tarjeta" --data-urlencode "id=999"; ok 'tiene "no existe"' "no puede cancelar un cobro que no es suyo"
# 4. Paga y Plux aprueba: el Panel avisa con registrar_pago y la cuenta queda con el plan pagado un mes más
post "/?r=cuenta" --data-urlencode "accion=pagar_tarjeta" --data-urlencode "plan=todo_ia"; ok 'tiene "PAGINA DE PAGO SIMULADA"' "paga otra vez"
panel aprobar
registrarPago 11111111111111111111111111111111 todo_ia 20.0
ESPERADO=$(sqlp "SELECT (date '$VENCE0' + interval '1 month')::date")
ok '[ "$CODIGO" = 200 ] && grep -q "\"activo_hasta\":\"$ESPERADO\"" "$P" && grep -q "\"pago_id\":\"[0-9]*\"" "$P" && grep -q "\"monto\":20" "$P"' "registrar_pago del Panel: cuenta al día suma un mes a su vencimiento"
ok '[ "$(sqlp "SELECT estado||plan||modulos||vence FROM empresas WHERE id = $EMP")" = "activatodo_iaia,pasos_avanzados,transcripcion,avisos_tukan,bienvenida_tukan,voz,resenas,redes,marketing,recarga_ia$ESPERADO" ]' "queda activa con el plan pagado (con IA) y la fecha nueva"
ok '[ "$(sqlp "SELECT count(*)||metodo||monto FROM pagos_plan WHERE empresa_id = $EMP GROUP BY metodo, monto")" = "1plux20.00" ]' "el pago queda guardado"
registrarPago 11111111111111111111111111111111 todo_ia 20.0
ok 'grep -q "\"repetida\":true" "$P" && [ "$(sqlp "SELECT count(*) FROM pagos_plan WHERE empresa_id = $EMP")" = 1 ] && [ "$(sqlp "SELECT vence FROM empresas WHERE id = $EMP")" = "$ESPERADO" ]' "el mismo aviso dos veces no suma dos meses"
seguir "/?r=cuenta&plux=aprobado"
ok 'tiene "Pago recibido" && tiene "Tu plan: Todo incluido + IA" && tiene "se cobra sola a tu tarjeta cada mes" && tiene "pagada hasta el"' "regreso aprobado: aviso de recibido y la suscripción a la vista"
ok '! tiene "Pagar con tarjeta" && tiene "Cancelar mi plan" && tiene "usa «Cancelar mi plan»"' "con suscripción viva no se ofrece otra; se mantiene Cancelar mi plan"
# 5. Cancelar mi plan con suscripción: también se cancela la tarjeta en el Panel
post "/?r=cuenta" --data-urlencode "accion=cancelar_plan" --data-urlencode "motivo=muy caro" --data-urlencode "confirmo=1"
ok 'tiene "tu plan no se renovará" && tiene "Pediste cancelar"' "cancelar mi plan con tarjeta"
ok 'grep -q "\"accion\":\"cancelar_plan\",\"cliente_id\":\"$EMP\",\"nombre\":\"Salón Bella\",\"hasta\":\"$ESPERADO\",\"motivo\":\"muy caro\"" "$PANEL_LOG" && grep -q "\"estado\":\"cancelada\"" "$PANEL_ESTADO"' "el Panel recibe la cancelación y cancela la suscripción (no se cobra el mes siguiente)"
post "/?r=cuenta" --data-urlencode "accion=seguir_plan"
ok 'tiene "Tu plan sigue como siempre" && tiene "Pagar con tarjeta" && grep -q "\"deshacer\":true" "$PANEL_LOG"' "se arrepiente: puede volver a pagar con tarjeta y el Panel lo sabe"
# 6. Dentro de la app de Android (Google Play): ni pago con tarjeta ni precios
GALLETAS="$(sed 's/^#HttpOnly_//' "$J" | awk '!/^#/ && NF >= 7 { printf "%s=%s; ", $6, $7 }')tuwa_app=play"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Cookie: $GALLETAS" "$W/?r=cuenta")
ok '[ "$CODIGO" = 200 ] && tiene "Tu plan: Todo incluido" && ! tiene "Pagar con tarjeta" && ! tiene "pago-tarjeta" && ! tiene "\$15" && ! tiene "\$20" && ! tiene "\$23"' "en la app de Android: sin pago con tarjeta y sin precios"
CREAR0=$(enlog "\"accion\":\"crear\"")
CODIGO=$(curl -s -L -o "$P" -w '%{http_code}' -H "Cookie: $GALLETAS" --data-urlencode "csrf=$(csrf)" --data-urlencode "accion=pagar_tarjeta" --data-urlencode "plan=todo" "$W/?r=cuenta")
ok '! tiene "PAGINA DE PAGO" && tiene "no está disponible dentro de la app" && [ "$(enlog "\"accion\":\"crear\"")" = "$CREAR0" ]' "en la app de Android: tampoco forzando el formulario"
# 7. Cuenta DEMO: elige plan, paga y queda como cliente activo
panel limpiar
sqlp "UPDATE empresas SET estado = 'demo', vence = current_date + 3, plan = 'todo_ia', modulos = 'ia' WHERE id = $EMP"
get "/?r=cuenta"
ok 'tiene "Estás en la <b>demo</b>" && tiene "Sigue con tu cuenta: elige tu plan y paga con tarjeta" && tiene "Pagar con tarjeta" && tiene "value=\"todo_ia\" checked" && ! tiene "Cancelar mi plan"' "demo: puede elegir plan y pagar"
post "/?r=cuenta" --data-urlencode "accion=pagar_tarjeta" --data-urlencode "plan=todo"; ok 'tiene "PAGINA DE PAGO SIMULADA" && grep -q "\"plan\":\"todo\",\"plan_nombre\":\"Todo incluido\",\"periodo\":\"mensual\",\"meses\":1,\"subtotal\":15" "$PANEL_LOG"' "demo: paga el plan Todo incluido"
panel aprobar
registrarPago 22222222222222222222222222222222 todo 15.0
MES=$(sqlp "SELECT (current_date + interval '1 month')::date")
ok '[ "$CODIGO" = 200 ] && grep -q "\"activo_hasta\":\"$MES\"" "$P" && grep -q "\"estado\":\"activo\"" "$P"' "registrar_pago en una demo: activa un mes desde el pago"
ok '[ "$(sqlp "SELECT estado||plan||modulos||vence FROM empresas WHERE id = $EMP")" = "activatodopasos_avanzados,transcripcion,avisos_tukan,bienvenida_tukan,resenas$MES" ]' "la demo pasa a cliente activo con el plan que pagó (sin IA)"
seguir "/?r=cuenta&plux=aprobado"; ok 'tiene "Pago recibido" && tiene "Tu plan: Todo incluido" && tiene "Próxima renovación" && ! tiene "Estás en la <b>demo</b>" && tiene "Cancelar mi plan"' "la demo que pagó ve su cuenta activa"
# 8. Cuenta vencida (no entra): también puede pagar desde la pantalla de cuenta no disponible
panel limpiar
sqlp "UPDATE empresas SET vence = current_date - 2 WHERE id = $EMP"
seguir "/?r=cuenta"; ok 'tiene "Cuenta no disponible" && tiene "Tu plan venció" && tiene "Pagar con tarjeta" && tiene "wa.me/593983662181"' "vencida: puede pagar con tarjeta (y sigue el WhatsApp de Tukán)"
post "/?r=bloqueada" --data-urlencode "accion=pagar_tarjeta" --data-urlencode "plan=todo"; ok 'tiene "PAGINA DE PAGO SIMULADA"' "vencida: paga"
seguir "/?r=cuenta&plux=aprobado"; ok 'tiene "Cuenta no disponible" && tiene "Pago recibido" && tiene "Terminar el pago"' "vuelve antes de que llegue el aviso del Panel: ve que se recibió"
panel aprobar
registrarPago 33333333333333333333333333333333 todo 15.0
ok '[ "$CODIGO" = 200 ] && [ "$(sqlp "SELECT estado||vence FROM empresas WHERE id = $EMP")" = "activa$MES" ]' "registrar_pago en una vencida: activa un mes desde el pago"
seguir "/?r=bloqueada&plux=aprobado"; ok 'tiene "Mi cuenta" && tiene "Pago recibido" && tiene "Próxima renovación"' "ya entra: llega a Mi cuenta con el aviso"
panel modo apagado
seguir "/?r=cuenta"; ok '! tiene "pago-tarjeta" && tiene "Cancelar mi plan"' "si Tukán lo apaga en el Panel, Mi cuenta vuelve a como siempre"
sqlp "UPDATE empresas SET vence = current_date - 2 WHERE id = $EMP"
seguir "/?r=cuenta"; ok 'tiene "Cuenta no disponible" && ! tiene "Pagar con tarjeta" && tiene "wa.me/593983662181"' "vencida con la tarjeta apagada: como siempre (escribir a Tukán)"
echo "== Cambiar plan o extras con suscripción con tarjeta (Clientes de Tukán → ficha; el Panel prorratea si sube)"
BELLA_J2="$J"
panel modo activo; panel limpiar
sqlp "UPDATE empresas SET estado = 'activa', vence = current_date + 20, plan = 'todo', modulos = '' WHERE id = $EMP"
get "/?r=cuenta"; post "/?r=cuenta" --data-urlencode "accion=pagar_tarjeta" --data-urlencode "plan=todo"; ok 'tiene "PAGINA DE PAGO SIMULADA"' "el cliente se suscribe con tarjeta (Todo incluido)"
panel aprobar
registrarPago 44444444444444444444444444444444 todo 15.0; ok '[ "$CODIGO" = 200 ]' "el Panel registra el pago"
cambios() { enlog "\"accion\":\"cambiar\""; }
# Panel caído: subir se hace igual con aviso; bajar se frena con el último pago con tarjeta guardado aquí
J="$TUKAN_J"
panel modo caido
get "/?r=cliente&id=$EMP"; post "/?r=cliente&id=$EMP" --data-urlencode "accion=plan:todo_ia"
ok 'tiene "Plan Todo incluido + IA aplicado" && tiene "se ajustará cuando el Panel responda" && [ "$(sqlp "SELECT plan FROM empresas WHERE id = $EMP")" = todo_ia ]' "Panel caído: el cambio se hace igual y avisa que se ajustará"
post "/?r=cliente&id=$EMP" --data-urlencode "accion=plan:todo"
ok 'tiene "no se pueden quitar mientras dure el período pagado" && [ "$(sqlp "SELECT plan FROM empresas WHERE id = $EMP")" = todo_ia ]' "Panel caído: no deja bajar de plan durante el período pagado"
# Panel activo: sube encendiendo la IA → cambiar con el valor nuevo y prorrateo aparte
panel modo activo
sqlp "UPDATE empresas SET plan = 'todo', modulos = '' WHERE id = $EMP"
C0=$(cambios)
get "/?r=cliente&id=$EMP"; post "/?r=cliente&id=$EMP" --data-urlencode "accion=modulos" --data-urlencode "modulos[]=ia"
ok 'tiene "Módulos guardados" && tiene "queda en \$20,00 + IVA (\$23,00) desde el próximo cobro" && tiene "se cobra aparte" && tiene "/pagar/"' "sube: aviso con el valor nuevo y el prorrateo con su enlace"
ok '[ "$(cambios)" = $((C0+1)) ] && grep -q "\"accion\":\"cambiar\",\"cliente_id\":\"$EMP\",\"id\":[0-9]*,\"subtotal\":20" "$PANEL_LOG"' "el Panel recibe «cambiar» con el valor mensual nuevo sin IVA"
ok '[ "$(sqlp "SELECT modulos FROM empresas WHERE id = $EMP")" = ia ] && grep -q "\"subtotal\":20" "$PANEL_ESTADO"' "la IA queda encendida y la suscripción en el valor nuevo"
J="$BELLA_J2"
get "/?r=cuenta"; ok 'tiene "Proporcional módulos" && tiene "Terminar el pago" && ! tiene "Pagar con tarjeta"' "el cliente ve el cobro proporcional en Mi cuenta"
# Baja: apagar la IA o bajar de plan no se permite durante el período pagado
J="$TUKAN_J"
C0=$(cambios)
get "/?r=cliente&id=$EMP"; post "/?r=cliente&id=$EMP" --data-urlencode "accion=modulos"
ok 'tiene "Los módulos ya contratados no se pueden quitar mientras dure el período pagado (hasta el" && [ "$(sqlp "SELECT modulos FROM empresas WHERE id = $EMP")" = ia ]' "apagar la IA: no se permite y la IA sigue encendida"
post "/?r=cliente&id=$EMP" --data-urlencode "accion=plan:todo"
ok 'tiene "no se pueden quitar" && [ "$(sqlp "SELECT plan||modulos FROM empresas WHERE id = $EMP")" = todoia ] && [ "$(cambios)" = "$C0" ]' "bajar de plan: no se permite (ni se le pide al Panel)"
# Igual: pasar a «Todo incluido + IA» teniendo la IA encendida no cambia el valor → no se manda nada
post "/?r=cliente&id=$EMP" --data-urlencode "accion=plan:todo_ia"
ok 'tiene "Plan Todo incluido + IA aplicado" && ! tiene "desde el próximo cobro" && [ "$(cambios)" = "$C0" ]' "mismo valor: se cambia sin avisar al Panel"
# Sin suscripción con tarjeta: los cambios son como siempre
panel limpiar
post "/?r=cliente&id=$EMP" --data-urlencode "accion=modulos"
ok 'tiene "Módulos guardados" && ! tiene "no se pueden quitar" && [ "$(sqlp "SELECT modulos FROM empresas WHERE id = $EMP")" = "" ] && [ "$(cambios)" = "$C0" ]' "sin suscripción: se puede apagar la IA como siempre"
J="$BELLA_J2"
# Dejar la cuenta como estaba para las pruebas que siguen
panel limpiar
sqlp "UPDATE empresas e SET estado = a.estado, vence = a.vence, plan = a.plan, modulos = a.modulos, max_numeros = a.max_numeros, max_usuarios = a.max_usuarios, ia_tope = a.ia_tope,
      cancelar_en = a.cancelar_en, cancelar_pedido = a.cancelar_pedido, cancelar_motivo = a.cancelar_motivo FROM _emp_antes a WHERE e.id = a.id; DROP TABLE _emp_antes"
J="$TUKAN_J"

echo "== Avisos nativos de la app (Firebase SIMULADO, src/Fcm.php)"
J_FCM_ANTES="$J"
fcmreg() { curl -s -o "$P" -w '%{http_code}' --data-urlencode "accion=${5:-registrar}" --data-urlencode "dispositivo=$1" --data-urlencode "secreto=$2" --data-urlencode "token=$3" --data-urlencode "modelo=$4" --data-urlencode "version=1.0.4" "$W/fcm.php"; }
D1=$(openssl rand -hex 16); S1=$(openssl rand -hex 32); D2=$(openssl rand -hex 16); S2=$(openssl rand -hex 32)
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/fcm.php"); ok '[ "$CODIGO" = 405 ]' "fcm.php solo acepta POST"
CODIGO=$(fcmreg "$D1" "$S1" "token-dimi-web" "Pixel 8"); ok '[ "$CODIGO" = 200 ] && tiene "\"ok\":true"' "la app registra su celular"
CODIGO=$(fcmreg "$D1" "$(openssl rand -hex 32)" "token-robado" "Otro"); ok '[ "$CODIGO" = 403 ] && [ "$(sqlp "SELECT token FROM fcm_dispositivos WHERE dispositivo = '"'"'$D1'"'"'")" = token-dimi-web ]' "otro secreto: 403 y no cambia nada"
CODIGO=$(fcmreg "zz$D1" "$S1" "t" "x"); ok '[ "$CODIGO" = 400 ]' "forma mala: 400"
CODIGO=$(fcmreg "$D2" "$S2" "token-bella-web" "Moto G"); ok '[ "$CODIGO" = 200 ]' "otro celular registrado"
# La clave de Firebase: solo el personal de Tukán
CLAVEF="$(mktemp --suffix=.json)"
php -r 'echo json_encode(["type" => "service_account", "project_id" => "tukan-mensajes-prueba", "private_key_id" => "k1", "private_key" => file_get_contents(getenv("FCM_SIM_PRIVADA")),
  "client_email" => getenv("FCM_SIM_CORREO"), "token_uri" => getenv("FCM_URL") . "/token"], JSON_UNESCAPED_SLASHES);' > "$CLAVEF"
entrar bella@salon.com BellaNueva1
get "/?r=firebase"; ok '[ "$CODIGO" != 200 ] && ! tiene "Clave de Firebase del servidor"' "el administrador de un cliente no ve la página de Firebase"
seguir "/?r=firebase"; ok '! tiene "Clave de Firebase del servidor" && ! tiene "r=firebase"' "…ni siguiendo la redirección, ni en su menú"
get "/?r=app"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" -F "csrf=$(csrf)" -F "accion=subir" -F "clave=@$CLAVEF;type=application/json" "$W/?r=firebase")
ok '[ "$(sqlp "SELECT count(*) FROM ajustes WHERE clave = '"'"'fcm_clave'"'"'")" = 0 ]' "…ni puede subir la clave"
J="$TUKAN_J"
get "/?r=firebase"; ok '[ "$CODIGO" = 200 ] && tiene "Clave de Firebase del servidor" && tiene "Todavía no hay clave"' "el personal de Tukán abre Avisos de la app (Firebase)"
get "/?r=bandeja"; ok 'tiene "r=firebase"' "en el menú de Tukán"
get "/?r=firebase"
CODIGO=$(curl -s -L -o "$P" -w '%{http_code}' -b "$J" -c "$J" -F "csrf=$(csrf)" -F "accion=subir" -F "clave=@$CLAVEF;type=application/json" "$W/?r=firebase")
ok 'tiene "Clave de Firebase guardada" && tiene "tukan-mensajes-prueba" && ! tiene "PRIVATE KEY"' "sube la clave (se ve el proyecto, nunca la llave)"
ok '[ "$(sqlp "SELECT count(*) FROM ajustes WHERE clave = '"'"'fcm_clave'"'"' AND valor NOT LIKE '"'"'%PRIVATE%'"'"'")" = 1 ]' "la clave queda cifrada en la base"
printf '{"type":"otra"}' > "$CLAVEF.mala"
get "/?r=firebase"
CODIGO=$(curl -s -L -o "$P" -w '%{http_code}' -b "$J" -c "$J" -F "csrf=$(csrf)" -F "accion=subir" -F "clave=@$CLAVEF.mala;type=application/json" "$W/?r=firebase")
ok 'tiene "no es una clave de cuenta de servicio" && tiene "Guardada"' "archivo que no es la clave: se rechaza y queda la anterior"
rm -f "$CLAVEF" "$CLAVEF.mala"
# Protocolo v2: la app abre la página con &disp=&ts=&prueba= (HMAC con clave = sha256 crudo del secreto)
pruebaapp() { printf 'vincular:%s:%s' "$1" "$3" | openssl dgst -sha256 -mac HMAC -macopt "hexkey:$(printf '%s' "$2" | sha256sum | cut -d' ' -f1)" | sed 's/^.* //'; }
JA="$(mktemp)"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$JA" -c "$JA" -H "Referer: android-app://com.tukansoftware.tuwhatsapp/" "$W/?r=inicio&app=play&disp=$D1")
ok '! grep -q "tuwa_disp" "$JA"' "Referer de la app pero sin prueba: no pone cookie (el Referer ya no sirve)"
TS=$(date +%s)
CODIGO=$(curl -s -o "$P" -D "$P.h" -w '%{http_code}' -b "$JA" -c "$JA" "$W/?r=inicio&app=play&disp=$D1&ts=$TS&prueba=$(openssl rand -hex 32)")
ok '! grep -q "tuwa_disp" "$JA"' "prueba falsa: no pone cookie"
CODIGO=$(curl -s -o "$P" -D "$P.h" -w '%{http_code}' -b "$JA" -c "$JA" "$W/?r=inicio&app=play&disp=$D1&ts=$((TS-700))&prueba=$(pruebaapp "$D1" "$S1" $((TS-700)))")
ok '! grep -q "tuwa_disp" "$JA"' "prueba vencida (más de 10 minutos): no pone cookie"
CODIGO=$(curl -s -o "$P" -D "$P.h" -w '%{http_code}' -b "$JA" -c "$JA" "$W/?r=inicio&app=play&disp=$D1&ts=$TS&prueba=$(pruebaapp "$D1" "$S1" $TS)")
ok '[ "$CODIGO" = 302 ] && grep -qi "^location: /?r=inicio&app=play" "$P.h" && ! grep -qi "^location:.*disp=" "$P.h" && grep -q "tuwa_disp.*$D1\.[0-9a-f]\{32\}" "$JA"' "prueba buena: cookie firmada y 302 a la misma página sin disp, ts ni prueba"
JR="$(mktemp)"
CODIGO=$(curl -s -o "$P" -D "$P.h" -w '%{http_code}' -b "$JR" -c "$JR" "$W/?r=inicio&app=play&disp=$D1&ts=$TS&prueba=$(pruebaapp "$D1" "$S1" $TS)")
ok '! grep -q "tuwa_disp" "$JR" && ! grep -qi "^location:.*app=play$" "$P.h"' "la misma dirección usada otra vez (repetida): no sirve"
rm -f "$JR" "$P.h"
J="$JA"; get "/?r=login"; post "/?r=login" --data-urlencode "correo=dimi@tukanec.com" --data-urlencode "clave=claveSegura1" --data-urlencode "recordar=1"
DIMI_ID=$(sqlp "SELECT id FROM usuarios WHERE correo = 'dimi@tukanec.com'")
ok '[ "$(sqlp "SELECT usuario_id FROM fcm_dispositivos WHERE dispositivo = '"'"'$D1'"'"'")" = "$DIMI_ID" ]' "al entrar, el celular queda vinculado a quien entró"
ok '[ "$(sqlp "SELECT count(*) FROM sesiones_recordadas WHERE disp = '"'"'$D1'"'"'")" = 1 ]' "el «recordar este celular» guarda qué celular de la app es"
get "/?r=inicio"; ok '! tiene "activar-push-app" && ! tiene "id=\"tarjeta-fcm\"" && tiene "data-fcm=\"vinculado\""' "con la app vinculada no sale la tarjeta de activar avisos (y la página sabe que está vinculada)"
get "/?r=app"; ok 'tiene "Este celular recibe los avisos con la app Tukán Mensajes" && tiene "App Tukán Mensajes · Pixel 8" && ! tiene "Sí, avisarme en este celular"' "App en el celular: este celular con la app y en la lista (sin botón de confirmar)"
: > "$FCM_LOG"
post "/?r=app" --data-urlencode "accion=fcm_prueba"
ok 'tiene "Aviso de prueba enviado a tu celular con la app" && grep -q "token-dimi-web" "$FCM_LOG"' "aviso de prueba a la app"
: > "$FCM_LOG"
T=$(date +%s)
MSGF='{"object":"whatsapp_business_account","entry":[{"id":"200","changes":[{"field":"messages","value":{"messaging_product":"whatsapp","metadata":{"display_phone_number":"593983662181","phone_number_id":"100"},"contacts":[{"profile":{"name":"Cliente Firebase"},"wa_id":"593991117777"}],"messages":[{"from":"593991117777","id":"wamid.FCMWEB1","timestamp":"'$T'","type":"text","text":{"body":"Hola desde la web"}}]}}]}]}'
ok '[ "$(webhook "$MSGF")" = 200 ]' "llega un mensaje de un cliente"
sleep 0.5
ok 'grep -q "\"token\":\"token-dimi-web\"" "$FCM_LOG" && grep -q "Hola desde la web" "$FCM_LOG" && grep -q "\"priority\":\"HIGH\"" "$FCM_LOG"' "…y el aviso nativo sale a la app (solo datos, prioridad alta)"
# avisos=0: el celular tiene las notificaciones bloqueadas
CODIGO=$(curl -s -o "$P" -w '%{http_code}' --data-urlencode "accion=registrar" --data-urlencode "dispositivo=$D1" --data-urlencode "secreto=$S1" --data-urlencode "token=token-dimi-web" --data-urlencode "modelo=Pixel 8" --data-urlencode "avisos=0" "$W/fcm.php")
get "/?r=app"; ok '[ "$CODIGO" = 200 ] && tiene "Este celular tiene los avisos bloqueados" && tiene "Ajustes → Apps → Tukán Mensajes → Notificaciones"' "avisos=0: App en el celular dice que están bloqueados y dónde activarlos"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' --data-urlencode "accion=registrar" --data-urlencode "dispositivo=$D1" --data-urlencode "secreto=$S1" --data-urlencode "token=token-dimi-web" --data-urlencode "modelo=Pixel 8" --data-urlencode "avisos=1" "$W/fcm.php")
get "/?r=salir"
ok '[ -z "$(sqlp "SELECT usuario_id FROM fcm_dispositivos WHERE dispositivo = '"'"'$D1'"'"'")" ]' "salir desde ese celular: deja de recibir los avisos"
get "/?r=login"; post "/?r=login" --data-urlencode "correo=dimi@tukanec.com" --data-urlencode "clave=claveSegura1" --data-urlencode "recordar=1"
ok '[ "$(sqlp "SELECT usuario_id FROM fcm_dispositivos WHERE dispositivo = '"'"'$D1'"'"'")" = "$DIMI_ID" ]' "vuelve a entrar en la app: se vincula de nuevo solo"
# Cerrar esa sesión desde Mi cuenta en otro aparato: ese celular se desvincula
JPC="$TUKAN_J"; J="$JPC"
REC=$(sqlp "SELECT id FROM sesiones_recordadas WHERE disp = '$D1' ORDER BY id DESC LIMIT 1")
get "/?r=cuenta"; post "/?r=cuenta" --data-urlencode "accion=cerrar_celular" --data-urlencode "id=$REC"
ok '[ -z "$(sqlp "SELECT usuario_id FROM fcm_dispositivos WHERE dispositivo = '"'"'$D1'"'"'")" ]' "cerrar la sesión de la app desde Mi cuenta: ese celular deja de recibir avisos"
rm -f "$JA"
# Un enlace con ?disp= (sin prueba) o un Referer falso no vinculan
entrar bella@salon.com BellaNueva1
JB="$J"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -b "$J" -c "$J" -H "Referer: android-app://com.tukansoftware.tuwhatsapp/" "$W/?r=app&disp=$D2")
ok '[ -z "$(sqlp "SELECT usuario_id FROM fcm_dispositivos WHERE dispositivo = '"'"'$D2'"'"'")" ] && ! tiene "Sí, avisarme en este celular" && ! grep -q "tuwa_disp" "$J"' "enlace con ?disp= y Referer falso de la app: no vincula ni pregunta"
TS2=$(date +%s)
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -b "$J" -c "$J" "$W/?r=app&disp=$D2&ts=$TS2&prueba=$(pruebaapp "$D2" "$S2" $TS2)")
get "/?r=app"
BELLA_ID=$(sqlp "SELECT id FROM usuarios WHERE correo = 'bella@salon.com'")
ok '[ "$(sqlp "SELECT usuario_id FROM fcm_dispositivos WHERE dispositivo = '"'"'$D2'"'"'")" = "$BELLA_ID" ] && tiene "Este celular recibe los avisos con la app"' "con la prueba de la app sí se vincula"
post "/?r=app" --data-urlencode "accion=fcm_apagar"
ok 'tiene "no te llegarán avisos de la app" && tiene "Volver a activar los avisos en este celular" && [ -z "$(sqlp "SELECT usuario_id FROM fcm_dispositivos WHERE dispositivo = '"'"'$D2'"'"'")" ]' "apagar en este celular"
post "/?r=app" --data-urlencode "accion=fcm_activar"
ok 'tiene "te llegarán los avisos en este celular" && [ "$(sqlp "SELECT usuario_id FROM fcm_dispositivos WHERE dispositivo = '"'"'$D2'"'"'")" = "$BELLA_ID" ]' "volver a activarlos"
# Cambiar la contraseña desde otro aparato: TODOS sus celulares se desvinculan
entrar bella@salon.com BellaNueva1
get "/?r=cuenta"; post "/?r=cuenta" --data-urlencode "accion=mi_clave" --data-urlencode "actual=BellaNueva1" --data-urlencode "nueva=BellaNueva2" --data-urlencode "repetir=BellaNueva2"
ok '[ -z "$(sqlp "SELECT usuario_id FROM fcm_dispositivos WHERE dispositivo = '"'"'$D2'"'"'")" ]' "cambiar la contraseña: todos sus celulares dejan de recibir avisos"
get "/?r=cuenta"; post "/?r=cuenta" --data-urlencode "accion=mi_clave" --data-urlencode "actual=BellaNueva2" --data-urlencode "nueva=BellaNueva1" --data-urlencode "repetir=BellaNueva1"
J="$JB"; get "/?r=app"
ok '[ "$CODIGO" = 302 ] && [ -z "$(sqlp "SELECT usuario_id FROM fcm_dispositivos WHERE dispositivo = '"'"'$D2'"'"'")" ]' "…y como su sesión se cerró, el celular no se vuelve a vincular"
# Límite por IP con la IP real (CF-Connecting-IP)
for i in $(seq 1 20); do curl -s -o /dev/null -H "CF-Connecting-IP: 203.0.113.9" --data-urlencode "accion=registrar" --data-urlencode "dispositivo=$(openssl rand -hex 16)" --data-urlencode "secreto=$(openssl rand -hex 32)" --data-urlencode "token=tok$i" "$W/fcm.php"; done
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "CF-Connecting-IP: 203.0.113.9" --data-urlencode "accion=registrar" --data-urlencode "dispositivo=$(openssl rand -hex 16)" --data-urlencode "secreto=$(openssl rand -hex 32)" --data-urlencode "token=tokx" "$W/fcm.php")
ok '[ "$CODIGO" = 429 ]' "límite de 20 celulares nuevos por hora con la IP real (CF-Connecting-IP)"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "CF-Connecting-IP: 203.0.113.10" --data-urlencode "accion=registrar" --data-urlencode "dispositivo=$(openssl rand -hex 16)" --data-urlencode "secreto=$(openssl rand -hex 32)" --data-urlencode "token=toky" "$W/fcm.php")
ok '[ "$CODIGO" = 200 ]' "…otra IP real (aunque llegue por el mismo Cloudflare) sí puede"
CODIGO=$(fcmreg "$D2" "$S2" "" "" quitar); ok '[ "$CODIGO" = 200 ] && [ "$(sqlp "SELECT count(*) FROM fcm_dispositivos WHERE dispositivo = '"'"'$D2'"'"'")" = 0 ]' "la app quita su celular con su secreto"
J="$TUKAN_J"
get "/?r=firebase"; post "/?r=firebase" --data-urlencode "accion=quitar"
ok 'tiene "Clave de Firebase quitada" && [ "$(sqlp "SELECT count(*) FROM ajustes WHERE clave IN ('"'"'fcm_clave'"'"', '"'"'fcm_acceso'"'"')")" = 0 ]' "quitar la clave"
J="$J_FCM_ANTES"

echo "== Claves de API (módulo B: API v2 + MCP)"
get "/?r=mas";  ok 'tiene "r=claves_api" && tiene "Claves de API"' "Más: aparece Claves de API"
get "/?r=claves_api"; ok '[ "$CODIGO" = 200 ] && tiene "Crear una clave" && tiene "Todavía no tienes claves"' "pantalla de claves vacía"
post "/?r=claves_api" --data-urlencode "accion=crear" --data-urlencode "nombre=Claude de prueba" --data-urlencode "alcance=lectura" --data-urlencode "limite=60"
ok 'tiene "Cópiala ahora" && grep -qE "twk_[0-9a-f]{48}" "$P" && tiene "Claude de prueba" && tiene "Solo leer"' "crea la clave y la muestra una vez"
CLAVE_API=$(grep -oE "twk_[0-9a-f]{48}" "$P" | head -1)
get "/?r=claves_api"; ok '! tiene "$CLAVE_API" && tiene "${CLAVE_API:0:12}" && tiene "Activa" && tiene "Última vez usada: nunca"' "al recargar ya no se ve entera, solo el prefijo"
ok '[ "$(sqlp "SELECT count(*) FROM api_claves WHERE hash = encode(sha256('"'"'$CLAVE_API'"'"'::bytea), '"'"'hex'"'"')")" = 1 ] && [ "$(sqlp "SELECT count(*) FROM api_claves WHERE hash LIKE '"'"'twk_%'"'"'")" = 0 ]' "en la base solo queda el hash"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Authorization: Bearer $CLAVE_API" "$W/api_v2.php/lineas"); ok '[ "$CODIGO" = 200 ] && tiene "\"ok\":true" && tiene "Tukán ventas"' "la clave sirve en la API v2"
get "/?r=claves_api"; ok '! tiene "Última vez usada: nunca" && tiene "lineas"' "queda anotado el uso"
post "/?r=claves_api" --data-urlencode "accion=crear" --data-urlencode "nombre=" --data-urlencode "alcance=lectura"; ok 'tiene "Ponle un nombre"' "sin nombre no se crea"
ID_API=$(sqlp "SELECT id FROM api_claves WHERE hash = encode(sha256('$CLAVE_API'::bytea), 'hex')")
post "/?r=claves_api" --data-urlencode "accion=limite" --data-urlencode "id=$ID_API" --data-urlencode "limite=7"; ok 'tiene "Límite cambiado" && tiene "Límite: 7 por minuto"' "cambiar el límite"
post "/?r=claves_api" --data-urlencode "accion=revocar" --data-urlencode "id=$ID_API"; ok 'tiene "Clave revocada" && tiene "Revocada"' "revocar la clave"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' -H "Authorization: Bearer $CLAVE_API" "$W/api_v2.php/lineas"); ok '[ "$CODIGO" = 401 ] && tiene "clave_revocada"' "la clave revocada ya no sirve"

echo "== Permisos de lo nuevo"
entrar luis@tukan.com "$CLAVE_LUIS"
for R in catalogo cobros flujos equipo campos tienda claves_api; do get "/?r=$R"; ok '[ "$CODIGO" = 302 ]' "el agente no abre $R"; done
get "/?r=llamadas"; ok '[ "$CODIGO" = 200 ] && ! tiene "Apagar llamadas"' "el agente ve las llamadas pero no las apaga"
post "/?r=llamadas" --data-urlencode "accion=apagar"; ok 'tiene "Solo el administrador"' "el agente no apaga las llamadas"
get "/?r=asistente"; post "/?r=asistente" --data-urlencode "accion=etiqueta" --data-urlencode "q=1" --data-urlencode "etiqueta=x"; ok 'tiene "Solo el administrador"' "el agente pregunta pero no cambia etiquetas"
get "/?r=pedidos"; ok '[ "$CODIGO" = 200 ] && tiene "Pedidos"' "el agente sí ve los pedidos"
get "/?r=app"; ok '[ "$CODIGO" = 200 ]' "el agente puede activar la app"
get "/?r=mas"; ok 'tiene "r=pedidos" && ! tiene "r=catalogo" && tiene "r=app"' "Más del agente"
get "/?r=diagnostico"; ok '[ "$CODIGO" = 302 ]' "el agente no abre Diagnóstico"
J="$TUKAN_J"
for T in fallidos registro salud; do get "/?r=diagnostico&t=$T"; ok '[ "$CODIGO" = 200 ] && tiene "Diagnóstico" && tiene "Salud de los números"' "el administrador abre Diagnóstico ($T)"; done
get "/?r=diagnostico&t=salud&revisar=-1"; ok '[ "$CODIGO" = 200 ] && tiene "Token de Meta"' "Diagnóstico revisa la salud del número con Meta simulado"
get "/?r=diagnostico&t=mensaje&m=99999999"; ok '[ "$CODIGO" = 302 ]' "ruta de un mensaje que no existe: vuelve"
get "/?r=diagnostico&t=registro&lang=en"; ok 'tiene "Search what Meta told us"' "Diagnóstico en inglés"
get "/?r=diagnostico&lang=es"

echo "== Reseñas de Google (6 dic 2026, resenas)"
BD="${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}"
get "/?r=resenas"; ok '[ "$CODIGO" = 200 ] && tiene "Reseñas de Google" && tiene "Cómo va" && tiene "Contestar una reseña"' "la pantalla de Reseñas abre"
get "/?r=mas"; ok 'tiene "r=resenas"' "Más lleva Reseñas de Google"
post "/?r=resenas" --data-urlencode "accion=guardar" --data-urlencode "activo=1" --data-urlencode "enlace=https://evil.com/review" --data-urlencode "cuando=entregado" --data-urlencode "horas=2" --data-urlencode "dias=90"
ok 'tiene "no es de Google"' "no acepta un enlace que no es de Google"
post "/?r=resenas" --data-urlencode "accion=guardar" --data-urlencode "activo=1" --data-urlencode "enlace=g.page/mi-tienda/review" --data-urlencode "cuando=ambos" --data-urlencode "horas=0" --data-urlencode "dias=90"
ok 'tiene "encendidas" && tiene "https://g.page/mi-tienda/review"' "guarda el enlace corto (arma https://)"
RC=$(psql -tA -d "$BD" -c "SELECT c.id FROM contactos c JOIN lineas l ON l.id = c.linea_id WHERE l.phone_number_id = '100' AND c.telefono = '593991111111'")
TIPO0=$(psql -tA -d "$BD" -c "SELECT tipo || '|' || marketing FROM contactos WHERE id = $RC")
psql -qc "UPDATE contactos SET tipo = 'cliente', marketing = 'sin_dato' WHERE id = $RC" -d "$BD"
get "/?r=chat&c=$RC"; ok 'tiene "Pedir reseña"' "el chat tiene el botón «⭐ Pedir reseña»"
post "/?r=chat&c=$RC" --data-urlencode "accion=pedir_resena"
ok 'tiene "Pedido de reseña enviado" || tiene "Reseña pedida" || tiene "no se repite"' "el botón pide la reseña"
RT=$(psql -tA -d "$BD" -c "SELECT token FROM resenas_pedidos ORDER BY id DESC LIMIT 1")
ok '[ -n "$RT" ]' "queda el pedido con su token"
CODIGO=$(curl -s -o "$P" -D "$P.h" -w '%{http_code}' -A "Mozilla/5.0 (iPhone)" "$W/r.php?t=$RT")
ok '[ "$CODIGO" = 302 ] && grep -qi "^location: https://g.page/mi-tienda/review" "$P.h"' "r.php redirige a Google"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/r.php?t=zzzzzzzzzzzz"); ok '[ "$CODIGO" = 404 ]' "r.php con un código que no existe: 404"
get "/?r=resenas"; ok 'tiene "tocó el enlace 1 vez" || tiene "no lo ha tocado"' "la lista muestra los toques"
psql -qc "UPDATE contactos SET tipo = '${TIPO0%%|*}', marketing = '${TIPO0##*|}' WHERE id = $RC" -d "$BD"
get "/?r=resenas&lang=en"; ok 'tiene "<html lang=\"en\""' "Reseñas en inglés abre"
get "/?r=resenas&lang=es"

echo "== Idiomas (botón 🌐)"
get "/?r=bandeja&lang=en"
ok 'tiene "<html lang=\"en\"" && tiene ">Inbox<" && tiene "tukan-idioma" && tiene "r=bandeja&amp;lang=fr"' "la bandeja en inglés con el botón 🌐"
ok 'tiene "window.TUKAN_TR=" && tiene "\"Copiar\":\"Copy\""' "los textos del JavaScript también van en inglés"
ok '[ "$(PGPASSWORD="${PGPASSWORD:-}" psql -tAc "SELECT count(*) FROM usuarios WHERE idioma = '"'"'en'"'"'" -d "${TUWA_DB_PRUEBA:-tuwhatsapp_prueba}")" -ge 1 ]' "el idioma queda guardado en la cuenta del usuario"
get "/?r=bandeja";  ok 'tiene ">Inbox<"' "sin ?lang sigue en inglés (se recuerda)"
get "/?r=nuevos";   ok 'grep -q "\"sin_leer\"" "$P" && ! tiene "<html"' "las respuestas JSON no se tocan"
get "/?r=bandeja&lang=fr"; ok 'tiene "<html lang=\"fr\"" && tiene ">Boîte de réception<"' "en francés"
get "/?r=bandeja&lang=es"; ok 'tiene "<html lang=\"es\"" && tiene ">Bandeja<" && ! tiene "window.TUKAN_TR={\""' "de vuelta en español, sin traducción"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/privacidad.php?lang=pt"); ok '[ "$CODIGO" = 200 ] && tiene "tukan-idioma" && tiene "<html lang=\"pt\""' "páginas públicas con el botón 🌐"
CODIGO=$(curl -s -o "$P" -w '%{http_code}' "$W/?r=login&lang=it"); ok '[ "$CODIGO" = 200 ] || [ "$CODIGO" = 302 ]' "entrar con otro idioma no falla"

# (6 dic 2026, voz) «Dímelo por voz»: pantalla, celulares del dueño, una pregunta y un borrador aprobado (IA simulada: «JSON:{...}» es lo que contesta)
echo "== Dímelo por voz"
get "/?r=voz"; ok '[ "$CODIGO" = 200 ] && tiene "Dímelo por voz" && tiene "Celulares del dueño" && tiene "Preparar borrador" && sin_notr_en_campos' "pantalla Dímelo por voz"
get "/?r=mas"; ok 'tiene "r=voz"' "Más tiene Dímelo por voz"
post "/?r=voz" --data-urlencode "accion=celulares" --data-urlencode "celulares=0991112233 Dueño"; ok 'tiene "Guardado: 1 celular del dueño" && tiene "+593991112233 Dueño"' "guardar el celular del dueño"
post "/?r=voz" --data-urlencode "accion=celulares" --data-urlencode "celulares=123"; ok 'tiene "no es válido"' "celular inválido"
post "/?r=voz" --data-urlencode "accion=orden" --data-urlencode "texto=¿Cuánto vendimos esta semana?"; ok 'tiene "Respondida" && tiene "Esta semana te escribieron" && tiene "Historial de órdenes"' "una pregunta se contesta en la pantalla"
VLID=$(sqli "SELECT linea_id FROM voz_ordenes ORDER BY id DESC LIMIT 1")
VNOM=$(sqli "SELECT nombre FROM contactos c WHERE linea_id = $VLID AND tipo <> 'personal' AND nombre <> '' AND (SELECT count(*) FROM contactos d WHERE d.linea_id = c.linea_id AND d.nombre = c.nombre) = 1 ORDER BY ultimo_entrante DESC NULLS LAST LIMIT 1")
post "/?r=voz" --data-urlencode "accion=orden" --data-urlencode 'texto=JSON:{"accion":"mensaje_cliente","contacto":"'"$VNOM"'","texto":"Hola, te escribo desde Dímelo por voz"}'
ok 'tiene "Esperando tu aprobación" && tiene "✅ Aprobar" && tiene "te escribo desde Dímelo por voz"' "borrador con Aprobar y Cancelar"
VO=$(sqli "SELECT id FROM voz_ordenes ORDER BY id DESC LIMIT 1")
post "/?r=voz" --data-urlencode "accion=aprobar" --data-urlencode "o=$VO"; ok '(tiene "Mensaje enviado a" || tiene "quedó en Pendientes") && tiene "Aprobada y hecha"' "aprobar el borrador desde el panel"
post "/?r=voz" --data-urlencode "accion=aprobar" --data-urlencode "o=$VO"; ok 'tiene "ya se aprobó"' "no se aprueba dos veces"

echo
echo "Resultado: $BIEN bien, $MAL mal"
[ "$MAL" = 0 ] && echo "TODO BIEN" || echo "HAY FALLAS"
[ "$MAL" = 0 ]
