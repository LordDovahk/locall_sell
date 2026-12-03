-- =====================================================================
-- Locall Sell - Migracion Fase 4 (punto de venta)
-- Ejecutar UNA SOLA VEZ en phpMyAdmin (pestana SQL) con un usuario con permisos
-- de DDL (root). El usuario de la app (locall_app) NO puede alterar tablas.
-- Instalaciones nuevas: ya viene incluido en schema.sql, no hace falta ejecutarla.
--
-- ventas.token: identificador unico por intento de venta (lo genera el navegador).
-- Evita duplicados si la respuesta del servidor se pierde y el cajero reintenta.
-- =====================================================================
USE locall_sell;

ALTER TABLE ventas
  ADD COLUMN token CHAR(32) NULL AFTER folio,
  ADD UNIQUE KEY uq_ventas_token (token);
