-- =====================================================================
-- Locall Sell - Usuario de respaldo con privilegios MINIMOS (solo lectura).
-- Ejecutar en phpMyAdmin (pestana SQL) como root. CAMBIA la contrasena y usa la
-- misma en database\backup.cnf. Este usuario NO puede modificar datos.
-- Se crea para 'localhost' y '127.0.0.1' (segun como resuelva el cliente la conexion).
-- =====================================================================
CREATE USER IF NOT EXISTS 'locall_backup'@'localhost' IDENTIFIED BY 'CAMBIAR_ESTA_CONTRASENA';
CREATE USER IF NOT EXISTS 'locall_backup'@'127.0.0.1' IDENTIFIED BY 'CAMBIAR_ESTA_CONTRASENA';
GRANT SELECT, LOCK TABLES, SHOW VIEW, TRIGGER, EVENT ON locall_sell.* TO 'locall_backup'@'localhost';
GRANT SELECT, LOCK TABLES, SHOW VIEW, TRIGGER, EVENT ON locall_sell.* TO 'locall_backup'@'127.0.0.1';
FLUSH PRIVILEGES;
