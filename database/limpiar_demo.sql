-- =====================================================================
-- Locall Sell - Limpieza de ventas SINTETICAS (generadas por seed_ventas_demo.php)
-- Ejecutar en phpMyAdmin (pestana SQL) como root: locall_app no tiene permiso DELETE.
-- Solo borra folios con la marca "-T" (p. ej. SUA-20260115-T000042).
-- Los folios reales (SUA-AAAAMMDD-NNNNNN) NO se tocan.
-- =====================================================================
USE locall_sell;

DELETE d FROM venta_detalle d JOIN ventas v ON v.id = d.venta_id WHERE v.folio LIKE '%-T%';
DELETE FROM ventas WHERE folio LIKE '%-T%';

-- Verificacion: debe devolver 0
SELECT COUNT(*) AS ventas_sinteticas_restantes FROM ventas WHERE folio LIKE '%-T%';
