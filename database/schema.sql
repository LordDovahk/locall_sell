-- =====================================================================
-- Locall Sell - Esquema de base de datos (MySQL / MariaDB, motor InnoDB)
-- Importar desde phpMyAdmin o:  mysql -u root -p < database/schema.sql
-- =====================================================================
CREATE DATABASE IF NOT EXISTS locall_sell
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE locall_sell;

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- Sucursales (la matriz es una fila mas; "codigo" se usa en el folio)
-- ---------------------------------------------------------------------
CREATE TABLE sucursales (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo      CHAR(3)      NOT NULL,
  nombre      VARCHAR(100) NOT NULL,
  direccion   VARCHAR(255) NULL,
  estado      ENUM('activa','inactiva') NOT NULL DEFAULT 'activa',
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sucursales_nombre (nombre),
  UNIQUE KEY uq_sucursales_codigo (codigo)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Usuarios. admin => sucursal_id NULL; empleado => sucursal_id obligatorio.
-- password_hash VARCHAR(255) para admitir cualquier algoritmo de password_hash().
-- ---------------------------------------------------------------------
CREATE TABLE usuarios (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario        VARCHAR(50)  NOT NULL,
  nombre         VARCHAR(100) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  rol            ENUM('admin','empleado') NOT NULL,
  sucursal_id    INT UNSIGNED NULL,
  activo         TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_usuario (usuario),
  KEY idx_usuarios_sucursal (sucursal_id),
  CONSTRAINT fk_usuarios_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales (id),
  CONSTRAINT ck_usuarios_rol_sucursal CHECK (
    (rol = 'admin' AND sucursal_id IS NULL) OR (rol = 'empleado' AND sucursal_id IS NOT NULL)
  )
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Catalogo central. Los productos NO se borran fisicamente: solo activo=0.
-- ---------------------------------------------------------------------
CREATE TABLE productos (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sku         VARCHAR(40)  NOT NULL,
  nombre      VARCHAR(150) NOT NULL,
  precio      DECIMAL(10,2) NOT NULL,
  activo      TINYINT(1)   NOT NULL DEFAULT 1,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_productos_sku (sku),
  KEY idx_productos_nombre (nombre),
  CONSTRAINT ck_productos_precio CHECK (precio >= 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Inventario independiente por sucursal. La existencia nunca es negativa.
-- stock_minimo vive aqui (por sucursal) para el reporte RF-21.
-- ---------------------------------------------------------------------
CREATE TABLE inventario (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sucursal_id  INT UNSIGNED NOT NULL,
  producto_id  INT UNSIGNED NOT NULL,
  existencia   INT NOT NULL DEFAULT 0,
  stock_minimo INT NOT NULL DEFAULT 0,
  updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventario_sucursal_producto (sucursal_id, producto_id),
  KEY idx_inventario_producto (producto_id),
  CONSTRAINT fk_inventario_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales (id),
  CONSTRAINT fk_inventario_producto FOREIGN KEY (producto_id) REFERENCES productos (id),
  CONSTRAINT ck_inventario_existencia CHECK (existencia >= 0),
  CONSTRAINT ck_inventario_minimo CHECK (stock_minimo >= 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Contador de folios por sucursal y dia (se incrementa dentro de la
-- transaccion de venta; folio = CODIGO-AAAAMMDD-NNNNNN).
-- ---------------------------------------------------------------------
CREATE TABLE secuencia_folios (
  sucursal_id  INT UNSIGNED NOT NULL,
  fecha        DATE         NOT NULL,
  ultimo       INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (sucursal_id, fecha),
  CONSTRAINT fk_folios_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales (id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Ventas y detalle. Totales y fecha los calcula/persiste el servidor.
-- ---------------------------------------------------------------------
CREATE TABLE ventas (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  folio        VARCHAR(30)  NOT NULL,
  token        CHAR(32)     NULL,
  sucursal_id  INT UNSIGNED NOT NULL,
  usuario_id   INT UNSIGNED NOT NULL,
  fecha        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  subtotal     DECIMAL(12,2) NOT NULL,
  descuento    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total        DECIMAL(12,2) NOT NULL,
  estado       ENUM('completada','cancelada') NOT NULL DEFAULT 'completada',
  PRIMARY KEY (id),
  UNIQUE KEY uq_ventas_folio (folio),
  UNIQUE KEY uq_ventas_token (token),
  KEY idx_ventas_sucursal_fecha (sucursal_id, fecha),
  KEY idx_ventas_fecha (fecha),
  KEY idx_ventas_usuario (usuario_id),
  CONSTRAINT fk_ventas_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales (id),
  CONSTRAINT fk_ventas_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios (id),
  CONSTRAINT ck_ventas_montos CHECK (subtotal >= 0 AND descuento >= 0 AND total >= 0)
) ENGINE=InnoDB;

CREATE TABLE venta_detalle (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  venta_id        INT UNSIGNED NOT NULL,
  producto_id     INT UNSIGNED NOT NULL,
  cantidad        INT UNSIGNED NOT NULL,
  precio_unitario DECIMAL(10,2) NOT NULL,
  importe         DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_detalle_venta (venta_id),
  KEY idx_detalle_producto (producto_id),
  CONSTRAINT fk_detalle_venta    FOREIGN KEY (venta_id)    REFERENCES ventas (id),
  CONSTRAINT fk_detalle_producto FOREIGN KEY (producto_id) REFERENCES productos (id),
  CONSTRAINT ck_detalle_cantidad CHECK (cantidad > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Ajustes de inventario. cantidad = delta con signo (+entrada / -salida).
-- ---------------------------------------------------------------------
CREATE TABLE ajustes_inventario (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sucursal_id          INT UNSIGNED NOT NULL,
  producto_id          INT UNSIGNED NOT NULL,
  cantidad             INT NOT NULL,
  existencia_anterior  INT NOT NULL,
  existencia_nueva     INT NOT NULL,
  motivo               VARCHAR(255) NOT NULL,
  usuario_id           INT UNSIGNED NOT NULL,
  fecha                DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ajustes_sucursal_fecha (sucursal_id, fecha),
  KEY idx_ajustes_producto (producto_id),
  CONSTRAINT fk_ajustes_sucursal FOREIGN KEY (sucursal_id) REFERENCES sucursales (id),
  CONSTRAINT fk_ajustes_producto FOREIGN KEY (producto_id) REFERENCES productos (id),
  CONSTRAINT fk_ajustes_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios (id),
  CONSTRAINT ck_ajustes_cantidad CHECK (cantidad <> 0),
  CONSTRAINT ck_ajustes_nueva    CHECK (existencia_nueva >= 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Bitacora de eventos (autenticacion, accesos denegados, ajustes).
-- usuario_id NULL cuando el evento no se asocia a una cuenta valida.
-- ---------------------------------------------------------------------
CREATE TABLE log_eventos (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tipo        VARCHAR(40)  NOT NULL,
  usuario_id  INT UNSIGNED NULL,
  usuario_txt VARCHAR(50)  NULL,
  ip          VARCHAR(45)  NULL,
  detalle     VARCHAR(500) NULL,
  fecha       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_log_tipo_fecha (tipo, fecha),
  KEY idx_log_usuario (usuario_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Intentos de login (limite de intentos, RF de seguridad; se usa en Fase 1/6).
-- ---------------------------------------------------------------------
CREATE TABLE intentos_login (
  id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario  VARCHAR(50) NOT NULL,
  ip       VARCHAR(45) NOT NULL,
  exito    TINYINT(1)  NOT NULL DEFAULT 0,
  fecha    DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_intentos_usuario_fecha (usuario, fecha),
  KEY idx_intentos_ip_fecha (ip, fecha)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Usuario dedicado de la aplicacion (privilegios minimos; NO usar root).
-- 1) CAMBIA la contrasena antes de ejecutar.  2) Debe coincidir con DB_PASS en .env.
-- Sin DELETE ni DDL: no hay borrado fisico en el sistema (se desactiva).
-- Excepcion: intentos_login puede depurarse (se concede DELETE solo ahi).
-- ---------------------------------------------------------------------
CREATE USER IF NOT EXISTS 'locall_app'@'localhost' IDENTIFIED BY 'CAMBIAR_ESTA_CONTRASENA';
GRANT SELECT, INSERT, UPDATE ON locall_sell.* TO 'locall_app'@'localhost';
GRANT DELETE ON locall_sell.intentos_login TO 'locall_app'@'localhost';
FLUSH PRIVILEGES;

ALTER TABLE productos ADD CONSTRAINT chk_productos_precio_positivo CHECK (precio > 0);
ALTER TABLE venta_detalle ADD CONSTRAINT chk_detalle_precio_positivo CHECK (precio_unitario > 0);
ALTER TABLE ventas ADD CONSTRAINT chk_ventas_total_positivo CHECK (total > 0);
