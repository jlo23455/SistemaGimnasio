-- ============================================================
-- SistemaGimnasio
-- Base de datos inicial para MySQL 8.4 LTS
-- ============================================================
--
-- Ejecutar completo en una conexión dedicada, sobre una
-- instancia donde todavía no exista db_gimnasios.
--
-- No ejecutar con opciones que ignoren errores o continúen
-- automáticamente después de un error.
--
-- El DDL realiza commits implícitos en MySQL.
-- La transacción posterior protege los datos semilla,
-- no la creación de la estructura.
--
-- No contiene triggers ni procedimientos almacenados.
-- ============================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci;
SET SESSION time_zone = '+00:00';

SET SESSION sql_mode =
    'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

CREATE DATABASE db_gimnasios
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_0900_ai_ci;

USE db_gimnasios;

-- ============================================================
-- 1. GIMNASIOS
-- ============================================================

CREATE TABLE gimnasios (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(150) NOT NULL,
    activo TINYINT UNSIGNED NOT NULL DEFAULT 1,
    moneda CHAR(3) NOT NULL,
    zona_horaria VARCHAR(64) NOT NULL,
    direccion VARCHAR(500) NULL DEFAULT NULL,
    telefono VARCHAR(25) NULL DEFAULT NULL,
    correo VARCHAR(254) NULL DEFAULT NULL,

    PRIMARY KEY (id),

    CONSTRAINT ck_gimnasios_nombre
        CHECK (CHAR_LENGTH(TRIM(nombre)) > 0),

    CONSTRAINT ck_gimnasios_activo
        CHECK (activo IN (0, 1)),

    CONSTRAINT ck_gimnasios_moneda
        CHECK (
            REGEXP_LIKE(
                moneda COLLATE utf8mb4_0900_bin,
                '^[A-Z]{3}$',
                'c'
            )
        ),

    CONSTRAINT ck_gimnasios_zona_horaria
        CHECK (CHAR_LENGTH(TRIM(zona_horaria)) > 0)
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- La validez real de moneda y zona IANA se comprueba en Negocios.

-- ============================================================
-- 2. ROLES
-- ============================================================

CREATE TABLE roles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(20) NOT NULL,
    descripcion VARCHAR(255) NULL DEFAULT NULL,

    PRIMARY KEY (id),

    CONSTRAINT uq_roles_nombre
        UNIQUE (nombre),

    CONSTRAINT ck_roles_nombre
        CHECK (
            nombre COLLATE utf8mb4_0900_bin
                IN ('Administrador', 'Entrenador', 'Cliente')
        )
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- ============================================================
-- 3. USUARIOS
-- ============================================================

CREATE TABLE usuarios (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    gimnasio_id INT UNSIGNED NOT NULL,
    rol_id INT UNSIGNED NOT NULL,
    username VARCHAR(50) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    nombre_completo VARCHAR(150) NOT NULL,
    identificacion_personal VARCHAR(30) NULL DEFAULT NULL,
    telefono VARCHAR(25) NULL DEFAULT NULL,
    correo VARCHAR(254) NULL DEFAULT NULL,
    activo TINYINT UNSIGNED NOT NULL DEFAULT 1,

    PRIMARY KEY (id),

    CONSTRAINT uq_usuarios_username
        UNIQUE (username),

    CONSTRAINT uq_usuarios_gimnasio_identificacion
        UNIQUE (gimnasio_id, identificacion_personal),

    KEY ix_usuarios_gimnasio_rol_activo
        (gimnasio_id, rol_id, activo),

    KEY ix_usuarios_gimnasio_nombre
        (gimnasio_id, nombre_completo),

    KEY ix_usuarios_rol
        (rol_id),

    CONSTRAINT fk_usuarios_gimnasio
        FOREIGN KEY (gimnasio_id)
        REFERENCES gimnasios (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT fk_usuarios_rol
        FOREIGN KEY (rol_id)
        REFERENCES roles (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT ck_usuarios_username
        CHECK (CHAR_LENGTH(TRIM(username)) > 0),

    CONSTRAINT ck_usuarios_password_hash
        CHECK (CHAR_LENGTH(TRIM(password_hash)) > 0),

    CONSTRAINT ck_usuarios_nombre
        CHECK (CHAR_LENGTH(TRIM(nombre_completo)) > 0),

    CONSTRAINT ck_usuarios_identificacion
        CHECK (
            identificacion_personal IS NULL
            OR CHAR_LENGTH(TRIM(identificacion_personal)) > 0
        ),

    CONSTRAINT ck_usuarios_activo
        CHECK (activo IN (0, 1))
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- UNIQUE admite varias identificaciones NULL.
-- Negocios debe normalizar username e identificación.
-- La identificación es obligatoria para Cliente y Entrenador.
-- El CHECK del hash solo evita valores vacíos: la generación
-- y verificación criptográfica corresponden al servidor.

-- ============================================================
-- 4. ENTRENADORES
-- ============================================================

CREATE TABLE entrenadores (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id INT UNSIGNED NOT NULL,
    especialidad VARCHAR(150) NULL DEFAULT NULL,
    activo TINYINT UNSIGNED NOT NULL DEFAULT 1,

    PRIMARY KEY (id),

    CONSTRAINT uq_entrenadores_usuario
        UNIQUE (usuario_id),

    CONSTRAINT fk_entrenadores_usuario
        FOREIGN KEY (usuario_id)
        REFERENCES usuarios (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT ck_entrenadores_activo
        CHECK (activo IN (0, 1))
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- ============================================================
-- 5. CLIENTES
-- ============================================================

CREATE TABLE clientes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id INT UNSIGNED NOT NULL,
    entrenador_id INT UNSIGNED NULL DEFAULT NULL,
    fecha_nacimiento DATE NULL DEFAULT NULL,
    activo TINYINT UNSIGNED NOT NULL DEFAULT 1,

    PRIMARY KEY (id),

    CONSTRAINT uq_clientes_usuario
        UNIQUE (usuario_id),

    KEY ix_clientes_entrenador_activo
        (entrenador_id, activo),

    CONSTRAINT fk_clientes_usuario
        FOREIGN KEY (usuario_id)
        REFERENCES usuarios (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT fk_clientes_entrenador
        FOREIGN KEY (entrenador_id)
        REFERENCES entrenadores (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT ck_clientes_activo
        CHECK (activo IN (0, 1))
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- La coincidencia de gimnasio entre Cliente y Entrenador
-- principal requiere comprobación en Negocios/Datos.

-- ============================================================
-- 6. PLANES
-- ============================================================

CREATE TABLE planes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    gimnasio_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    descripcion VARCHAR(1000) NOT NULL,
    precio DECIMAL(12,2) NOT NULL,
    duracion_meses SMALLINT UNSIGNED NOT NULL,
    activo TINYINT UNSIGNED NOT NULL DEFAULT 1,

    PRIMARY KEY (id),

    CONSTRAINT uq_planes_gimnasio_nombre
        UNIQUE (gimnasio_id, nombre),

    CONSTRAINT fk_planes_gimnasio
        FOREIGN KEY (gimnasio_id)
        REFERENCES gimnasios (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT ck_planes_nombre
        CHECK (CHAR_LENGTH(TRIM(nombre)) > 0),

    CONSTRAINT ck_planes_descripcion
        CHECK (CHAR_LENGTH(TRIM(descripcion)) > 0),

    CONSTRAINT ck_planes_precio
        CHECK (precio >= 0),

    CONSTRAINT ck_planes_duracion
        CHECK (duracion_meses > 0),

    CONSTRAINT ck_planes_activo
        CHECK (activo IN (0, 1))
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- ============================================================
-- 7. MEMBRESIAS
-- ============================================================

CREATE TABLE membresias (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cliente_id INT UNSIGNED NOT NULL,
    plan_id INT UNSIGNED NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_vencimiento DATE NOT NULL,
    estado VARCHAR(10) NOT NULL,
    precio_contratado DECIMAL(12,2) NOT NULL,
    duracion_contratada_meses SMALLINT UNSIGNED NOT NULL,
    fecha_cancelacion DATETIME(6) NULL DEFAULT NULL,
    motivo_cancelacion VARCHAR(500) NULL DEFAULT NULL,

    PRIMARY KEY (id),

    KEY ix_membresias_cliente_estado_fechas
        (cliente_id, estado, fecha_inicio, fecha_vencimiento),

    KEY ix_membresias_plan_inicio
        (plan_id, fecha_inicio),

    KEY ix_membresias_estado_vencimiento
        (estado, fecha_vencimiento),

    CONSTRAINT fk_membresias_cliente
        FOREIGN KEY (cliente_id)
        REFERENCES clientes (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT fk_membresias_plan
        FOREIGN KEY (plan_id)
        REFERENCES planes (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT ck_membresias_fechas
        CHECK (fecha_vencimiento > fecha_inicio),

    CONSTRAINT ck_membresias_estado
        CHECK (
            estado COLLATE utf8mb4_0900_bin
                IN ('ACTIVA', 'VENCIDA', 'CANCELADA')
        ),

    CONSTRAINT ck_membresias_precio
        CHECK (precio_contratado >= 0),

    CONSTRAINT ck_membresias_duracion
        CHECK (duracion_contratada_meses > 0),

    CONSTRAINT ck_membresias_cancelacion
        CHECK (
            (
                estado COLLATE utf8mb4_0900_bin = 'CANCELADA'
                AND fecha_cancelacion IS NOT NULL
                AND motivo_cancelacion IS NOT NULL
                AND CHAR_LENGTH(TRIM(motivo_cancelacion)) > 0
            )
            OR
            (
                estado COLLATE utf8mb4_0900_bin
                    IN ('ACTIVA', 'VENCIDA')
                AND fecha_cancelacion IS NULL
                AND motivo_cancelacion IS NULL
            )
        )
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- fecha_cancelacion representa un instante UTC.
--
-- Reglas de superposición que deben resolver Negocios/Datos:
-- 1. ACTIVA y VENCIDA bloquean todo el período inclusivo.
-- 2. CANCELADA bloquea hasta el menor valor entre:
--    fecha_vencimiento y fecha local de cancelación.
-- 3. Si la cancelación local precede al inicio, el intervalo
--    bloqueante está vacío.
-- 4. Una cancelación durante la vigencia deja libre el día
--    siguiente a su fecha local, sujeto a otros períodos.
-- 5. Deben serializarse las operaciones del mismo Cliente.
--
-- La cancelación no cambia las condiciones originales
-- ni elimina o modifica automáticamente el Pago.

-- ============================================================
-- 8. PAGOS
-- ============================================================

CREATE TABLE pagos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    membresia_id INT UNSIGNED NOT NULL,
    monto DECIMAL(12,2) NOT NULL,
    fecha_hora DATETIME(6) NOT NULL,
    metodo_pago VARCHAR(20) NOT NULL,
    referencia VARCHAR(100) NULL DEFAULT NULL,

    PRIMARY KEY (id),

    CONSTRAINT uq_pagos_membresia
        UNIQUE (membresia_id),

    KEY ix_pagos_fecha
        (fecha_hora),

    CONSTRAINT fk_pagos_membresia
        FOREIGN KEY (membresia_id)
        REFERENCES membresias (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT ck_pagos_monto
        CHECK (monto >= 0),

    CONSTRAINT ck_pagos_metodo
        CHECK (
            metodo_pago COLLATE utf8mb4_0900_bin
                IN (
                    'EFECTIVO',
                    'TARJETA',
                    'TRANSFERENCIA',
                    'SINPE_MOVIL'
                )
        ),

    CONSTRAINT ck_pagos_referencia
        CHECK (
            referencia IS NULL
            OR CHAR_LENGTH(TRIM(referencia)) > 0
        )
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- La FK y el UNIQUE garantizan como máximo un Pago por Membresia.
-- La existencia obligatoria de ese Pago se garantiza mediante
-- creación atómica de ambos registros y prohibición de borrar
-- posteriormente el Pago de forma independiente.
-- monto debe coincidir con precio_contratado: regla de negocio.
-- fecha_hora se almacena en UTC.

-- ============================================================
-- 9. ASISTENCIAS
-- ============================================================

CREATE TABLE asistencias (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cliente_id INT UNSIGNED NOT NULL,
    fecha_entrada_local DATE NOT NULL,
    hora_entrada_local TIME(0) NOT NULL,

    PRIMARY KEY (id),

    CONSTRAINT uq_asistencias_cliente_fecha
        UNIQUE (cliente_id, fecha_entrada_local),

    KEY ix_asistencias_fecha_cliente
        (fecha_entrada_local, cliente_id),

    CONSTRAINT fk_asistencias_cliente
        FOREIGN KEY (cliente_id)
        REFERENCES clientes (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT ck_asistencias_hora
        CHECK (
            hora_entrada_local >= '00:00:00'
            AND hora_entrada_local <= '23:59:59'
        )
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- Negocios obtiene la fecha/hora local desde un instante
-- del servidor y la zona horaria del Gimnasio.
-- Debe verificar una Membresia vigente antes de registrar.
-- No existe relación directa Asistencia -> Membresia.

-- ============================================================
-- 10. EJERCICIOS
-- ============================================================

CREATE TABLE ejercicios (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    gimnasio_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(150) NOT NULL,
    descripcion VARCHAR(2000) NOT NULL,
    grupo_muscular VARCHAR(100) NULL DEFAULT NULL,
    equipo_requerido VARCHAR(150) NULL DEFAULT NULL,
    activo TINYINT UNSIGNED NOT NULL DEFAULT 1,

    PRIMARY KEY (id),

    CONSTRAINT uq_ejercicios_gimnasio_nombre
        UNIQUE (gimnasio_id, nombre),

    CONSTRAINT fk_ejercicios_gimnasio
        FOREIGN KEY (gimnasio_id)
        REFERENCES gimnasios (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT ck_ejercicios_nombre
        CHECK (CHAR_LENGTH(TRIM(nombre)) > 0),

    CONSTRAINT ck_ejercicios_descripcion
        CHECK (CHAR_LENGTH(TRIM(descripcion)) > 0),

    CONSTRAINT ck_ejercicios_activo
        CHECK (activo IN (0, 1))
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- ============================================================
-- 11. RUTINAS
-- ============================================================

CREATE TABLE rutinas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cliente_id INT UNSIGNED NOT NULL,
    entrenador_id INT UNSIGNED NOT NULL,
    nombre VARCHAR(150) NOT NULL,
    fecha_creacion DATETIME(6) NOT NULL,
    activa TINYINT UNSIGNED NOT NULL DEFAULT 0,
    objetivo VARCHAR(500) NULL DEFAULT NULL,
    observaciones VARCHAR(2000) NULL DEFAULT NULL,

    cliente_activo_id INT UNSIGNED
        GENERATED ALWAYS AS (
            CASE
                WHEN activa = 1 THEN cliente_id
                ELSE NULL
            END
        ) VIRTUAL,

    PRIMARY KEY (id),

    CONSTRAINT uq_rutinas_cliente_activo
        UNIQUE (cliente_activo_id),

    KEY ix_rutinas_cliente_activa_fecha
        (cliente_id, activa, fecha_creacion),

    KEY ix_rutinas_entrenador
        (entrenador_id),

    CONSTRAINT fk_rutinas_cliente
        FOREIGN KEY (cliente_id)
        REFERENCES clientes (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT fk_rutinas_entrenador
        FOREIGN KEY (entrenador_id)
        REFERENCES entrenadores (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT ck_rutinas_nombre
        CHECK (CHAR_LENGTH(TRIM(nombre)) > 0),

    CONSTRAINT ck_rutinas_activa
        CHECK (activa IN (0, 1))
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- cliente_activo_id no es editable ni una nueva relación.
-- UNIQUE permite múltiples NULL para rutinas inactivas,
-- pero solo un cliente_activo_id no nulo por Cliente.
--
-- Activar requiere al menos un DetalleRutina.
-- Cambiar la rutina activa requiere coordinación transaccional:
-- bloquear Cliente, desactivar la anterior, activar la nueva.
-- También debe impedirse borrar el último detalle si sigue activa.

-- ============================================================
-- 12. DETALLES_RUTINA
-- ============================================================

CREATE TABLE detalles_rutina (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    rutina_id INT UNSIGNED NOT NULL,
    ejercicio_id INT UNSIGNED NOT NULL,
    numero_sesion SMALLINT UNSIGNED NOT NULL,
    orden SMALLINT UNSIGNED NOT NULL,
    series SMALLINT UNSIGNED NULL DEFAULT NULL,
    repeticiones SMALLINT UNSIGNED NULL DEFAULT NULL,
    carga_kg DECIMAL(7,2) NULL DEFAULT NULL,
    duracion_segundos INT UNSIGNED NULL DEFAULT NULL,
    descanso_segundos INT UNSIGNED NULL DEFAULT NULL,
    observaciones VARCHAR(1000) NULL DEFAULT NULL,

    PRIMARY KEY (id),

    CONSTRAINT uq_detalles_rutina_posicion
        UNIQUE (rutina_id, numero_sesion, orden),

    KEY ix_detalles_rutina_ejercicio
        (ejercicio_id),

    CONSTRAINT fk_detalles_rutina_rutina
        FOREIGN KEY (rutina_id)
        REFERENCES rutinas (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT fk_detalles_rutina_ejercicio
        FOREIGN KEY (ejercicio_id)
        REFERENCES ejercicios (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,

    CONSTRAINT ck_detalles_rutina_sesion
        CHECK (numero_sesion > 0),

    CONSTRAINT ck_detalles_rutina_orden
        CHECK (orden > 0),

    CONSTRAINT ck_detalles_rutina_series
        CHECK (series IS NULL OR series > 0),

    CONSTRAINT ck_detalles_rutina_repeticiones
        CHECK (repeticiones IS NULL OR repeticiones > 0),

    CONSTRAINT ck_detalles_rutina_carga
        CHECK (carga_kg IS NULL OR carga_kg >= 0),

    CONSTRAINT ck_detalles_rutina_duracion
        CHECK (duracion_segundos IS NULL OR duracion_segundos > 0),

    CONSTRAINT ck_detalles_rutina_descanso
        CHECK (descanso_segundos IS NULL OR descanso_segundos >= 0),

    CONSTRAINT ck_detalles_rutina_prescripcion
        CHECK (
            repeticiones IS NOT NULL
            OR duracion_segundos IS NOT NULL
        )
) ENGINE = InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

-- ============================================================
-- REGLAS NO GARANTIZADAS COMPLETAMENTE POR EL ESQUEMA
-- ============================================================
--
-- Negocios/Datos deberán garantizar:
--
-- A. Contexto autenticado y aislamiento:
--    - Usuario, Cliente y Entrenador dentro del gimnasio autorizado.
--    - Cliente y entrenador principal del mismo gimnasio.
--    - Cliente y Plan de Membresia del mismo gimnasio.
--    - Cliente y Entrenador de Rutina del mismo gimnasio.
--    - Ejercicio y Rutina del mismo gimnasio.
--    Las FK simples garantizan existencia, no estas igualdades.
--
-- B. Correspondencia Usuario-Rol-Perfil:
--    - Cliente requiere rol Cliente e identificación.
--    - Entrenador requiere rol Entrenador e identificación.
--    - Una cuenta no puede tener ambos perfiles.
--    - Las cuentas con esos roles requieren su perfil.
--
-- C. Contrataciones:
--    - No superposición según el período bloqueante aprobado.
--    - Cálculo correcto de duración en meses.
--    - Creación atómica Membresia + Pago.
--    - Igualdad de monto y precio contratado.
--    - Conservación de condiciones históricas.
--
-- D. Asistencias:
--    - Membresia ACTIVA, iniciada y no vencida.
--    - Gimnasio, Usuario y Cliente habilitados.
--    - Coordinación con cancelaciones concurrentes.
--
-- E. Rutinas:
--    - Una activa necesita al menos un detalle.
--    - Cambio coordinado de rutina activa.
--    - Eliminación del último detalle coordinada con el estado.
--
-- F. Historial:
--    - No borrar pagos o historiales mediante operaciones libres.
--    - No trasladar cuentas ni recursos entre gimnasios.
--    - No cambiar libremente moneda o zona horaria con historial.
--
-- El uso de transacciones no reemplaza los bloqueos necesarios
-- para serializar operaciones concurrentes del mismo Cliente.
-- No se desactivan FOREIGN_KEY_CHECKS ni los CHECK.
-- ============================================================

-- ============================================================
-- DATOS SEMILLA: SOLO DESARROLLO
-- ============================================================
--
-- Todas las cuentas de prueba usan la contraseña:
--     rasmuslerdorf
--
-- Hash bcrypt válido del ejemplo oficial de PHP:
-- https://www.php.net/manual/en/function.password-verify.php
--
-- Credenciales:
-- PowerFit Gym:
--   power_admin
--   power_entrenador
--   power_cliente1
--   power_cliente2
--
-- Titan Fitness:
--   titan_admin
--   titan_entrenador
--   titan_cliente1
--   titan_cliente2
--
-- El hash compartido se utiliza solo para esta demostración.
-- No utilizar estas cuentas o credenciales en producción.
-- ============================================================

SET @seed_password_hash =
    '$2y$12$4Umg0rCJwMswRw/l.SwHvuQV01coP0eWmGzd61QH2RvAOMANUBGC.';

SET @seed_ahora_utc = UTC_TIMESTAMP(6);

-- Ambos gimnasios semilla están en Costa Rica, UTC-06:00.
-- Se usa un desplazamiento explícito solo para estos seeders,
-- evitando depender de las tablas de zonas horarias de MySQL.
-- La aplicación utilizará America/Costa_Rica mediante su
-- biblioteca de zonas horarias, no un desplazamiento fijo global.

SET @seed_ahora_local =
    CONVERT_TZ(@seed_ahora_utc, '+00:00', '-06:00');

SET @seed_hoy_local = DATE(@seed_ahora_local);
SET @seed_hora_local = CAST(@seed_ahora_local AS TIME(0));

-- Comienzo del día local de prueba convertido a UTC.
SET @seed_inicio_dia_utc =
    CONVERT_TZ(
        CAST(@seed_hoy_local AS DATETIME),
        '-06:00',
        '+00:00'
    );

-- Para evitar ambigüedades de fin de mes en los ejemplos,
-- el cliente 1 de cada gimnasio contrata un mes calendario;
-- el cliente 2 contrata tres meses desde el primero del mes.
-- Las fechas son inclusivas y comienzan en el mes de ejecución.

SET @seed_inicio_mes =
    DATE_SUB(
        @seed_hoy_local,
        INTERVAL (DAYOFMONTH(@seed_hoy_local) - 1) DAY
    );

SET @seed_fin_mensual = LAST_DAY(@seed_inicio_mes);

SET @seed_fin_trimestral =
    DATE_SUB(
        DATE_ADD(@seed_inicio_mes, INTERVAL 3 MONTH),
        INTERVAL 1 DAY
    );

-- Pago al inicio del período, convertido a UTC para mantener
-- coherencia cronológica con las asistencias de hoy.
SET @seed_pago_utc =
    CONVERT_TZ(
        CAST(@seed_inicio_mes AS DATETIME),
        '-06:00',
        '+00:00'
    );

START TRANSACTION;

-- ------------------------------------------------------------
-- Gimnasios y roles
-- ------------------------------------------------------------

INSERT INTO gimnasios
    (id, nombre, activo, moneda, zona_horaria,
     direccion, telefono, correo)
VALUES
    (1, 'PowerFit Gym', 1, 'CRC', 'America/Costa_Rica',
     'Dirección ficticia: San José centro',
     '2222-1001', 'contacto@powerfit.example'),
    (2, 'Titan Fitness', 1, 'CRC', 'America/Costa_Rica',
     'Dirección ficticia: Heredia centro',
     '2222-1002', 'contacto@titan.example');

INSERT INTO roles (id, nombre, descripcion)
VALUES
    (1, 'Administrador', 'Administra exclusivamente su gimnasio.'),
    (2, 'Entrenador', 'Gestiona entrenamiento dentro de su gimnasio.'),
    (3, 'Cliente', 'Consulta sus propios datos y programas.');

-- ------------------------------------------------------------
-- Usuarios
-- Las identificaciones se repiten ENTRE gimnasios para probar
-- la unicidad contextual. Los usernames nunca se repiten.
-- ------------------------------------------------------------

INSERT INTO usuarios
    (id, gimnasio_id, rol_id, username, password_hash,
     nombre_completo, identificacion_personal,
     telefono, correo, activo)
VALUES
    (1, 1, 1, 'power_admin', @seed_password_hash,
     'Adriana Solano', NULL,
     '8888-1001', 'admin@powerfit.example', 1),

    (2, 1, 2, 'power_entrenador', @seed_password_hash,
     'Carlos Vega', '101110111',
     '8888-1002', 'entrenador@powerfit.example', 1),

    (3, 1, 3, 'power_cliente1', @seed_password_hash,
     'Daniela Mora', '202220222',
     '8888-1003', 'cliente1@powerfit.example', 1),

    (4, 1, 3, 'power_cliente2', @seed_password_hash,
     'Esteban Rojas', '303330333',
     '8888-1004', 'cliente2@powerfit.example', 1),

    (5, 2, 1, 'titan_admin', @seed_password_hash,
     'Gabriela Torres', NULL,
     '8888-2001', 'admin@titan.example', 1),

    (6, 2, 2, 'titan_entrenador', @seed_password_hash,
     'Carlos Vega', '101110111',
     '8888-2002', 'entrenador@titan.example', 1),

    (7, 2, 3, 'titan_cliente1', @seed_password_hash,
     'Daniela Mora', '202220222',
     '8888-2003', 'cliente1@titan.example', 1),

    (8, 2, 3, 'titan_cliente2', @seed_password_hash,
     'Esteban Rojas', '303330333',
     '8888-2004', 'cliente2@titan.example', 1);

-- Las personas repetidas representan cuentas independientes
-- en gimnasios diferentes, no cuentas compartidas.

INSERT INTO entrenadores
    (id, usuario_id, especialidad, activo)
VALUES
    (1, 2, 'Entrenamiento de fuerza y acondicionamiento', 1),
    (2, 6, 'Entrenamiento funcional y movilidad', 1);

INSERT INTO clientes
    (id, usuario_id, entrenador_id, fecha_nacimiento, activo)
VALUES
    (1, 3, 1, '1995-04-12', 1),
    (2, 4, 1, '1990-09-23', 1),
    (3, 7, 2, '1995-04-12', 1),
    (4, 8, 2, '1990-09-23', 1);

-- ------------------------------------------------------------
-- Planes
-- Nombres iguales en gimnasios distintos son válidos.
-- ------------------------------------------------------------

INSERT INTO planes
    (id, gimnasio_id, nombre, descripcion,
     precio, duracion_meses, activo)
VALUES
    (1, 1, 'Mensual',
     'Acceso durante un mes según las fechas contratadas.',
     25000.00, 1, 1),

    (2, 1, 'Trimestral',
     'Acceso durante tres meses según las fechas contratadas.',
     70000.00, 3, 1),

    (3, 2, 'Mensual',
     'Acceso durante un mes según las fechas contratadas.',
     28000.00, 1, 1),

    (4, 2, 'Trimestral',
     'Acceso durante tres meses según las fechas contratadas.',
     78000.00, 3, 1);

-- ------------------------------------------------------------
-- Membresias y pagos
-- Cuatro clientes, cuatro contrataciones, cuatro pagos.
-- Todo se confirma en la misma transacción de seeders.
-- ------------------------------------------------------------

INSERT INTO membresias
    (id, cliente_id, plan_id, fecha_inicio, fecha_vencimiento,
     estado, precio_contratado, duracion_contratada_meses,
     fecha_cancelacion, motivo_cancelacion)
VALUES
    (1, 1, 1, @seed_inicio_mes, @seed_fin_mensual,
     'ACTIVA', 25000.00, 1, NULL, NULL),

    (2, 2, 2, @seed_inicio_mes, @seed_fin_trimestral,
     'ACTIVA', 70000.00, 3, NULL, NULL),

    (3, 3, 3, @seed_inicio_mes, @seed_fin_mensual,
     'ACTIVA', 28000.00, 1, NULL, NULL),

    (4, 4, 4, @seed_inicio_mes, @seed_fin_trimestral,
     'ACTIVA', 78000.00, 3, NULL, NULL);

INSERT INTO pagos
    (id, membresia_id, monto, fecha_hora, metodo_pago, referencia)
VALUES
    (1, 1, 25000.00, @seed_pago_utc, 'EFECTIVO', NULL),
    (2, 2, 70000.00, @seed_pago_utc, 'SINPE_MOVIL',
     'DEMO-POWER-SINPE-002'),
    (3, 3, 28000.00, @seed_pago_utc, 'TARJETA',
     'DEMO-TITAN-TARJETA-003'),
    (4, 4, 78000.00, @seed_pago_utc, 'TRANSFERENCIA',
     'DEMO-TITAN-TRANSFERENCIA-004');

-- ------------------------------------------------------------
-- Asistencias del día local de ejecución
-- Todas tienen una Membresia vigente en los datos semilla.
-- ------------------------------------------------------------

INSERT INTO asistencias
    (id, cliente_id, fecha_entrada_local, hora_entrada_local)
VALUES
    (1, 1, @seed_hoy_local, @seed_hora_local),
    (2, 2, @seed_hoy_local, @seed_hora_local),
    (3, 3, @seed_hoy_local, @seed_hora_local),
    (4, 4, @seed_hoy_local, @seed_hora_local);

-- ------------------------------------------------------------
-- Catálogos independientes de ejercicios
-- ------------------------------------------------------------

INSERT INTO ejercicios
    (id, gimnasio_id, nombre, descripcion,
     grupo_muscular, equipo_requerido, activo)
VALUES
    (1, 1, 'Sentadilla con peso corporal',
     'Flexionar y extender piernas manteniendo una postura controlada.',
     'Piernas', NULL, 1),

    (2, 1, 'Remo con mancuerna',
     'Realizar la tracción de forma controlada con apoyo estable.',
     'Espalda', 'Mancuerna y banco', 1),

    (3, 1, 'Caminata en cinta',
     'Caminar a intensidad moderada según indicación del entrenador.',
     'Acondicionamiento general', 'Cinta de caminar', 1),

    (4, 2, 'Sentadilla con peso corporal',
     'Ejercicio de piernas del catálogo propio de Titan Fitness.',
     'Piernas', NULL, 1),

    (5, 2, 'Press de pecho con mancuernas',
     'Extender los brazos de forma controlada sobre un banco estable.',
     'Pecho', 'Mancuernas y banco', 1),

    (6, 2, 'Bicicleta estática',
     'Pedalear a intensidad moderada según indicación del entrenador.',
     'Acondicionamiento general', 'Bicicleta estática', 1);

-- ------------------------------------------------------------
-- Rutinas
-- Se crean inactivas, se agregan detalles y luego se activan.
-- Hay además un borrador vacío por gimnasio.
-- ------------------------------------------------------------

INSERT INTO rutinas
    (id, cliente_id, entrenador_id, nombre,
     fecha_creacion, activa, objetivo, observaciones)
VALUES
    (1, 1, 1, 'Adaptación general PowerFit',
     @seed_inicio_dia_utc, 0,
     'Familiarización con entrenamiento general.',
     'Datos de demostración; ajustar bajo supervisión.'),

    (2, 2, 1, 'Borrador PowerFit',
     @seed_inicio_dia_utc, 0,
     'Programa pendiente de completar.', NULL),

    (3, 3, 2, 'Adaptación general Titan',
     @seed_inicio_dia_utc, 0,
     'Familiarización con entrenamiento general.',
     'Datos de demostración; ajustar bajo supervisión.'),

    (4, 4, 2, 'Borrador Titan',
     @seed_inicio_dia_utc, 0,
     'Programa pendiente de completar.', NULL);

INSERT INTO detalles_rutina
    (id, rutina_id, ejercicio_id, numero_sesion, orden,
     series, repeticiones, carga_kg, duracion_segundos,
     descanso_segundos, observaciones)
VALUES
    (1, 1, 1, 1, 1,
     3, 10, NULL, NULL, 60,
     'Priorizar la técnica.'),

    (2, 1, 2, 1, 2,
     3, 10, 5.00, NULL, 60,
     'Repeticiones por lado.'),

    (3, 1, 3, 1, 3,
     1, NULL, NULL, 600, 0,
     'Ritmo cómodo.'),

    (4, 3, 4, 1, 1,
     3, 10, NULL, NULL, 60,
     'Priorizar la técnica.'),

    (5, 3, 5, 1, 2,
     3, 10, 4.00, NULL, 60,
     'Carga indicada por mancuerna.'),

    (6, 3, 6, 1, 3,
     1, NULL, NULL, 600, 0,
     'Ritmo cómodo.');

-- Solo se activan rutinas que ya tienen detalles.
-- Las otras dos permanecen inactivas y pueden estar vacías.

UPDATE rutinas
SET activa = 1
WHERE id IN (1, 3);

COMMIT;

-- ============================================================
-- FIN DEL SCRIPT
-- ============================================================
--
-- Resultado esperado:
--   2 gimnasios
--   3 roles
--   8 usuarios
--   2 entrenadores
--   4 clientes
--   4 planes
--   4 membresias
--   4 pagos
--   4 asistencias
--   6 ejercicios
--   4 rutinas: 2 activas y 2 borradores
--   6 detalles_rutina
--
-- Las membresias semilla son vigentes al ejecutar el script.
-- El paso del tiempo exige la gestión posterior de vencimientos.
--
-- Ante un error durante los seeders, ejecutar ROLLBACK y
-- revisar el error antes de continuar. No confirmar parcialmente.
-- ============================================================
