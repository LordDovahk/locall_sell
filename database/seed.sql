-- =====================================================================
-- Locall Sell - Datos de prueba (SOLO DESARROLLO). Ejecutar despues de schema.sql.
-- Los USUARIOS se crean con:  php database/seed_usuarios.php
-- (necesitan password_hash() real; no se incluyen hashes inventados aqui).
-- =====================================================================
USE locall_sell;
SET NAMES utf8mb4;

INSERT INTO sucursales (id, codigo, nombre, direccion, estado) VALUES
  (1, 'MTZ', 'Matriz',      'Por definir', 'activa'),
  (2, 'SUA', 'Sucursal A',  'Por definir', 'activa'),
  (3, 'SUB', 'Sucursal B',  'Por definir', 'activa');

INSERT INTO productos (id, sku, nombre, precio, activo) VALUES
  (1,  'ARR-001', 'Arroz 1 kg',            28.50, 1),
  (2,  'FRI-001', 'Frijol negro 1 kg',     36.00, 1),
  (3,  'ACE-001', 'Aceite vegetal 900 ml', 45.90, 1),
  (4,  'AZU-001', 'Azúcar 1 kg',           31.00, 1),
  (5,  'CAF-001', 'Café soluble 200 g',   118.00, 1),
  (6,  'LEC-001', 'Leche entera 1 L',      26.50, 1),
  (7,  'GAL-001', 'Galletas surtidas',     22.00, 1),
  (8,  'JAB-001', 'Jabón de barra',        14.50, 1),
  (9,  'DET-001', 'Detergente 1 kg',       52.00, 1),
  (10, 'PAP-001', 'Papel higiénico 4 rollos', 39.00, 1);

-- Inventario inicial SOLO para las sucursales A y B (ids 2 y 3), stock minimo 10.
-- Existencias variadas y deterministas para poder probar reportes.
INSERT INTO inventario (sucursal_id, producto_id, existencia, stock_minimo)
SELECT s.id, p.id, 20 + ((p.id * 7 + s.id * 5) MOD 30), 10
FROM sucursales s CROSS JOIN productos p
WHERE s.id IN (2, 3);

-- Casos de stock bajo (existencia <= stock minimo) para el reporte RF-21.
UPDATE inventario SET existencia = 4  WHERE sucursal_id = 2 AND producto_id = 5;
UPDATE inventario SET existencia = 10 WHERE sucursal_id = 2 AND producto_id = 8;
UPDATE inventario SET existencia = 0  WHERE sucursal_id = 3 AND producto_id = 3;
