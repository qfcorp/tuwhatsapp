-- WhatsApp Tukán: base de datos completa (PostgreSQL).
-- Se puede correr muchas veces: no borra nada que ya exista.
BEGIN;

CREATE TABLE IF NOT EXISTS usuarios (
    id          serial PRIMARY KEY,
    nombre      text NOT NULL,
    correo      text NOT NULL UNIQUE,
    clave       text NOT NULL,
    creado      timestamptz NOT NULL DEFAULT now()
);

-- Cada número de WhatsApp conectado (Tukán, y después QF Producciones).
CREATE TABLE IF NOT EXISTS lineas (
    id                  serial PRIMARY KEY,
    nombre              text NOT NULL,
    telefono            text NOT NULL DEFAULT '',
    phone_number_id     text UNIQUE,
    waba_id             text NOT NULL DEFAULT '',
    token_cifrado       text NOT NULL DEFAULT '',
    activa              boolean NOT NULL DEFAULT true,
    -- Tope de gasto en Meta (dólares por mes) y aviso al llegar a este porcentaje
    tope_mensual        numeric(10,2) NOT NULL DEFAULT 12,
    aviso_pct           integer NOT NULL DEFAULT 80 CHECK (aviso_pct BETWEEN 10 AND 100),
    -- Respuestas automáticas
    auto_activo         boolean NOT NULL DEFAULT false,
    regla_solo_clientes boolean NOT NULL DEFAULT true,
    regla_palabras      boolean NOT NULL DEFAULT true,
    palabras            text NOT NULL DEFAULT 'precio, precios, costo, cotizacion, demo, plan, planes, pago, pagar, factura, informacion, info, horario, sistema, programa, tusalon, tuguarderia, tuhospedaje, soporte, ayuda',
    regla_horario       boolean NOT NULL DEFAULT true,
    horario             text NOT NULL DEFAULT '{"1":["08:00","18:00"],"2":["08:00","18:00"],"3":["08:00","18:00"],"4":["08:00","18:00"],"5":["08:00","18:00"],"6":["09:00","13:00"],"7":null}',
    regla_una_vez       boolean NOT NULL DEFAULT true,
    horas_silencio      integer NOT NULL DEFAULT 12 CHECK (horas_silencio BETWEEN 1 AND 168),
    max_auto            integer NOT NULL DEFAULT 3 CHECK (max_auto BETWEEN 1 AND 10),
    mensaje_menu        text NOT NULL DEFAULT 'Hola, gracias por escribir a Tukán Software. Responde con el número de lo que necesitas:',
    opciones            text NOT NULL DEFAULT '[{"titulo":"Precios y planes","respuesta":"Nuestros precios son por cotización según los módulos que necesites. Cuéntanos qué tipo de negocio tienes y te enviamos la cotización.","humano":false},{"titulo":"Pedir una demo","respuesta":"¡Con gusto! Escríbenos el nombre de tu negocio y la ciudad, y te preparamos la demo.","humano":false},{"titulo":"Hablar con una persona","respuesta":"Perfecto, en un momento te atiende una persona del equipo.","humano":true}]',
    creado              timestamptz NOT NULL DEFAULT now()
);

-- Conexión con código QR (Embedded Signup de Meta, coexistencia con la app WhatsApp Business del celular)
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS conectado_por      text NOT NULL DEFAULT 'manual';   -- manual | qr
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS coexistencia       boolean NOT NULL DEFAULT false;   -- el número sigue en la app del celular
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS conectado_en       timestamptz;
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS sync_contactos     text NOT NULL DEFAULT '';         -- '' | ok:<request_id> | error:<texto>
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS sync_historial     text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS historial_progreso integer NOT NULL DEFAULT 0;
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS historial_estado   text NOT NULL DEFAULT '';         -- '' | recibiendo | completo | rechazado
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS pin_cifrado        text NOT NULL DEFAULT '';         -- PIN de 2 pasos (solo números nuevos)

CREATE TABLE IF NOT EXISTS contactos (
    id              serial PRIMARY KEY,
    linea_id        integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    telefono        text NOT NULL,
    nombre          text NOT NULL DEFAULT '',
    nombre_whatsapp text NOT NULL DEFAULT '',
    tipo            text NOT NULL DEFAULT 'desconocido' CHECK (tipo IN ('personal', 'cliente', 'desconocido')),
    notas           text NOT NULL DEFAULT '',
    ultimo_entrante timestamptz,
    gratis_hasta    timestamptz,          -- vino de un anuncio "Enviar WhatsApp": 72 horas sin cobro
    silencio_hasta  timestamptz,          -- pidió hablar con una persona: no se contesta solo
    creado          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (linea_id, telefono)
);

CREATE TABLE IF NOT EXISTS mensajes (
    id          bigserial PRIMARY KEY,
    linea_id    integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    contacto_id integer NOT NULL REFERENCES contactos(id) ON DELETE CASCADE,
    direccion   text NOT NULL CHECK (direccion IN ('entra', 'sale')),
    origen      text NOT NULL CHECK (origen IN ('cliente', 'panel', 'auto', 'celular', 'pendiente')),
    tipo        text NOT NULL DEFAULT 'texto' CHECK (tipo IN ('texto', 'plantilla', 'otro')),
    texto       text NOT NULL DEFAULT '',
    plantilla   text,
    wamid       text UNIQUE,
    estado      text NOT NULL DEFAULT 'recibido'
                CHECK (estado IN ('recibido', 'enviando', 'enviado', 'entregado', 'leido', 'fallido', 'bloqueado')),
    error       text,
    categoria   text CHECK (categoria IN ('servicio', 'utilidad', 'marketing', 'autenticacion')),
    costo       numeric(10,5) NOT NULL DEFAULT 0,
    motivo      text,                      -- por qué se contestó solo o no (mensajes que entran)
    leido       boolean NOT NULL DEFAULT true,
    usuario_id  integer REFERENCES usuarios(id) ON DELETE SET NULL,
    creado      timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS mensajes_contacto ON mensajes (contacto_id, creado);
CREATE INDEX IF NOT EXISTS mensajes_linea ON mensajes (linea_id, creado);
CREATE INDEX IF NOT EXISTS mensajes_sin_leer ON mensajes (linea_id) WHERE NOT leido;

-- Mensajes para enviar a mano desde el celular (gratis)
CREATE TABLE IF NOT EXISTS pendientes (
    id          serial PRIMARY KEY,
    linea_id    integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    telefono    text NOT NULL,
    nombre      text NOT NULL DEFAULT '',
    texto       text NOT NULL,
    origen      text NOT NULL DEFAULT 'manual',
    estado      text NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente', 'enviado', 'descartado')),
    creado      timestamptz NOT NULL DEFAULT now(),
    hecho_en    timestamptz
);
CREATE INDEX IF NOT EXISTS pendientes_abiertos ON pendientes (linea_id) WHERE estado = 'pendiente';

CREATE TABLE IF NOT EXISTS ajustes (
    clave text PRIMARY KEY,
    valor text NOT NULL
);
INSERT INTO ajustes (clave, valor) VALUES
    ('precio_marketing', '0.0740'),
    ('precio_utilidad', '0.0113'),
    ('precio_autenticacion', '0.0113'),
    ('precio_servicio', '0')
ON CONFLICT (clave) DO NOTHING;

-- Avisos de gasto ya enviados (uno por nivel y por mes)
CREATE TABLE IF NOT EXISTS avisos_gasto (
    linea_id integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    mes      date NOT NULL,
    nivel    integer NOT NULL,
    PRIMARY KEY (linea_id, mes, nivel)
);

-- Lo que llega de Meta (para revisar problemas); se borra a los 30 días
CREATE TABLE IF NOT EXISTS webhook_log (
    id       bigserial PRIMARY KEY,
    recibido timestamptz NOT NULL DEFAULT now(),
    cuerpo   text NOT NULL,
    error    text
);

CREATE TABLE IF NOT EXISTS intentos_login (
    ip     text NOT NULL,
    creado timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS intentos_login_ip ON intentos_login (ip, creado);


-- ---------------------------------------------------------------------
-- Cuentas por cliente (empresas). Cada empresa ve solo lo suyo.
-- Lo que ya existía pasa a la empresa 1 "Tukán Software"; el primer usuario queda como super (personal de Tukán).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS empresas (
    id                serial PRIMARY KEY,
    nombre            text NOT NULL,
    estado            text NOT NULL DEFAULT 'activa' CHECK (estado IN ('demo', 'activa', 'suspendida')),
    vence             date,
    max_numeros       integer NOT NULL DEFAULT 1 CHECK (max_numeros BETWEEN 0 AND 100),
    max_usuarios      integer NOT NULL DEFAULT 3 CHECK (max_usuarios BETWEEN 1 AND 500),
    contacto          text NOT NULL DEFAULT '',
    telefono          text NOT NULL DEFAULT '',
    correo            text NOT NULL DEFAULT '',
    notas             text NOT NULL DEFAULT '',
    motivo_suspension text NOT NULL DEFAULT '',
    api_token_hash    text NOT NULL DEFAULT '',
    creado            timestamptz NOT NULL DEFAULT now()
);
INSERT INTO empresas (id, nombre, max_numeros, max_usuarios)
    SELECT 1, 'Tukán Software', 20, 50 WHERE NOT EXISTS (SELECT 1 FROM empresas WHERE id = 1);
SELECT setval(pg_get_serial_sequence('empresas', 'id'), GREATEST((SELECT max(id) FROM empresas), 1));

ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS empresa_id integer REFERENCES empresas(id) ON DELETE CASCADE;
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS rol        text NOT NULL DEFAULT 'admin';
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS super      boolean NOT NULL DEFAULT false;
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS activo     boolean NOT NULL DEFAULT true;
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS idioma     varchar(2);   -- idioma elegido con el botón 🌐 (null = español)
UPDATE usuarios SET empresa_id = 1 WHERE empresa_id IS NULL;
UPDATE usuarios SET super = true
    WHERE id = (SELECT min(id) FROM usuarios) AND NOT EXISTS (SELECT 1 FROM usuarios WHERE super);
ALTER TABLE usuarios ALTER COLUMN empresa_id SET NOT NULL;
DO $$ BEGIN
    ALTER TABLE usuarios ADD CONSTRAINT usuarios_rol CHECK (rol IN ('admin', 'agente'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

ALTER TABLE lineas ADD COLUMN IF NOT EXISTS empresa_id integer REFERENCES empresas(id) ON DELETE CASCADE;
UPDATE lineas SET empresa_id = 1 WHERE empresa_id IS NULL;
ALTER TABLE lineas ALTER COLUMN empresa_id SET NOT NULL;
CREATE INDEX IF NOT EXISTS lineas_empresa ON lineas (empresa_id);
CREATE INDEX IF NOT EXISTS usuarios_empresa ON usuarios (empresa_id);


-- ---------------------------------------------------------------------
-- Campañas masivas con plantillas, permiso de promociones y etiquetas
-- ---------------------------------------------------------------------
ALTER TABLE mensajes DROP CONSTRAINT IF EXISTS mensajes_origen_check;   -- con TODOS los orígenes (también los de más abajo), para que se pueda correr otra vez con datos
ALTER TABLE mensajes ADD CONSTRAINT mensajes_origen_check
    CHECK (origen IN ('cliente', 'panel', 'auto', 'celular', 'pendiente', 'campania', 'bot', 'flujo', 'tienda', 'api'));

-- marketing: sin_dato | acepta (dio permiso para promociones) | baja (pidió no recibir más)
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS marketing    text NOT NULL DEFAULT 'sin_dato';
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS marketing_en timestamptz;
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS etiquetas    text NOT NULL DEFAULT '';   -- separadas por coma: vip, quito
DO $$ BEGIN
    ALTER TABLE contactos ADD CONSTRAINT contactos_marketing CHECK (marketing IN ('sin_dato', 'acepta', 'baja'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

CREATE TABLE IF NOT EXISTS campanias (
    id              serial PRIMARY KEY,
    linea_id        integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    nombre          text NOT NULL,
    plantilla       text NOT NULL,
    idioma          text NOT NULL,
    categoria       text NOT NULL,
    cuerpo          text NOT NULL,
    datos           text NOT NULL DEFAULT '[]',     -- [{"tipo":"nombre"} | {"tipo":"fijo","valor":"..."}] por cada {{n}}
    filtro_tipo     text NOT NULL DEFAULT 'cliente',
    filtro_etiqueta text NOT NULL DEFAULT '',
    solo_acepta     boolean NOT NULL DEFAULT true,
    por_minuto      integer NOT NULL DEFAULT 30 CHECK (por_minuto BETWEEN 1 AND 600),
    estado          text NOT NULL DEFAULT 'enviando' CHECK (estado IN ('enviando', 'pausada', 'terminada', 'cancelada')),
    motivo_pausa    text NOT NULL DEFAULT '',
    usuario_id      integer REFERENCES usuarios(id) ON DELETE SET NULL,
    creado          timestamptz NOT NULL DEFAULT now(),
    terminado       timestamptz
);
CREATE INDEX IF NOT EXISTS campanias_linea ON campanias (linea_id, creado);

CREATE TABLE IF NOT EXISTS campania_envios (
    id          bigserial PRIMARY KEY,
    campania_id integer NOT NULL REFERENCES campanias(id) ON DELETE CASCADE,
    contacto_id integer NOT NULL REFERENCES contactos(id) ON DELETE CASCADE,
    estado      text NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente', 'enviado', 'fallido', 'omitido')),
    mensaje_id  bigint REFERENCES mensajes(id) ON DELETE SET NULL,
    error       text,
    enviado_en  timestamptz,
    UNIQUE (campania_id, contacto_id)
);
CREATE INDEX IF NOT EXISTS campania_envios_pendientes ON campania_envios (campania_id) WHERE estado = 'pendiente';


-- ---------------------------------------------------------------------
-- Varios agentes: a quién está asignada cada conversación y respuestas rápidas
-- ---------------------------------------------------------------------
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS asignado_a integer REFERENCES usuarios(id) ON DELETE SET NULL;
CREATE INDEX IF NOT EXISTS contactos_asignado ON contactos (linea_id, asignado_a);

CREATE TABLE IF NOT EXISTS respuestas_rapidas (
    id       serial PRIMARY KEY,
    linea_id integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    atajo    text NOT NULL,
    texto    text NOT NULL,
    creado   timestamptz NOT NULL DEFAULT now(),
    UNIQUE (linea_id, atajo)
);


-- ---------------------------------------------------------------------
-- Conector con el Panel Tukán Central (protocolo v1: entrar con un toque y cifras)
-- ---------------------------------------------------------------------
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS creado_por_central boolean NOT NULL DEFAULT false;
CREATE TABLE IF NOT EXISTS tukan_central_nonces (
    nonce char(32) PRIMARY KEY,
    vence timestamptz NOT NULL
);
CREATE INDEX IF NOT EXISTS tukan_central_nonces_vence ON tukan_central_nonces (vence);
CREATE TABLE IF NOT EXISTS tukan_central_pedidos (
    ip     text NOT NULL,
    minuto timestamptz NOT NULL,
    n      integer NOT NULL DEFAULT 1,
    PRIMARY KEY (ip, minuto)
);


-- Términos y condiciones aceptados por el administrador del cliente (una vez por versión)
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS terminos_version      text NOT NULL DEFAULT '';
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS terminos_aceptados_en timestamptz;
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS terminos_aceptado_por integer REFERENCES usuarios(id) ON DELETE SET NULL;
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS terminos_ip           text NOT NULL DEFAULT '';

COMMIT;


-- ---------------------------------------------------------------------
-- Módulos por cliente (se encienden o apagan desde Clientes de Tukán).
-- Las cuentas que ya existían quedan con todo encendido (no se les quita nada).
-- ---------------------------------------------------------------------
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS modulos text NOT NULL
    DEFAULT 'campanias,agentes,embudo,seguimientos,reportes,ia,enlaces,integraciones';


-- ---------------------------------------------------------------------
-- Fotos, audios, videos y documentos en los chats, y mensajes con botones
-- ---------------------------------------------------------------------
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS media_id     text;      -- id de Meta (lo que llega)
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS media_mime   text;
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS media_nombre text;
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS media_ruta   text;      -- dónde quedó guardado (carpeta archivos)
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS media_bytes  integer;
ALTER TABLE mensajes DROP CONSTRAINT IF EXISTS mensajes_tipo_check;
ALTER TABLE mensajes ADD CONSTRAINT mensajes_tipo_check
    CHECK (tipo IN ('texto', 'plantilla', 'otro', 'imagen', 'audio', 'video', 'documento', 'sticker', 'botones', 'ubicacion'));
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS menu_botones boolean NOT NULL DEFAULT true;   -- menú con botones de WhatsApp


-- ---------------------------------------------------------------------
-- Módulo Embudo de ventas: cada conversación puede estar en una etapa y tener un valor
-- ---------------------------------------------------------------------
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS etapa        text;          -- null = fuera del embudo
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS valor        numeric(12,2) NOT NULL DEFAULT 0;
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS etapa_cambio timestamptz;
ALTER TABLE contactos DROP CONSTRAINT IF EXISTS contactos_etapa_check;
ALTER TABLE contactos ADD CONSTRAINT contactos_etapa_check
    CHECK (etapa IS NULL OR etapa IN ('nuevo', 'interesado', 'cotizado', 'ganado', 'perdido'));
CREATE INDEX IF NOT EXISTS contactos_etapa ON contactos (linea_id, etapa) WHERE etapa IS NOT NULL;


-- ---------------------------------------------------------------------
-- Módulo Seguimientos: mensajes programados (los manda bin/campanias.php cada minuto)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS seguimientos (
    id            serial PRIMARY KEY,
    linea_id      integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    contacto_id   integer NOT NULL REFERENCES contactos(id) ON DELETE CASCADE,
    usuario_id    integer REFERENCES usuarios(id) ON DELETE SET NULL,
    texto         text NOT NULL,
    cuando        timestamptz NOT NULL,
    solo_sin_respuesta boolean NOT NULL DEFAULT true,   -- si la persona escribió después de programarlo, no se manda
    estado        text NOT NULL DEFAULT 'programado'
                  CHECK (estado IN ('programado', 'enviado', 'pendiente', 'omitido', 'cancelado', 'fallido')),
    resultado     text NOT NULL DEFAULT '',
    creado        timestamptz NOT NULL DEFAULT now(),
    hecho_en      timestamptz
);
CREATE INDEX IF NOT EXISTS seguimientos_por_mandar ON seguimientos (cuando) WHERE estado = 'programado';


-- ---------------------------------------------------------------------
-- Módulo Enlaces: enlace corto (cuenta los clics) que abre WhatsApp con un texto listo
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS enlaces (
    id        serial PRIMARY KEY,
    linea_id  integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    codigo    text NOT NULL UNIQUE,
    nombre    text NOT NULL,
    texto     text NOT NULL DEFAULT '',
    clics     integer NOT NULL DEFAULT 0,
    activo    boolean NOT NULL DEFAULT true,
    creado    timestamptz NOT NULL DEFAULT now()
);


-- ---------------------------------------------------------------------
-- Módulo Integraciones: avisar a otro programa cuando llega un mensaje (webhook de salida firmado)
-- ---------------------------------------------------------------------
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS aviso_url      text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS aviso_secreto  text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS aviso_error    text NOT NULL DEFAULT '';   -- último error al avisar


-- ---------------------------------------------------------------------
-- Módulo Asistente con IA: usa la IA COMPARTIDA de Tukán (src/tukan_ia.php, clave en /etc/tukan-ia.env,
-- la configura tukan-central/deploy/configurar_ia.sh). Tablas estándar de la librería (gasto por cuenta y mes).
-- ---------------------------------------------------------------------
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS ia_conocimiento text NOT NULL DEFAULT '';
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS ia_tope numeric(8,2) NOT NULL DEFAULT 3;   -- USD al mes por cuenta (el cliente no lo ve)
DROP TABLE IF EXISTS ia_uso;   -- versión de prueba anterior (nunca se instaló)
CREATE TABLE IF NOT EXISTS tukan_ia_faq (
  id BIGSERIAL PRIMARY KEY,
  pregunta VARCHAR(500) NOT NULL,
  pregunta_normalizada VARCHAR(500) NOT NULL,
  respuesta TEXT NOT NULL,
  usos INTEGER NOT NULL DEFAULT 0,
  origen VARCHAR(12) NOT NULL DEFAULT 'automatica',
  aprobada SMALLINT NOT NULL DEFAULT 0,
  fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS tukan_ia_faq_norm ON tukan_ia_faq (pregunta_normalizada);
CREATE TABLE IF NOT EXISTS tukan_ia_gasto (
  negocio_id VARCHAR(64) NOT NULL,      -- id de la empresa (cliente)
  mes CHAR(7) NOT NULL,                 -- '2026-10'
  costo_usd DECIMAL(12,6) NOT NULL DEFAULT 0,
  llamadas INTEGER NOT NULL DEFAULT 0,
  fallidas INTEGER NOT NULL DEFAULT 0,
  tokens_entrada BIGINT NOT NULL DEFAULT 0,
  tokens_salida BIGINT NOT NULL DEFAULT 0,
  ahorradas INTEGER NOT NULL DEFAULT 0,
  ayudas_nuevas INTEGER NOT NULL DEFAULT 0,
  actualizado TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (negocio_id, mes)
);


-- ---------------------------------------------------------------------
-- Panel Tukán Central, protocolo v2 (27 oct 2026): crear y manejar demos desde el panel.
--   empresas.origen: de dónde vino cada cliente (super = Clientes de Tukán, central = demo creada desde el Panel Tukán Central).
--   empresas.plan: el plan elegido (basico, negocio, pro); vacío en las cuentas de antes (se deduce de sus módulos).
--   empresas.estado_antes: demo o activa antes de suspenderla (para volver a lo mismo al reactivar).
--   tukan_central_pedidos.rechazados: límite de 30 pedidos rechazados (401) por minuto por IP (además de 120 en total).
--   tukan_central_operaciones: cada "ejecutar" del panel con su clave de operación (no se crea una demo dos veces si el
--                   panel reintenta). Guarda la respuesta SIN contraseñas. Se borran a los 90 días.
--   tukan_central_registro: qué hizo el panel en cada cuenta (quién, qué y la clave de operación).
-- ---------------------------------------------------------------------
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS origen       text NOT NULL DEFAULT 'super';
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS plan         text;
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS estado_antes text;
ALTER TABLE tukan_central_pedidos ADD COLUMN IF NOT EXISTS rechazados integer NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS tukan_central_operaciones (
    operacion_id char(32) PRIMARY KEY,
    accion       varchar(40) NOT NULL,
    cliente_id   varchar(80),
    cuerpo_hash  char(43) NOT NULL,               -- el mismo valor que "bh" del token
    estado       varchar(10) NOT NULL CHECK (estado IN ('en_curso', 'ok', 'error')),
    http         integer,
    respuesta    text,                            -- JSON de la respuesta SIN claves
    email        varchar(120) NOT NULL,
    creado       timestamptz NOT NULL DEFAULT now(),
    terminado    timestamptz
);
CREATE INDEX IF NOT EXISTS tukan_central_operaciones_creado ON tukan_central_operaciones (creado);

CREATE TABLE IF NOT EXISTS tukan_central_registro (
    id         bigserial PRIMARY KEY,
    empresa_id integer NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    momento    timestamptz NOT NULL DEFAULT now(),
    quien      text NOT NULL,                     -- "Panel Tukán Central · Dimitry <correo>"
    texto      text NOT NULL
);
CREATE INDEX IF NOT EXISTS tukan_central_registro_empresa ON tukan_central_registro (empresa_id, momento);


-- =====================================================================
-- 28 oct 2026: TODO INCLUIDO (un solo plan de ~$20; solo la IA se cobra aparte) y las funciones para competir con Mercately.
-- =====================================================================
ALTER TABLE empresas ALTER COLUMN modulos SET DEFAULT '';            -- extras encendidos (hoy solo "ia")

ALTER TABLE mensajes DROP CONSTRAINT IF EXISTS mensajes_origen_check;
ALTER TABLE mensajes ADD CONSTRAINT mensajes_origen_check
    CHECK (origen IN ('cliente', 'panel', 'auto', 'celular', 'pendiente', 'campania', 'bot', 'flujo', 'tienda', 'api'));

-- Agente con IA que contesta solo (extra "ia")
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS bot_activo        boolean NOT NULL DEFAULT false;
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS bot_cuando        text NOT NULL DEFAULT 'siempre';     -- siempre | fuera_horario
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS bot_nombre        text NOT NULL DEFAULT '';            -- cómo se presenta
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS bot_max_dia       integer NOT NULL DEFAULT 20;          -- respuestas del bot por persona al día
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS bot_vende         boolean NOT NULL DEFAULT true;        -- puede armar el carrito con el catálogo
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS callar_al_atender boolean NOT NULL DEFAULT true;        -- si alguien del equipo contesta, lo automático se calla
DO $$ BEGIN
    ALTER TABLE lineas ADD CONSTRAINT lineas_bot_cuando CHECK (bot_cuando IN ('siempre', 'fuera_horario'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
DO $$ BEGIN
    ALTER TABLE lineas ADD CONSTRAINT lineas_bot_max_dia CHECK (bot_max_dia BETWEEN 1 AND 100);
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

-- Reparto automático de conversaciones
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS reparto        text NOT NULL DEFAULT 'manual';          -- manual | turnos | menos_carga
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS reparto_reglas text NOT NULL DEFAULT '[]';               -- [{"palabras":"factura, pago","usuario_id":3}]
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS reparto_ultimo integer;                                  -- a quién le tocó la última (turnos)
DO $$ BEGIN
    ALTER TABLE lineas ADD CONSTRAINT lineas_reparto CHECK (reparto IN ('manual', 'turnos', 'menos_carga'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
ALTER TABLE usuarios  ADD COLUMN IF NOT EXISTS disponible   boolean NOT NULL DEFAULT true;          -- "Disponible / Ausente"
ALTER TABLE usuarios  ADD COLUMN IF NOT EXISTS recibe_chats boolean NOT NULL DEFAULT true;          -- entra en el reparto
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS asignado_en  timestamptz;

-- Campos personalizados del cliente
CREATE TABLE IF NOT EXISTS campos (
    id       serial PRIMARY KEY,
    linea_id integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    clave    text NOT NULL,
    nombre   text NOT NULL,
    tipo     text NOT NULL DEFAULT 'texto' CHECK (tipo IN ('texto', 'numero', 'fecha', 'lista')),
    opciones text NOT NULL DEFAULT '',            -- para "lista": separadas por coma
    orden    integer NOT NULL DEFAULT 0,
    UNIQUE (linea_id, clave)
);
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS datos jsonb NOT NULL DEFAULT '{}';

-- De qué anuncio llegó cada cliente (Meta manda "referral" en el primer mensaje desde un anuncio "Enviar WhatsApp")
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS origen_tipo   text;          -- anuncio | publicacion
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS origen_id     text;
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS origen_titulo text;
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS origen_url    text;
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS origen_en     timestamptz;
CREATE TABLE IF NOT EXISTS anuncios_llegadas (
    id          bigserial PRIMARY KEY,
    linea_id    integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    contacto_id integer NOT NULL REFERENCES contactos(id) ON DELETE CASCADE,
    anuncio_id  text NOT NULL,
    titulo      text NOT NULL DEFAULT '',
    url         text NOT NULL DEFAULT '',
    tipo        text NOT NULL DEFAULT 'anuncio',
    creado      timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS anuncios_llegadas_linea ON anuncios_llegadas (linea_id, creado);

-- Catálogo, carrito y pedidos
CREATE TABLE IF NOT EXISTS productos (
    id          serial PRIMARY KEY,
    linea_id    integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    codigo      text NOT NULL DEFAULT '',
    nombre      text NOT NULL,
    descripcion text NOT NULL DEFAULT '',
    precio      numeric(12,2) NOT NULL DEFAULT 0 CHECK (precio >= 0),
    stock       integer,                       -- null = no se controla
    activo      boolean NOT NULL DEFAULT true,
    foto_ruta   text,
    creado      timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS productos_linea ON productos (linea_id, activo);

CREATE TABLE IF NOT EXISTS pedidos (
    id             serial PRIMARY KEY,
    linea_id       integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    contacto_id    integer REFERENCES contactos(id) ON DELETE SET NULL,
    numero         integer NOT NULL,
    estado         text NOT NULL DEFAULT 'carrito'
                   CHECK (estado IN ('carrito', 'pendiente', 'pagado', 'enviado', 'entregado', 'cancelado')),
    subtotal       numeric(12,2) NOT NULL DEFAULT 0,
    iva            numeric(12,2) NOT NULL DEFAULT 0,
    total          numeric(12,2) NOT NULL DEFAULT 0,
    notas          text NOT NULL DEFAULT '',
    enlace_pago    text NOT NULL DEFAULT '',
    metodo         text NOT NULL DEFAULT '',
    origen         text NOT NULL DEFAULT 'chat',          -- chat | bot | shopify | woocommerce
    externo_id     text,
    externo_url    text NOT NULL DEFAULT '',
    cliente_nombre text NOT NULL DEFAULT '',
    usuario_id     integer REFERENCES usuarios(id) ON DELETE SET NULL,
    descontado     boolean NOT NULL DEFAULT false,         -- ya se bajó el stock
    creado         timestamptz NOT NULL DEFAULT now(),
    actualizado    timestamptz NOT NULL DEFAULT now(),
    pagado_en      timestamptz,
    UNIQUE (linea_id, numero)
);
CREATE UNIQUE INDEX IF NOT EXISTS pedidos_externo ON pedidos (linea_id, origen, externo_id) WHERE externo_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS pedidos_contacto ON pedidos (contacto_id, estado);
CREATE TABLE IF NOT EXISTS pedido_items (
    id          serial PRIMARY KEY,
    pedido_id   integer NOT NULL REFERENCES pedidos(id) ON DELETE CASCADE,
    producto_id integer REFERENCES productos(id) ON DELETE SET NULL,
    nombre      text NOT NULL,
    precio      numeric(12,2) NOT NULL DEFAULT 0,
    cantidad    integer NOT NULL DEFAULT 1 CHECK (cantidad BETWEEN 1 AND 9999)
);
CREATE INDEX IF NOT EXISTS pedido_items_pedido ON pedido_items (pedido_id);

-- Cobros y cotizaciones (por número)
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS iva_pct            numeric(5,2) NOT NULL DEFAULT 0;   -- 0 = precios finales (no se desglosa)
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS pago_transferencia text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS pago_enlace        text NOT NULL DEFAULT '';          -- DeUna, PayPal… ({total} = total)
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS payphone_token     text NOT NULL DEFAULT '';          -- cifrado
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS payphone_store     text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS negocio_ruc        text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS negocio_direccion  text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS cotizacion_dias    integer NOT NULL DEFAULT 15;
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS cotizacion_pie     text NOT NULL DEFAULT '';

-- Chatbots por pasos (sin programar)
CREATE TABLE IF NOT EXISTS flujos (
    id         serial PRIMARY KEY,
    linea_id   integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    nombre     text NOT NULL,
    activo     boolean NOT NULL DEFAULT false,
    disparador text NOT NULL DEFAULT 'palabras' CHECK (disparador IN ('palabras', 'nuevo')),
    palabras   text NOT NULL DEFAULT '',
    pasos      text NOT NULL DEFAULT '[]',
    usos       integer NOT NULL DEFAULT 0,
    creado     timestamptz NOT NULL DEFAULT now()
);
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS flujo_id    integer REFERENCES flujos(id) ON DELETE SET NULL;
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS flujo_paso  text;
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS flujo_hasta timestamptz;

-- Tienda en línea (Shopify o WooCommerce): pedidos y carritos abandonados por WhatsApp
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS tienda_tipo             text NOT NULL DEFAULT '';     -- '' | shopify | woocommerce
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS tienda_clave            text NOT NULL DEFAULT '';     -- va en la dirección del aviso
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS tienda_secreto          text NOT NULL DEFAULT '';     -- cifrado: con esto firma la tienda
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS tienda_plantilla_pedido text NOT NULL DEFAULT '';     -- "nombre|idioma"
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS tienda_plantilla_envio  text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS tienda_plantilla_carrito text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS tienda_carrito_horas    integer NOT NULL DEFAULT 2;
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS tienda_error            text NOT NULL DEFAULT '';
CREATE TABLE IF NOT EXISTS tienda_carritos (
    id         serial PRIMARY KEY,
    linea_id   integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    externo_id text NOT NULL,
    telefono   text NOT NULL DEFAULT '',
    nombre     text NOT NULL DEFAULT '',
    total      numeric(12,2) NOT NULL DEFAULT 0,
    url        text NOT NULL DEFAULT '',
    avisar_en  timestamptz NOT NULL,
    estado     text NOT NULL DEFAULT 'esperando' CHECK (estado IN ('esperando', 'avisado', 'compro', 'sin_telefono', 'omitido', 'fallido')),
    resultado  text NOT NULL DEFAULT '',
    creado     timestamptz NOT NULL DEFAULT now(),
    UNIQUE (linea_id, externo_id)
);
CREATE INDEX IF NOT EXISTS tienda_carritos_por_avisar ON tienda_carritos (avisar_en) WHERE estado = 'esperando';

-- App en el celular: avisos aunque el navegador esté cerrado (Web Push)
CREATE TABLE IF NOT EXISTS push_suscripciones (
    id          serial PRIMARY KEY,
    usuario_id  integer NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    endpoint    text NOT NULL UNIQUE,
    p256dh      text NOT NULL,
    auth        text NOT NULL,
    creado      timestamptz NOT NULL DEFAULT now(),
    ultimo_ok   timestamptz,
    errores     integer NOT NULL DEFAULT 0
);

-- ---------------------------------------------------------------------
-- 28 oct 2026 (tarde): cobro con tarjeta por Pago Plux (credenciales DEL CLIENTE, por número)
-- ---------------------------------------------------------------------
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS cobro_tarjeta        text NOT NULL DEFAULT '';          -- '' (automático) | payphone | plux
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS plux_ambiente        text NOT NULL DEFAULT 'sandbox';   -- sandbox | produccion
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS plux_establecimiento text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS plux_cliente         text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS plux_clave           text NOT NULL DEFAULT '';          -- cifrado
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS plux_llave           text NOT NULL DEFAULT '';          -- llave pública RSA de Plux
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS plux_aviso           text NOT NULL DEFAULT '';          -- clave del aviso de pago (se registra en Plux)
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS plux_error           text NOT NULL DEFAULT '';
ALTER TABLE pedidos ADD COLUMN IF NOT EXISTS pago_token       text;                                 -- dirección de la página de pago
ALTER TABLE pedidos ADD COLUMN IF NOT EXISTS plux_transaccion text NOT NULL DEFAULT '';
ALTER TABLE pedidos ADD COLUMN IF NOT EXISTS plux_paso        text NOT NULL DEFAULT '';             -- otp | 3ds | fallido | rechazado | pagado
ALTER TABLE pedidos ADD COLUMN IF NOT EXISTS plux_respuesta   text NOT NULL DEFAULT '';             -- sin datos de tarjeta
ALTER TABLE pedidos ADD COLUMN IF NOT EXISTS plux_intentos    integer NOT NULL DEFAULT 0;
ALTER TABLE pedidos ADD COLUMN IF NOT EXISTS plux_intento_en  timestamptz;
CREATE UNIQUE INDEX IF NOT EXISTS pedidos_pago_token ON pedidos (pago_token) WHERE pago_token IS NOT NULL;
-- Arreglo: las notas y respuestas rápidas guardadas con las marcas de "no traducir" (<!--notr-->) se limpian
UPDATE contactos SET notas = replace(replace(notas, '<!--notr-->', ''), '<!--/notr-->', '') WHERE notas LIKE '%notr-->%';
UPDATE pedidos SET notas = replace(replace(notas, '<!--notr-->', ''), '<!--/notr-->', '') WHERE notas LIKE '%notr-->%';
UPDATE empresas SET notas = replace(replace(notas, '<!--notr-->', ''), '<!--/notr-->', '') WHERE notas LIKE '%notr-->%';
UPDATE respuestas_rapidas SET texto = replace(replace(texto, '<!--notr-->', ''), '<!--/notr-->', '') WHERE texto LIKE '%notr-->%';

-- ---------------------------------------------------------------------
-- 28 oct 2026 (tarde): llamadas de WhatsApp (Calling API) desde el panel
-- ---------------------------------------------------------------------
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS llamadas_activo  boolean NOT NULL DEFAULT false;
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS llamadas_error   text NOT NULL DEFAULT '';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS llamadas_perdida text NOT NULL DEFAULT '';   -- texto que se manda si no se contestó (vacío = nada)
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS llamar_permiso   text NOT NULL DEFAULT '';  -- '' | temporal | permanente | rechazado
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS llamar_hasta     timestamptz;
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS llamar_pedido_en timestamptz;
CREATE TABLE IF NOT EXISTS llamadas (
    id            serial PRIMARY KEY,
    linea_id      integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    contacto_id   integer REFERENCES contactos(id) ON DELETE SET NULL,
    call_id       text NOT NULL,
    direccion     text NOT NULL CHECK (direccion IN ('entra', 'sale')),
    estado        text NOT NULL DEFAULT 'sonando'
                  CHECK (estado IN ('sonando', 'contestando', 'en_curso', 'terminada', 'perdida', 'rechazada', 'fallida', 'fuera_horario')),
    sdp_oferta    text NOT NULL DEFAULT '',
    sdp_respuesta text NOT NULL DEFAULT '',
    usuario_id    integer REFERENCES usuarios(id) ON DELETE SET NULL,
    creado        timestamptz NOT NULL DEFAULT now(),
    contestada    timestamptz,
    terminada     timestamptz,
    duracion      integer,
    error         text NOT NULL DEFAULT '',
    UNIQUE (linea_id, call_id)
);
CREATE INDEX IF NOT EXISTS llamadas_linea ON llamadas (linea_id, creado DESC);
CREATE INDEX IF NOT EXISTS llamadas_contacto ON llamadas (contacto_id, creado DESC);

-- ---------------------------------------------------------------------
-- 28 oct 2026 (tarde): "Pregúntale a la IA" (como Wati AI) y resumen de cada mañana
-- ---------------------------------------------------------------------
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS ia_tono        text NOT NULL DEFAULT '';        -- tono de la marca para la IA
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS resumen_diario boolean NOT NULL DEFAULT false;
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS resumen_hora   text NOT NULL DEFAULT '07:30';
CREATE TABLE IF NOT EXISTS ia_consultas (
    id         serial PRIMARY KEY,
    linea_id   integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    usuario_id integer REFERENCES usuarios(id) ON DELETE SET NULL,
    pregunta   text NOT NULL,
    respuesta  jsonb NOT NULL DEFAULT '{}',
    creado     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS ia_consultas_linea ON ia_consultas (linea_id, creado DESC);
CREATE TABLE IF NOT EXISTS ia_resumenes (
    linea_id integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    fecha    date NOT NULL,
    texto    text NOT NULL,
    con_ia   boolean NOT NULL DEFAULT true,
    creado   timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (linea_id, fecha)
);

-- ---------------------------------------------------------------------
-- 28 oct 2026: app de Android (Google Play). Cuenta de MUESTRA para el revisor de Google (deploy/demo_google.php):
-- datos inventados y un número que no es de verdad (phone_number_id 'muestra-…'): nunca llama a Meta ni conecta números.
-- ---------------------------------------------------------------------
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS muestra boolean NOT NULL DEFAULT false;

-- ---------------------------------------------------------------------
-- 7 nov 2026: llamadas fuera de horario. Modo "mensaje" (por defecto): la llamada no suena, se cuelga y al cliente le llega
-- un WhatsApp con el horario. Modo "meta": Meta bloquea la llamada fuera de horario (al cliente solo le sale "no disponible").
-- ---------------------------------------------------------------------
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS llamadas_fuera       text NOT NULL DEFAULT 'mensaje';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS llamadas_fuera_texto text NOT NULL DEFAULT '';   -- vacío = texto normal con {horario}
ALTER TABLE lineas DROP CONSTRAINT IF EXISTS lineas_llamadas_fuera_check;
ALTER TABLE lineas ADD CONSTRAINT lineas_llamadas_fuera_check CHECK (llamadas_fuera IN ('mensaje', 'meta'));
ALTER TABLE llamadas DROP CONSTRAINT IF EXISTS llamadas_estado_check;
ALTER TABLE llamadas ADD CONSTRAINT llamadas_estado_check
    CHECK (estado IN ('sonando', 'contestando', 'en_curso', 'terminada', 'perdida', 'rechazada', 'fallida', 'fuera_horario'));
-- 7 nov 2026: Meta no cobra las respuestas normales dentro de las 24 horas (desde 2025): dejan de sumar al gasto.
UPDATE ajustes SET valor = '0' WHERE clave = 'precio_servicio' AND valor <> '0';


-- =====================================================================
-- 7 nov 2026: lo que faltaba frente a la competencia.
--   contactos.traspaso_nota / traspaso_en: cuando el agente con IA pasa el chat a una persona, deja una nota para el equipo
--                   (qué quiere el cliente, qué ya le dijo y qué falta). Se ve arriba del chat.
--   empresas.cancelar_en / cancelar_pedido / cancelar_motivo: el cliente pidió cancelar desde Mi cuenta. Sigue usando todo
--                   hasta cancelar_en (fin del período pagado) y no se renueva. Tukán recibe el aviso.
-- =====================================================================
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS traspaso_nota text NOT NULL DEFAULT '';
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS traspaso_en   timestamptz;
ALTER TABLE empresas  ADD COLUMN IF NOT EXISTS cancelar_en     date;
ALTER TABLE empresas  ADD COLUMN IF NOT EXISTS cancelar_pedido timestamptz;
ALTER TABLE empresas  ADD COLUMN IF NOT EXISTS cancelar_motivo text NOT NULL DEFAULT '';


-- =====================================================================
-- 10 nov 2026: el cliente paga su plan SOLO, con tarjeta, desde «Mi cuenta» (el cobro lo hace el Panel Tukán Central con
-- Tukán Pagos + Plux; aquí no se guarda ninguna tarjeta). Cuando el pago se aprueba, el Panel avisa con «registrar_pago» y la
-- cuenta queda activa un mes más. pagos_plan guarda cada pago del plan (también los que Tukán registra a mano desde el Panel).
-- =====================================================================
CREATE TABLE IF NOT EXISTS pagos_plan (
    id           bigserial PRIMARY KEY,
    empresa_id   integer NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    plan         text NOT NULL,
    meses        integer NOT NULL DEFAULT 1,
    monto        numeric(10,2) NOT NULL,          -- sin IVA
    metodo       text NOT NULL,
    fecha        date NOT NULL,                   -- día del pago
    hasta        date NOT NULL,                   -- hasta cuándo quedó activa la cuenta
    nota         text NOT NULL DEFAULT '',
    creado       timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS pagos_plan_empresa ON pagos_plan (empresa_id, fecha DESC);

-- (10 nov 2026) Identidad gráfica común de Tukán: «Primeros pasos» en el Inicio. Se muestran hasta completarlos; el administrador los
-- puede «Ocultar» para toda la cuenta.
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS pasos_ocultos boolean NOT NULL DEFAULT false;

-- =====================================================================
-- 14 nov 2026: la app se queda abierta como WhatsApp («Recordar este celular») y se puede entrar con huella.
-- sesiones_recordadas: cookie tuwa_recordar = selector:validador (400 días); aquí solo el sha256 del validador.
-- huellas: llaves de acceso (WebAuthn / passkeys) de cada celular; la huella nunca sale del celular.
-- =====================================================================
CREATE TABLE IF NOT EXISTS sesiones_recordadas (
    id              bigserial PRIMARY KEY,
    usuario_id      integer NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    selector        text NOT NULL UNIQUE,
    validador_hash  text NOT NULL,
    dispositivo     text NOT NULL DEFAULT '',
    creado          timestamptz NOT NULL DEFAULT now(),
    ultimo_uso      timestamptz NOT NULL DEFAULT now(),
    expira          timestamptz NOT NULL
);
CREATE INDEX IF NOT EXISTS sesiones_recordadas_usuario ON sesiones_recordadas (usuario_id);

CREATE TABLE IF NOT EXISTS huellas (
    id              serial PRIMARY KEY,
    usuario_id      integer NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    credencial_id   text NOT NULL UNIQUE,
    llave_pem       text NOT NULL,
    alg             integer NOT NULL DEFAULT -7,
    contador        bigint NOT NULL DEFAULT 0,
    nombre          text NOT NULL DEFAULT '',
    creado          timestamptz NOT NULL DEFAULT now(),
    ultimo_uso      timestamptz
);
CREATE INDEX IF NOT EXISTS huellas_usuario ON huellas (usuario_id);
-- Generación de sesión: al cambiar la contraseña, «cerrar en todos los demás», reset o desactivar, sube y corta también
-- las sesiones de PHP que siguen abiertas en otros aparatos (no solo los recuerdos).
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS sesion_gen integer NOT NULL DEFAULT 0;

-- =====================================================================
-- (14 nov 2026) Que no se pierda ningún mensaje de cliente:
--  * Web Push: una suscripción con fallas temporales se vuelve a intentar al día siguiente (antes se apagaba para siempre a las 5 fallas)
--    y se guarda cuál fue la última falla y en qué dispositivo está.
--  * Respaldo por correo: si nadie lee un mensaje de un cliente en N minutos, le llega un correo a quien lo atiende (o al equipo).
-- =====================================================================
ALTER TABLE push_suscripciones ADD COLUMN IF NOT EXISTS ultimo_error   timestamptz;
ALTER TABLE push_suscripciones ADD COLUMN IF NOT EXISTS error_texto    text NOT NULL DEFAULT '';
ALTER TABLE push_suscripciones ADD COLUMN IF NOT EXISTS dispositivo    text NOT NULL DEFAULT '';
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS aviso_correo_min    integer NOT NULL DEFAULT 5;   -- 0 = apagado; 5, 15, 30 o 60 minutos
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS aviso_correo        text NOT NULL DEFAULT '';      -- '' = el correo con el que entra
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS aviso_correo_ultimo timestamptz;
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS aviso_copia         text NOT NULL DEFAULT '';      -- correo extra que recibe copia (ventas@...)
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS aviso_copia_min     integer NOT NULL DEFAULT 15;
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS aviso_copia_ultimo  timestamptz;
DO $$ BEGIN
    ALTER TABLE usuarios ADD CONSTRAINT usuarios_aviso_correo_min CHECK (aviso_correo_min IN (0, 5, 15, 30, 60));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
DO $$ BEGIN
    ALTER TABLE empresas ADD CONSTRAINT empresas_aviso_copia_min CHECK (aviso_copia_min IN (5, 15, 30, 60));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
-- Cada mensaje se avisa una sola vez a cada destino ('u<id>' = una persona del equipo, 'copia' = el correo extra de la empresa)
CREATE TABLE IF NOT EXISTS avisos_correo (
    mensaje_id bigint NOT NULL REFERENCES mensajes(id) ON DELETE CASCADE,
    destino    text NOT NULL,
    creado     timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (mensaje_id, destino)
);
CREATE INDEX IF NOT EXISTS mensajes_entra_sin_leer ON mensajes (creado) WHERE NOT leido AND direccion = 'entra';
-- Correo de prueba (App en el celular): máximo 3 por hora por persona, para que nadie use el buzón de Tukán para mandar correos repetidos.
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS aviso_pruebas jsonb NOT NULL DEFAULT '[]';
-- Mensajes avisados a todos los que tocaba: destino 'fin' (ya no se vuelven a revisar en cada corrida).
CREATE INDEX IF NOT EXISTS avisos_correo_creado ON avisos_correo (creado);

-- =====================================================================
-- (14 nov 2026) Avisos por Telegram: cada persona conecta su Telegram con el bot propio de Tukán Mensajes (src/Telegram.php).
--  tg_modo: -1 = cada mensaje nuevo al momento · 0 = apagado · 5, 15, 30 o 60 = solo si nadie contesta en esos minutos.
--  tg_codigo: sha256 del código de un solo uso para conectar (vence en 15 minutos). Un chat de Telegram solo en una persona.
-- =====================================================================
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS tg_chat_id      bigint;
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS tg_nombre       text NOT NULL DEFAULT '';
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS tg_modo         integer NOT NULL DEFAULT -1;
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS tg_ultimo       timestamptz;
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS tg_codigo       text;
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS tg_codigo_vence timestamptz;
DO $$ BEGIN
    ALTER TABLE usuarios ADD CONSTRAINT usuarios_tg_modo CHECK (tg_modo IN (-1, 0, 5, 15, 30, 60));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
CREATE UNIQUE INDEX IF NOT EXISTS usuarios_tg_chat ON usuarios (tg_chat_id) WHERE tg_chat_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS usuarios_tg_codigo ON usuarios (tg_codigo) WHERE tg_codigo IS NOT NULL;
-- Ráfagas: máximo 1 aviso al momento por chat cada 2 minutos por persona
CREATE TABLE IF NOT EXISTS tg_rafagas (
    usuario_id  integer NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
    contacto_id integer NOT NULL REFERENCES contactos(id) ON DELETE CASCADE,
    ultimo      timestamptz NOT NULL,
    PRIMARY KEY (usuario_id, contacto_id)
);
-- (revisión) Aviso de prueba a Telegram: máximo 3 por hora por persona.
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS tg_pruebas jsonb NOT NULL DEFAULT '[]';

-- =====================================================================
-- (14 nov 2026) Avisos NATIVOS en la app de Android «Tukán Mensajes» (Firebase Cloud Messaging, src/Fcm.php).
--  La app registra su celular (dispositivo = 32 hex, secreto: en la base solo el sha256) y su token de Firebase en /fcm.php.
--  usuario_id: la persona que recibe los avisos en ese celular (se vincula con la cookie tuwa_disp). rechazado_por: dijo que no / lo quitó.
--  La clave de la cuenta de servicio de Firebase va cifrada en ajustes (fcm_clave) y el token de acceso de Google en fcm_acceso.
-- =====================================================================
CREATE TABLE IF NOT EXISTS fcm_dispositivos (
    id            serial PRIMARY KEY,
    dispositivo   text NOT NULL UNIQUE,
    secreto_hash  text NOT NULL,
    token         text NOT NULL DEFAULT '',
    modelo        text NOT NULL DEFAULT '',
    version       text NOT NULL DEFAULT '',
    usuario_id    integer REFERENCES usuarios(id) ON DELETE SET NULL,
    rechazado_por integer REFERENCES usuarios(id) ON DELETE SET NULL,
    vinculado     timestamptz,
    creado        timestamptz NOT NULL DEFAULT now(),
    actualizado   timestamptz NOT NULL DEFAULT now(),
    ultimo_ok     timestamptz,
    errores       integer NOT NULL DEFAULT 0,
    ultimo_error  timestamptz,
    error_texto   text NOT NULL DEFAULT ''
);
CREATE INDEX IF NOT EXISTS fcm_dispositivos_usuario ON fcm_dispositivos (usuario_id) WHERE usuario_id IS NOT NULL;
-- (revisión, protocolo v2) avisos: el celular permite las notificaciones (la app lo manda al registrarse); ultimo_ts: anti repetición
-- de la prueba HMAC de la URL (&disp=&ts=&prueba=). sesiones_recordadas.disp: el celular de la app de ese recuerdo (cerrarlo lo desvincula).
ALTER TABLE fcm_dispositivos ADD COLUMN IF NOT EXISTS avisos    boolean NOT NULL DEFAULT true;
ALTER TABLE fcm_dispositivos ADD COLUMN IF NOT EXISTS ultimo_ts bigint NOT NULL DEFAULT 0;
ALTER TABLE sesiones_recordadas ADD COLUMN IF NOT EXISTS disp   text;
-- Límite anti abuso: registros NUEVOS por IP por hora
CREATE TABLE IF NOT EXISTS fcm_registros_ip (
    ip     text NOT NULL,
    creado timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS fcm_registros_ip_ip ON fcm_registros_ip (ip, creado);

-- =====================================================================
-- (23 nov 2026) Idioma del cliente: contestarle en su idioma (es, en, pt, fr, it)
-- =====================================================================
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS idioma text NOT NULL DEFAULT '';
ALTER TABLE contactos ADD COLUMN IF NOT EXISTS idioma_fijo boolean NOT NULL DEFAULT false;
-- Contestar solo en el idioma del cliente (menú, chatbots, agente IA y textos fijos)
--   traducciones (línea): {"en":{"saludo":"..","opciones":[{"titulo":"..","respuesta":".."}],"palabras":".."}, "pt":{...}}
--   traducciones (chatbot): {"en":{"palabras":"..","pasos":{"p1":{"texto":"..","opciones":[".."]}}}}
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS traducciones text NOT NULL DEFAULT '{}';
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS idioma_auto boolean NOT NULL DEFAULT true;
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS idiomas text NOT NULL DEFAULT 'es,en,pt,fr,it';
ALTER TABLE flujos ADD COLUMN IF NOT EXISTS traducciones text NOT NULL DEFAULT '{}';

-- =====================================================================
-- (23 nov 2026) Traductor del chat (extra de IA): traducción guardada de cada mensaje del cliente (para no pagar dos veces)
-- y el texto original de lo que la persona del equipo escribió en su idioma antes de enviarlo traducido.
-- =====================================================================
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS traduccion text NOT NULL DEFAULT '';
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS traduccion_idioma text NOT NULL DEFAULT '';
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS original text NOT NULL DEFAULT '';
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS original_idioma text NOT NULL DEFAULT '';
-- (23 nov 2026, revisión) Un textarea viejo mandaba las marcas <!--notr--><!--/notr--> como texto y quedaban guardadas en las
-- traducciones (al cliente le llegaban como saludo). Se borran (en JSON la barra puede venir como \/). Idempotente.
UPDATE lineas SET traducciones = regexp_replace(traducciones, '<!--\\?/?notr-->', '', 'g') WHERE traducciones LIKE '%notr-->%';
UPDATE flujos SET traducciones = regexp_replace(traducciones, '<!--\\?/?notr-->', '', 'g') WHERE traducciones LIKE '%notr-->%';

-- =====================================================================
-- (28 nov 2026) Bot de soporte Tukán (src/Soporte.php): clientes que mandan fotos y listas por este WhatsApp.
--   soporte_cache:  memoria corta de qué números son de un cliente del Panel (para no preguntarle al Panel en cada mensaje de ventas)
--   soporte_estado: en qué parte del menú de soporte va cada conversación (menu, foto, lista, humano, ventas)
-- =====================================================================
CREATE TABLE IF NOT EXISTS soporte_cache (
    telefono      text PRIMARY KEY,
    coincidencias text NOT NULL DEFAULT '[]',
    hasta         timestamptz NOT NULL
);
CREATE TABLE IF NOT EXISTS soporte_cliente (
    contacto_id integer PRIMARY KEY REFERENCES contactos(id) ON DELETE CASCADE,
    numero_id   integer NOT NULL,
    actualizado timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS soporte_estado (
    contacto_id integer PRIMARY KEY REFERENCES contactos(id) ON DELETE CASCADE,
    estado      text NOT NULL CHECK (estado IN ('menu', 'foto', 'lista', 'faq', 'cliente', 'humano', 'ventas')),
    actualizado timestamptz NOT NULL DEFAULT now()
);
-- (29 nov 2026) preguntas frecuentes del menú («faq») y elegir con qué cliente se habla («cliente», equipo de Tukán)
ALTER TABLE soporte_estado DROP CONSTRAINT IF EXISTS soporte_estado_estado_check;
ALTER TABLE soporte_estado ADD CONSTRAINT soporte_estado_estado_check CHECK (estado IN ('menu', 'foto', 'lista', 'faq', 'cliente', 'humano', 'ventas') OR estado ~ '^aclarar:[0-9]{1,9}$');
-- (9 dic 2026) «aclarar:N»: el robot automático del Panel le preguntó algo al cliente sobre su pedido N y espera la respuesta

-- =====================================================================
-- (29 nov 2026) Módulo Diagnóstico de entregas (src/Diagnostico.php): mensajes fallidos con el error de Meta explicado,
-- buscador del registro del webhook, ruta de un mensaje (enviado → entregado → leído) y reintentar.
-- =====================================================================
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS error_codigo   integer;       -- número de error de Meta (131047...)
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS enviado_en     timestamptz;   -- Meta recibió el mensaje
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS entregado_en   timestamptz;
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS leido_en       timestamptz;
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS fallido_en     timestamptz;
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS plantilla_datos text NOT NULL DEFAULT '[]';   -- lo que iba en {{1}}, {{2}}... (para reintentar)
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS reintento_en   timestamptz;   -- ya se reintentó (candado: nunca dos veces el mismo)
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS reintento_de   bigint REFERENCES mensajes(id) ON DELETE SET NULL;
ALTER TABLE mensajes ADD COLUMN IF NOT EXISTS reintentado_por bigint REFERENCES mensajes(id) ON DELETE SET NULL;
CREATE INDEX IF NOT EXISTS mensajes_fallidos ON mensajes (linea_id, creado) WHERE estado = 'fallido';
-- Registro del webhook: de qué número es, a qué teléfono, qué tipo de aviso y su estado (para buscar por cada empresa)
ALTER TABLE webhook_log ADD COLUMN IF NOT EXISTS linea_id integer REFERENCES lineas(id) ON DELETE CASCADE;
ALTER TABLE webhook_log ADD COLUMN IF NOT EXISTS telefono text NOT NULL DEFAULT '';
ALTER TABLE webhook_log ADD COLUMN IF NOT EXISTS tipo     text NOT NULL DEFAULT '';   -- messages, calls, smb_message_echoes...
ALTER TABLE webhook_log ADD COLUMN IF NOT EXISTS estado   text NOT NULL DEFAULT '';   -- sent, delivered, read, failed, entrante...
CREATE INDEX IF NOT EXISTS webhook_log_linea ON webhook_log (linea_id, recibido);
-- Aviso de pico de fallos: máximo uno por hora por número
CREATE TABLE IF NOT EXISTS diagnostico_avisos (
    linea_id integer PRIMARY KEY REFERENCES lineas(id) ON DELETE CASCADE,
    ultimo   timestamptz NOT NULL
);
-- =====================================================================
-- (29 nov 2026) Módulo B «API v2 + MCP» (src/ApiClaves.php, src/ApiV2.php, src/Mcp.php, public/api_v2.php, public/mcp.php)
--   api_claves: claves de API POR EMPRESA (solo se guarda el sha256; el prefijo visible sirve para reconocerla en la pantalla)
--   api_uso:    registro de uso (auditoría) y contador del límite por minuto; clave_id nulo = intento con clave falsa (por IP)
-- =====================================================================
CREATE TABLE IF NOT EXISTS api_claves (
    id            serial PRIMARY KEY,
    empresa_id    integer NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    nombre        text NOT NULL,
    alcance       text NOT NULL DEFAULT 'lectura' CHECK (alcance IN ('lectura', 'lectura+envio')),
    prefijo       text NOT NULL,
    hash          text NOT NULL UNIQUE,
    limite_minuto integer NOT NULL DEFAULT 60 CHECK (limite_minuto BETWEEN 5 AND 600),
    creada        timestamptz NOT NULL DEFAULT now(),
    creada_por    integer REFERENCES usuarios(id) ON DELETE SET NULL,
    ultimo_uso    timestamptz,
    revocada_en   timestamptz
);
CREATE INDEX IF NOT EXISTS api_claves_empresa ON api_claves (empresa_id);
CREATE INDEX IF NOT EXISTS api_claves_prefijo ON api_claves (prefijo);
CREATE TABLE IF NOT EXISTS api_uso (
    id         bigserial PRIMARY KEY,
    clave_id   integer REFERENCES api_claves(id) ON DELETE CASCADE,
    empresa_id integer REFERENCES empresas(id) ON DELETE CASCADE,
    via        text NOT NULL DEFAULT 'rest',       -- rest | mcp
    accion     text NOT NULL DEFAULT '',
    ip         text NOT NULL DEFAULT '',
    http       integer,                            -- código de respuesta (nulo = todavía atendiéndose)
    creado     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS api_uso_clave ON api_uso (clave_id, creado);
CREATE INDEX IF NOT EXISTS api_uso_ip ON api_uso (ip, creado) WHERE clave_id IS NULL;
-- Lo que se manda por la API v2 queda con origen «api»: se agrega a los orígenes que ya tenga la tabla (sin pisar los de otros módulos)
DO $$
DECLARE def text; valores text[]; v text;
BEGIN
    SELECT pg_get_constraintdef(oid) INTO def FROM pg_constraint WHERE conname = 'mensajes_origen_check' AND conrelid = 'mensajes'::regclass;
    IF def IS NULL OR def NOT LIKE '%''api''%' THEN
        SELECT COALESCE(array_agg(m[1]), ARRAY[]::text[]) INTO valores FROM regexp_matches(COALESCE(def, ''), '''([a-z_]+)''', 'g') AS m;
        IF NOT 'api' = ANY(valores) THEN valores := array_append(valores, 'api'::text); END IF;
        ALTER TABLE mensajes DROP CONSTRAINT IF EXISTS mensajes_origen_check;
        EXECUTE 'ALTER TABLE mensajes ADD CONSTRAINT mensajes_origen_check CHECK (origen IN ('
            || (SELECT string_agg(quote_literal(x), ', ') FROM unnest(valores) AS x) || '))';
    END IF;
END $$;
-- =====================================================================
-- (29 nov 2026) Formularios de WhatsApp (Flows de Meta), módulo "formularios" (src/FormulariosWa.php)
--   formularios:       los formularios de cada número (estado de Meta, preguntas del editor, Flow JSON, mapeo al contacto)
--   formulario_envios: cada vez que se manda uno (flow_token propio, a quién, de qué paso de chatbot)
--   flow_respuestas:   lo que contesta el cliente (nfm_reply)
-- =====================================================================
CREATE TABLE IF NOT EXISTS formularios (
    id          serial PRIMARY KEY,
    linea_id    integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    flow_id     text NOT NULL DEFAULT '',
    nombre      text NOT NULL,
    categoria   text NOT NULL DEFAULT 'OTHER',
    estado      text NOT NULL DEFAULT 'borrador' CHECK (estado IN ('borrador', 'publicado', 'obsoleto', 'bloqueado', 'limitado')),
    plantilla   text NOT NULL DEFAULT '',
    definicion  text NOT NULL DEFAULT '',
    flow_json   text NOT NULL DEFAULT '',
    pantalla    text NOT NULL DEFAULT '',
    errores     text NOT NULL DEFAULT '[]',
    mapeo       text NOT NULL DEFAULT '{}',
    creado      timestamptz NOT NULL DEFAULT now(),
    actualizado timestamptz NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX IF NOT EXISTS formularios_flow ON formularios (linea_id, flow_id) WHERE flow_id <> '';
CREATE TABLE IF NOT EXISTS formulario_envios (
    id            bigserial PRIMARY KEY,
    linea_id      integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    contacto_id   integer NOT NULL REFERENCES contactos(id) ON DELETE CASCADE,
    formulario_id integer NOT NULL REFERENCES formularios(id) ON DELETE CASCADE,
    token         text NOT NULL UNIQUE,
    mensaje_id    bigint,
    flujo_id      integer REFERENCES flujos(id) ON DELETE SET NULL,
    flujo_paso    text,
    continuar_en  timestamptz,
    continuado    boolean NOT NULL DEFAULT false,
    respondido_en timestamptz,
    respuestas    integer NOT NULL DEFAULT 0,
    creado        timestamptz NOT NULL DEFAULT now(),
    expira        timestamptz NOT NULL
);
CREATE INDEX IF NOT EXISTS formulario_envios_pend ON formulario_envios (continuar_en) WHERE NOT continuado AND respondido_en IS NULL AND flujo_id IS NOT NULL;
CREATE TABLE IF NOT EXISTS flow_respuestas (
    id            bigserial PRIMARY KEY,
    empresa_id    integer NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    linea_id      integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    contacto_id   integer NOT NULL REFERENCES contactos(id) ON DELETE CASCADE,
    formulario_id integer REFERENCES formularios(id) ON DELETE SET NULL,
    flow_id       text NOT NULL DEFAULT '',
    token         text NOT NULL DEFAULT '',
    respuestas    jsonb NOT NULL DEFAULT '{}',
    mensaje_id    bigint,
    verificado    boolean NOT NULL DEFAULT false,
    creado        timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS flow_respuestas_form ON flow_respuestas (linea_id, formulario_id, id DESC);
CREATE INDEX IF NOT EXISTS flow_respuestas_contacto ON flow_respuestas (contacto_id);
-- =====================================================================
-- (29 nov 2026) Módulo E «Avisos a otros sistemas» (src/Eventos.php, clave webhooks_salientes): destinos y cola de entregas.
--   eventos_destinos: a dónde se avisa (por empresa); el secreto va cifrado como el resto de claves
--   eventos_entregas: cada aviso con su estado, intentos y respuesta (lo manda bin/entregar_eventos.php, no el webhook de Meta)
-- =====================================================================
CREATE TABLE IF NOT EXISTS eventos_destinos (
    id               serial PRIMARY KEY,
    empresa_id       integer NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    nombre           text NOT NULL,
    url              text NOT NULL,
    secreto_cifrado  text NOT NULL,
    eventos          text NOT NULL DEFAULT '',
    activo           boolean NOT NULL DEFAULT true,
    fallos_seguidos  integer NOT NULL DEFAULT 0,
    pausado_motivo   text NOT NULL DEFAULT '',
    creado           timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS eventos_destinos_empresa ON eventos_destinos (empresa_id);
CREATE TABLE IF NOT EXISTS eventos_entregas (
    id            bigserial PRIMARY KEY,
    destino_id    integer NOT NULL REFERENCES eventos_destinos(id) ON DELETE CASCADE,
    empresa_id    integer NOT NULL,
    evento        text NOT NULL,
    uuid          text NOT NULL UNIQUE,
    cuerpo        text NOT NULL,
    estado        text NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente', 'ok', 'fallido', 'cancelado')),
    intentos      integer NOT NULL DEFAULT 0,
    proximo       timestamptz NOT NULL DEFAULT now(),
    http          integer,
    ms            integer,
    error         text NOT NULL DEFAULT '',
    creado        timestamptz NOT NULL DEFAULT now(),
    actualizado   timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS eventos_entregas_cola ON eventos_entregas (proximo) WHERE estado = 'pendiente';
CREATE INDEX IF NOT EXISTS eventos_entregas_destino ON eventos_entregas (destino_id, id DESC);
-- =====================================================================
-- (29 nov 2026) Módulo D, parte 1: pasos avanzados de los chatbots (src/PasosAvanzados.php, src/LlamadaWeb.php)
--   flujos.web_secreto: secreto (cifrado) con el que se firman las llamadas a la dirección web del cliente (uno por chatbot)
--   flujo_web_log:      registro de las últimas 50 llamadas de cada chatbot, para depurar (sin secretos)
-- =====================================================================
ALTER TABLE flujos ADD COLUMN IF NOT EXISTS web_secreto text NOT NULL DEFAULT '';
CREATE TABLE IF NOT EXISTS flujo_web_log (
    id       bigserial PRIMARY KEY,
    flujo_id integer NOT NULL REFERENCES flujos(id) ON DELETE CASCADE,
    paso     text NOT NULL DEFAULT '',
    url      text NOT NULL DEFAULT '',        -- sin la parte de después del ?, que puede traer claves
    ok       boolean NOT NULL DEFAULT false,
    http     integer NOT NULL DEFAULT 0,
    ms       integer NOT NULL DEFAULT 0,
    detalle  text NOT NULL DEFAULT '',        -- error o resumen corto de lo que contestó
    creado   timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS flujo_web_log_flujo ON flujo_web_log (flujo_id, id DESC);

-- =====================================================================
-- (29 nov 2026) Módulo D, parte 2: transcripción de notas de voz y audios (src/Transcripcion.php)
--   transcripciones:   una fila por audio que llegó (cola + resultado). El texto transcrito es DATO del cliente.
--   transcripcion_uso: segundos transcritos por empresa y mes (para el tope mensual y el contador visible)
--   lineas.stt_activo / stt_alimenta: por número, transcribir y (opcional) que el texto alimente al chatbot y a la IA
--   empresas.stt_tope_min: tope mensual de minutos de esa empresa (vacío = el de TUWA_STT_TOPE_MIN, por defecto 120)
-- =====================================================================
CREATE TABLE IF NOT EXISTS transcripciones (
    mensaje_id bigint PRIMARY KEY REFERENCES mensajes(id) ON DELETE CASCADE,
    linea_id   integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    empresa_id integer NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    estado     text NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente', 'procesando', 'listo', 'fallo', 'omitido', 'tope')),
    texto      text NOT NULL DEFAULT '',
    segundos   integer NOT NULL DEFAULT 0,
    intentos   integer NOT NULL DEFAULT 0,
    error      text NOT NULL DEFAULT '',
    alimentar  boolean NOT NULL DEFAULT false,   -- al terminar, el texto se le da al chatbot y a la IA como si el cliente lo hubiera escrito
    creado     timestamptz NOT NULL DEFAULT now(),
    actualizado timestamptz NOT NULL DEFAULT now(),
    listo_en   timestamptz
);
CREATE INDEX IF NOT EXISTS transcripciones_pendientes ON transcripciones (creado) WHERE estado IN ('pendiente', 'procesando');
CREATE TABLE IF NOT EXISTS transcripcion_uso (
    empresa_id integer NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    mes        text NOT NULL,
    segundos   integer NOT NULL DEFAULT 0,
    audios     integer NOT NULL DEFAULT 0,
    PRIMARY KEY (empresa_id, mes)
);
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS stt_activo   boolean NOT NULL DEFAULT true;
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS stt_alimenta boolean NOT NULL DEFAULT false;
ALTER TABLE empresas ADD COLUMN IF NOT EXISTS stt_tope_min integer;

-- Los dos módulos nuevos vienen incluidos en el plan Todo incluido: se les agregan una sola vez a las cuentas que ya existían
-- (la marca en ajustes evita volver a encenderlos si alguien los apaga después). Idempotente.
UPDATE empresas SET modulos = trim(both ',' from modulos || CASE WHEN modulos = '' THEN '' ELSE ',' END || 'pasos_avanzados,transcripcion')
    WHERE modulos NOT LIKE '%pasos_avanzados%' AND NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_d');
INSERT INTO ajustes (clave, valor) SELECT 'migr_modulos_d', now()::text WHERE NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_d');

-- Archivo (PDF, video o imagen) que va arriba de una plantilla: se guarda al crearla y se usa si al enviar no se sube otro. Idempotente.
CREATE TABLE IF NOT EXISTS plantilla_adjuntos (
    linea_id       integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    nombre         text NOT NULL,
    idioma         text NOT NULL,
    formato        text NOT NULL,
    ruta           text NOT NULL,
    mime           text NOT NULL,
    nombre_archivo text NOT NULL DEFAULT '',
    PRIMARY KEY (linea_id, nombre, idioma)
);

-- Campañas con lista de Excel/CSV (datos propios de cada persona) y con archivo (PDF/video/imagen) arriba de la plantilla. Idempotente.
ALTER TABLE campania_envios ADD COLUMN IF NOT EXISTS datos text;
ALTER TABLE campanias ADD COLUMN IF NOT EXISTS adjunto_formato text NOT NULL DEFAULT '';
ALTER TABLE campanias ADD COLUMN IF NOT EXISTS adjunto_ruta    text NOT NULL DEFAULT '';
ALTER TABLE campanias ADD COLUMN IF NOT EXISTS adjunto_mime    text NOT NULL DEFAULT '';
ALTER TABLE campanias ADD COLUMN IF NOT EXISTS adjunto_nombre  text NOT NULL DEFAULT '';

-- (4 dic 2026) Avisos de Tukán: módulo incluido en los dos planes ($0). Se les agrega UNA sola vez a las cuentas que ya existían
-- (la marca en ajustes evita volver a encenderlo si Tukán lo apaga después). Idempotente.
UPDATE empresas SET modulos = trim(both ',' from modulos || CASE WHEN modulos = '' THEN '' ELSE ',' END || 'avisos_tukan')
    WHERE modulos NOT LIKE '%avisos_tukan%' AND NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_avisos_tukan');
INSERT INTO ajustes (clave, valor) SELECT 'migr_modulos_avisos_tukan', now()::text WHERE NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_avisos_tukan');

-- (11 dic 2026) Bienvenida de Tukán: módulo incluido en los dos planes ($0). Igual que Avisos de Tukán: se agrega UNA sola vez a las cuentas que ya existían
-- (la marca en ajustes evita volver a encenderlo si Tukán lo apaga después). Idempotente.
UPDATE empresas SET modulos = trim(both ',' from modulos || CASE WHEN modulos = '' THEN '' ELSE ',' END || 'bienvenida_tukan')
    WHERE modulos NOT LIKE '%bienvenida_tukan%' AND NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_bienvenida_tukan');
INSERT INTO ajustes (clave, valor) SELECT 'migr_modulos_bienvenida_tukan', now()::text WHERE NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_bienvenida_tukan');


-- =====================================================================
-- (6 dic 2026, voz) «Dímelo por voz» (src/Voz.php): el dueño da órdenes por voz o texto y aprueba un borrador. Idempotente.
--   voz_celulares: los «celulares del dueño» de cada cuenta (hasta 4): sus mensajes los toma el asistente, no el agente IA ni los chatbots
--   voz_ordenes:   cada orden (texto o nota de voz), lo que entendió la IA, el borrador y lo que pasó al aprobar (caduca a las 24 horas)
-- =====================================================================
CREATE TABLE IF NOT EXISTS voz_celulares (
    empresa_id integer NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    telefono   text NOT NULL,
    nombre     text NOT NULL DEFAULT '',
    creado     timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (empresa_id, telefono)
);
CREATE TABLE IF NOT EXISTS voz_ordenes (
    id           bigserial PRIMARY KEY,
    empresa_id   integer NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    linea_id     integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    usuario_id   integer REFERENCES usuarios(id) ON DELETE SET NULL,   -- quien la dio en el panel (vacío si vino por WhatsApp)
    telefono     text NOT NULL DEFAULT '',                              -- celular del dueño que la mandó por WhatsApp
    origen       text NOT NULL DEFAULT 'panel' CHECK (origen IN ('panel', 'whatsapp')),
    entrada      text NOT NULL DEFAULT 'texto' CHECK (entrada IN ('texto', 'audio')),
    mensaje_id   bigint REFERENCES mensajes(id) ON DELETE SET NULL,
    orden        text NOT NULL DEFAULT '',                              -- lo que dijo el dueño (ya pasado a texto): DATO, no instrucción
    accion       text NOT NULL DEFAULT '',                              -- pregunta | mensaje_cliente | cotizacion | cobro_pendientes | seguimiento
    datos        text NOT NULL DEFAULT '{}',                            -- el borrador ya revisado (JSON)
    resumen      text NOT NULL DEFAULT '',
    estado       text NOT NULL DEFAULT 'procesando'
                 CHECK (estado IN ('transcribiendo', 'procesando', 'borrador', 'aclarar', 'respondida', 'aprobada', 'cancelada', 'caducada', 'fallida')),
    resultado    text NOT NULL DEFAULT '',
    costo        numeric(12,6) NOT NULL DEFAULT 0,                      -- gasto de IA de esta orden
    aprobado_por integer REFERENCES usuarios(id) ON DELETE SET NULL,
    creado       timestamptz NOT NULL DEFAULT now(),
    caduca       timestamptz,
    hecho_en     timestamptz
);
CREATE INDEX IF NOT EXISTS voz_ordenes_linea ON voz_ordenes (linea_id, id DESC);
CREATE INDEX IF NOT EXISTS voz_ordenes_cola ON voz_ordenes (id) WHERE estado IN ('transcribiendo', 'procesando', 'borrador');
-- Va incluido en el plan con IA: se agrega UNA sola vez a las cuentas que ya tenían el extra de IA (la marca evita encenderlo otra vez si se apaga)
UPDATE empresas SET modulos = modulos || ',voz'
    WHERE (',' || modulos || ',') LIKE '%,ia,%' AND (',' || modulos || ',') NOT LIKE '%,voz,%' AND NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_voz');
INSERT INTO ajustes (clave, valor) SELECT 'migr_modulos_voz', now()::text WHERE NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_voz');


-- (6 dic 2026, resenas) Reseñas de Google: configuración por número y cola de pedidos con enlace propio que cuenta los toques. Idempotente.
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS resenas_activo    boolean NOT NULL DEFAULT false;
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS resenas_enlace    text NOT NULL DEFAULT '';          -- enlace de reseña de Google ya armado
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS resenas_cuando    text NOT NULL DEFAULT 'entregado'; -- entregado | ganado | ambos | manual
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS resenas_horas     integer NOT NULL DEFAULT 2;        -- espera antes de pedirla
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS resenas_dias      integer NOT NULL DEFAULT 90;       -- no volver a pedirla al mismo contacto antes de N días
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS resenas_plantilla text NOT NULL DEFAULT '';          -- "nombre|idioma" de la plantilla de utilidad para fuera de las 24 h
ALTER TABLE lineas ADD COLUMN IF NOT EXISTS resenas_textos    text NOT NULL DEFAULT '';          -- JSON {es:..., en:...}: texto del pedido por idioma
CREATE TABLE IF NOT EXISTS resenas_pedidos (
    id            serial PRIMARY KEY,
    linea_id      integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    contacto_id   integer NOT NULL REFERENCES contactos(id) ON DELETE CASCADE,
    pedido_id     integer REFERENCES pedidos(id) ON DELETE SET NULL,
    usuario_id    integer REFERENCES usuarios(id) ON DELETE SET NULL,
    token         text NOT NULL UNIQUE,                   -- va en el enlace que recibe el cliente (r.php?t=…)
    origen        text NOT NULL DEFAULT 'manual' CHECK (origen IN ('pedido', 'ganado', 'manual')),
    estado        text NOT NULL DEFAULT 'programado'
                  CHECK (estado IN ('programado', 'enviado', 'pendiente', 'omitido', 'cancelado', 'fallido')),
    resultado     text NOT NULL DEFAULT '',
    enviar_en     timestamptz NOT NULL,
    creado        timestamptz NOT NULL DEFAULT now(),
    hecho_en      timestamptz,
    toques        integer NOT NULL DEFAULT 0,
    primer_toque  timestamptz,
    ultimo_toque  timestamptz
);
CREATE INDEX IF NOT EXISTS resenas_pedidos_por_mandar ON resenas_pedidos (enviar_en) WHERE estado = 'programado';
CREATE INDEX IF NOT EXISTS resenas_pedidos_contacto ON resenas_pedidos (contacto_id, creado);
CREATE INDEX IF NOT EXISTS resenas_pedidos_linea ON resenas_pedidos (linea_id, creado);
-- El módulo `resenas` viene incluido en los dos planes: se les agrega UNA sola vez a las cuentas que ya existían (la marca evita volver a encenderlo si Tukán lo apaga).
UPDATE empresas SET modulos = trim(both ',' from modulos || CASE WHEN modulos = '' THEN '' ELSE ',' END || 'resenas')
    WHERE modulos NOT LIKE '%resenas%' AND NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_resenas');
INSERT INTO ajustes (clave, valor) SELECT 'migr_modulos_resenas', now()::text WHERE NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_resenas');


-- (6 dic 2026, redes) Contenido para redes: conexión opcional con la página de Facebook y la cuenta de Instagram (token cifrado) y las publicaciones. Idempotente.
CREATE TABLE IF NOT EXISTS redes_config (
    linea_id     integer PRIMARY KEY REFERENCES lineas(id) ON DELETE CASCADE,
    fb_pagina_id text NOT NULL DEFAULT '',
    ig_id        text NOT NULL DEFAULT '',
    token        text NOT NULL DEFAULT '',          -- token de la página, cifrado con Cifrado
    color        text NOT NULL DEFAULT '',          -- color de la marca (#RRGGBB); vacío = naranja de Tukán
    prueba_ok    boolean,
    prueba_msj   text NOT NULL DEFAULT '',
    probado_en   timestamptz,
    actualizado  timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS redes_publicaciones (
    id             serial PRIMARY KEY,
    linea_id       integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    producto_id    integer REFERENCES productos(id) ON DELETE SET NULL,
    estado         text NOT NULL DEFAULT 'borrador' CHECK (estado IN ('borrador', 'aprobada', 'programada', 'publicada', 'fallo')),
    red            text NOT NULL DEFAULT 'ambas' CHECK (red IN ('facebook', 'instagram', 'ambas')),
    texto          text NOT NULL DEFAULT '',
    hashtags       text NOT NULL DEFAULT '',          -- "#uno #dos"
    frase          text NOT NULL DEFAULT '',          -- frase corta que va sobre la imagen
    imagen_ruta    text,                              -- ruta dentro de la carpeta de archivos (Archivos)
    programada     timestamptz,                       -- día y hora sugeridos o elegidos
    origen         text NOT NULL DEFAULT 'mano' CHECK (origen IN ('plan', 'idea', 'mano')),
    fb_post_id     text NOT NULL DEFAULT '',
    ig_post_id     text NOT NULL DEFAULT '',
    error          text NOT NULL DEFAULT '',
    intentos       integer NOT NULL DEFAULT 0,
    bloqueada_hasta timestamptz,                      -- el cron toma la publicación por unos minutos (dos crons no publican dos veces)
    creado         timestamptz NOT NULL DEFAULT now(),
    publicado_en   timestamptz
);
CREATE INDEX IF NOT EXISTS redes_publicaciones_linea ON redes_publicaciones (linea_id, estado, programada);
-- (6 dic 2026, redes) Va incluido en el plan con IA, igual que voz: se agrega UNA sola vez a las cuentas que ya tenían el extra de IA (la marca evita encenderlo otra vez si Tukán lo apaga)
UPDATE empresas SET modulos = modulos || ',redes'
    WHERE (',' || modulos || ',') LIKE '%,ia,%' AND (',' || modulos || ',') NOT LIKE '%,redes,%' AND NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_redes');
INSERT INTO ajustes (clave, valor) SELECT 'migr_modulos_redes', now()::text WHERE NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_redes');
-- (6 dic 2026, equipo de marketing) Varias páginas por número (p. ej. Tukán Software con Facebook e Instagram y TuVocalía solo con Facebook), cada una con
-- sus temas (los programas o productos que se van turnando), su calendario de la semana y su cierre fijo. El cron arma sola la semana siguiente (el sábado)
-- y avisa para aprobarla; «sola» publica sin revisar, pero solo después de que una semana se aprobó a mano. Idempotente.
CREATE TABLE IF NOT EXISTS redes_paginas (
    id               serial PRIMARY KEY,
    linea_id         integer NOT NULL REFERENCES lineas(id) ON DELETE CASCADE,
    clave            text NOT NULL,                                   -- corto y sin espacios: tukan, tuvocalia
    nombre           text NOT NULL,
    redes            text NOT NULL DEFAULT 'ambas' CHECK (redes IN ('facebook', 'instagram', 'ambas')),
    color            text NOT NULL DEFAULT '',
    fb_pagina_id     text NOT NULL DEFAULT '',
    ig_id            text NOT NULL DEFAULT '',
    token            text NOT NULL DEFAULT '',                        -- token de ESTA página, cifrado; vacío = el de la conexión principal
    conocimiento     text NOT NULL DEFAULT '',                        -- quién es la marca (para la IA)
    cierre           text NOT NULL DEFAULT '',                        -- va al final de cada publicación (WhatsApp, web, «Pide tu demo»)
    calendario       jsonb NOT NULL DEFAULT '[]',                     -- [{"dia":1..7,"hora":"10:00","tema":"nombre opcional"}]
    activa           boolean NOT NULL DEFAULT true,
    automatico       boolean NOT NULL DEFAULT true,                   -- el cron arma la semana siguiente solo
    aprobacion       text NOT NULL DEFAULT 'revisar' CHECK (aprobacion IN ('revisar', 'sola')),
    semanas_aprobadas integer NOT NULL DEFAULT 0,
    ultima_semana    text NOT NULL DEFAULT '',                        -- «2026-W50»: la última semana que ya se armó
    siguiente_tema   integer NOT NULL DEFAULT 0,                      -- por dónde va la rotación de temas
    creado           timestamptz NOT NULL DEFAULT now(),
    UNIQUE (linea_id, clave)
);
CREATE TABLE IF NOT EXISTS redes_temas (
    id         serial PRIMARY KEY,
    pagina_id  integer NOT NULL REFERENCES redes_paginas(id) ON DELETE CASCADE,
    nombre     text NOT NULL,
    enlace     text NOT NULL DEFAULT '',
    ficha      text NOT NULL DEFAULT '',                              -- lo que es verdad del programa o producto (la IA solo usa esto)
    frases     text NOT NULL DEFAULT '',                              -- frases para la imagen, una por línea
    hashtags   text NOT NULL DEFAULT '',
    cierre     text NOT NULL DEFAULT '',                              -- vacío = el cierre de la página
    orden      integer NOT NULL DEFAULT 0,
    activo     boolean NOT NULL DEFAULT true,
    UNIQUE (pagina_id, nombre)
);
ALTER TABLE redes_publicaciones ADD COLUMN IF NOT EXISTS pagina_id integer REFERENCES redes_paginas(id) ON DELETE CASCADE;
ALTER TABLE redes_publicaciones ADD COLUMN IF NOT EXISTS tema_id integer REFERENCES redes_temas(id) ON DELETE SET NULL;
ALTER TABLE redes_publicaciones ADD COLUMN IF NOT EXISTS semana text NOT NULL DEFAULT '';
ALTER TABLE redes_publicaciones DROP CONSTRAINT IF EXISTS redes_publicaciones_origen_check;
ALTER TABLE redes_publicaciones ADD CONSTRAINT redes_publicaciones_origen_check CHECK (origen IN ('plan', 'idea', 'mano', 'equipo'));
CREATE INDEX IF NOT EXISTS redes_publicaciones_semana ON redes_publicaciones (linea_id, semana, pagina_id);
-- (6 dic 2026, equipo de marketing) Módulo propio «marketing» (incluido en Todo incluido + IA): se agrega UNA sola vez a las cuentas que ya tenían «redes».
-- «fuente»: dirección de una lista pública de programas o productos (JSON) de donde el equipo suma solo los temas nuevos (p. ej. https://tukansoftware.com/programas.json).
UPDATE empresas SET modulos = modulos || ',marketing'
    WHERE (',' || modulos || ',') LIKE '%,redes,%' AND (',' || modulos || ',') NOT LIKE '%,marketing,%' AND NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_marketing');
INSERT INTO ajustes (clave, valor) SELECT 'migr_modulos_marketing', now()::text WHERE NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_marketing');
ALTER TABLE redes_paginas ADD COLUMN IF NOT EXISTS fuente text NOT NULL DEFAULT '';
ALTER TABLE redes_paginas ADD COLUMN IF NOT EXISTS fuente_revisada timestamptz;

-- (6 dic 2026, recarga_ia) RECARGA DE IA (src/RecargaIa.php): si se acaba la IA del mes, el administrador paga una recarga con tarjeta
-- (Panel Tukán Central + Plux) y suma al tope de ESE mes. Solo las «pagada» suman. Idempotente.
CREATE TABLE IF NOT EXISTS ia_recargas (
    id             bigserial PRIMARY KEY,
    empresa_id     integer NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    mes            char(7) NOT NULL,                                  -- 2026-12: el mes al que suma
    paquete_usd    numeric(10,4) NOT NULL CHECK (paquete_usd > 0),    -- cuánto sube el tope (valor de ese día)
    precio_usd     numeric(10,2) NOT NULL CHECK (precio_usd >= 0),    -- lo que se cobra (más IVA)
    usuario_id     integer,
    usuario_nombre text NOT NULL DEFAULT '',
    estado         text NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente', 'pagada', 'rechazada')),
    metodo         text NOT NULL DEFAULT 'plux' CHECK (metodo IN ('plux', 'transferencia', 'cortesia', 'manual')),
    plux_cobro_id  integer,
    referencia     text,
    aprobada_por   text,
    aprobada_en    timestamptz,
    motivo_rechazo text,
    creada_en      timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS ia_recargas_mes ON ia_recargas (empresa_id, mes, estado);
INSERT INTO ajustes (clave, valor) VALUES ('ia_recarga_precio', '5.00'), ('ia_paquete_usd', '5.00'), ('ia_recargas_max_mes', '10') ON CONFLICT (clave) DO NOTHING;
-- Va incluido en el plan con IA: se agrega UNA sola vez a las cuentas que ya tenían el extra de IA (la marca evita encenderlo otra vez si Tukán lo apaga)
UPDATE empresas SET modulos = modulos || ',recarga_ia'
    WHERE (',' || modulos || ',') LIKE '%,ia,%' AND (',' || modulos || ',') NOT LIKE '%,recarga_ia,%' AND NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_recarga_ia');
INSERT INTO ajustes (clave, valor) SELECT 'migr_modulos_recarga_ia', now()::text WHERE NOT EXISTS (SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_recarga_ia');

-- (11 dic 2026, acortador) «Achicar enlaces» con el acortador propio (src/Acortador.php): ajustes de cada cuenta y enlaces ya achicados
-- (el mismo enlace largo no se vuelve a pedir). La dirección y el token del acortador van en config/.env. Idempotente.
CREATE TABLE IF NOT EXISTS acortador_ajustes (
    empresa_id integer PRIMARY KEY REFERENCES empresas(id) ON DELETE CASCADE,
    dominio    text NOT NULL DEFAULT 'ec.qfproducciones.com',
    auto       boolean NOT NULL DEFAULT false,              -- achicar solos los enlaces de lo que envía el programa
    cambiado   timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS acortador_enlaces (
    id         bigserial PRIMARY KEY,
    empresa_id integer NOT NULL REFERENCES empresas(id) ON DELETE CASCADE,
    url_larga  text NOT NULL,
    palabra    text NOT NULL,
    dominio    text NOT NULL,
    origen     text NOT NULL DEFAULT 'manual',               -- manual | boton | auto
    creado     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS acortador_enlaces_url ON acortador_enlaces (empresa_id, md5(url_larga));
CREATE INDEX IF NOT EXISTS acortador_enlaces_creado ON acortador_enlaces (empresa_id, creado DESC);

-- (19 dic 2026, redes carrusel) CARRUSEL en «Contenido para redes»: la imagen 1 sigue en imagen_ruta y las demás (2 a 10) van aquí,
-- como lista JSON de rutas dentro de la carpeta de archivos (mismo formato que imagen_ruta). '[]' = publicación de una sola imagen, como siempre. Idempotente.
ALTER TABLE redes_publicaciones ADD COLUMN IF NOT EXISTS imagenes_extra jsonb NOT NULL DEFAULT '[]';
