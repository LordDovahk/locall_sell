# Locall Sell

Plataforma web de gestión centralizada de ventas e inventarios (matriz + sucursales A y B).
ITSX · Programación Web. Arquitectura cliente-servidor de tres capas: HTML/CSS/JS → Apache + PHP → MySQL/MariaDB (InnoDB, PDO).

> **Estado: Fase 6 (endurecimiento y pruebas).** Hasta la Fase 5 más bitácora, endurecimiento, scripts de verificación y respaldos. HTTPS y guía de red: Fase 7. Matriz de pruebas en `docs/pruebas.md`.

## 1. Requisitos
- XAMPP reciente (Apache, PHP 8.x, MySQL/MariaDB). `php` accesible desde consola (en Windows: `C:\xampp\php`).
- Navegador Chrome, Edge o Firefox reciente.

## 2. Instalación en XAMPP (desarrollo)
1. Copia la carpeta `locall_sell/` en `C:\xampp\htdocs\` (o `/opt/lampp/htdocs/`).
2. Inicia **Apache** y **MySQL** desde el panel de XAMPP.
3. **Antes** de importar, abre `database/schema.sql`, busca `CAMBIAR_ESTA_CONTRASENA` y pon una contraseña propia para el usuario `locall_app`.
4. Importa en este orden (phpMyAdmin → Importar, o consola):
   ```
   mysql -u root -p < database/schema.sql
   mysql -u root -p < database/seed.sql
   ```
5. Copia `.env.example` como `.env` y pon la **misma** contraseña en `DB_PASS`.
6. Crea los usuarios de prueba (usa `password_hash()`):
   ```
   php database/seed_usuarios.php
   ```
7. Abre `http://localhost/locall_sell/public/` (en XAMPP con otro puerto, p. ej. `http://localhost:8081/locall_sell/public/`) → muestra la pantalla de **inicio de sesión**.

> `root` solo se usa para instalar la BD. **La aplicación nunca usa root**: se conecta como `locall_app` (SELECT/INSERT/UPDATE; sin DELETE ni DDL, salvo DELETE en `intentos_login`).

### Recomendado: exponer solo `public/`
Las carpetas `config/`, `src/`, `views/`, `database/` y `docs/` incluyen `.htaccess` que niega el acceso web directo. Para mayor seguridad, configura un VirtualHost cuyo `DocumentRoot` sea `.../locall_sell/public`.

## 3. Credenciales de prueba (SOLO desarrollo)
| Usuario | Contraseña | Rol | Sucursal |
|---|---|---|---|
| `admin` | `Admin#2026` | Administrador | Matriz (sin sucursal) |
| `empleadoA1` | `EmpA#2026` | Empleado | Sucursal A |
| `empleadoB1` | `EmpB#2026` | Empleado | Sucursal B |

Cámbialas o elimínalas antes de cualquier uso operativo.

## 4. Datos semilla
- Sucursales: Matriz (`MTZ`), Sucursal A (`SUA`), Sucursal B (`SUB`). Direcciones "Por definir" (no fueron proporcionadas).
- 10 productos de ejemplo. Inventario inicial solo en A y B, con stock mínimo 10 y tres casos de stock bajo para probar el reporte RF-21.

## 5. Estructura
```
locall_sell/
├── public/        único directorio expuesto (index.php, assets/, api/)
├── config/        database.php (conexión PDO)
├── src/           Repositories · Services · Controllers · Middleware · Helpers
├── views/         layouts · auth · admin · branch
├── database/      schema.sql · seed.sql · seed_usuarios.php
├── docs/          pruebas.md (matriz de pruebas, Fase 6)
├── .env.example   plantilla de credenciales (.env real NO se versiona)
└── README.md
```

## 6. Respaldo y restauración (objetivo inicial: RPO 24 h · RTO 4 h)
**Respaldo diario** (programar con el Programador de tareas de Windows o `cron`):
```
mysqldump -u root -p --single-transaction --routines --default-character-set=utf8mb4 locall_sell > backups/locall_sell_AAAAMMDD.sql
```
`--single-transaction` genera un respaldo consistente de tablas InnoDB sin bloquear las ventas.
- Guarda una copia en un equipo/medio distinto al servidor y conserva al menos 7 días.
- Protege la carpeta `backups/` (contiene datos de negocio y hashes); está en `.gitignore`.

**Restauración:**
```
mysql -u root -p -e "DROP DATABASE IF EXISTS locall_sell; CREATE DATABASE locall_sell CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p locall_sell < backups/locall_sell_AAAAMMDD.sql
```
Después verifica `public/index.php` y revisa que el usuario `locall_app` conserve sus privilegios. Prueba la restauración periódicamente: un respaldo no probado no cuenta para cumplir el RTO.

## 7. Notas de red (resumen; guía completa en la Fase 7)
- El servidor de la matriz es `192.168.10.10`; las sucursales A (`192.168.20.0/24`) y B (`192.168.30.0/24`) lo alcanzan por la red empresarial.
- Los navegadores de sucursal solo usan HTTP/HTTPS hacia Apache. **El puerto 3306 no debe ser accesible desde las sucursales**; solo PHP local accede a la BD (`DB_HOST=127.0.0.1`).
- No se asumen IPs de routers, gateways, anchos de banda ni parámetros OSPF: no fueron definidos.
- En operación real: HTTPS obligatorio, sin phpMyAdmin ni contraseñas por defecto de XAMPP visibles a las sucursales. HTTP solo en laboratorio aislado sin credenciales reales.

## 8. Decisiones de diseño de la Fase 0
- `stock_minimo` por sucursal en `inventario`.
- `sucursales.codigo` (3 letras) para el folio `CODIGO-AAAAMMDD-NNNNNN`, con contador en `secuencia_folios` (se incrementa dentro de la transacción de venta, Fase 4).
- Se añadió `intentos_login` para el límite de intentos de autenticación.
- `CHECK` en BD: existencia ≥ 0, precio ≥ 0, y coherencia rol/sucursal (admin sin sucursal, empleado con sucursal). Requieren MariaDB ≥ 10.2.1 o MySQL ≥ 8.0.16.
- `ventas.descuento` existe pero queda en 0 (descuentos deshabilitados).
- Sin borrado físico: usuarios, sucursales y productos se desactivan.

## 9. Criterios de la Fase 0
| Verificación | Resultado esperado |
|---|---|
| Importar `schema.sql` y `seed.sql` | Sin errores; 3 sucursales, 10 productos, 20 filas de inventario |
| `php database/seed_usuarios.php` | Imprime OK para los 3 usuarios; `password_hash` empieza con `$2y$` |
| Abrir la URL base (Fase 1) | Pantalla de login (la página "Conexión correcta" de la Fase 0 ya no existe) |
| `.env` con contraseña incorrecta | Mensaje genérico en pantalla; detalle solo en el log de PHP |
| Acceso web a `/locall_sell/config/` o `/src/` | 403 Forbidden |
| Insertar `inventario` duplicado (sucursal, producto) | Rechazado por `UNIQUE` |
| `UPDATE inventario SET existencia = -1` | Rechazado por `CHECK` |

## 10. Fase 1 — Autenticación y autorización

**Rutas** (`public/index.php?r=...`): `auth/login`, `auth/logout` (POST), `panel/matriz` (admin), `panel/sucursal` (empleado), `usuarios/index|crear|guardar|editar|actualizar|estado` (solo admin). Cada ruta declara en una tabla qué roles la pueden usar; el servidor lo verifica en cada petición.

**Decisiones de seguridad**
- Mensaje genérico ante cualquier fallo de login (usuario inexistente, contraseña errónea, cuenta desactivada o sucursal inactiva); el detalle queda en `log_eventos`.
- `password_hash()` / `password_verify()`; se ejecuta `password_verify` aunque el usuario no exista para igualar tiempos.
- Sesión: cookie `HttpOnly` + `SameSite=Lax` (+ `Secure` bajo HTTPS), `use_strict_mode`, ID regenerado al autenticar, expira a los 30 min de inactividad.
- En **cada petición** se relee al usuario desde la BD (rol, activo, sucursal): desactivar una cuenta o cambiarle el rol surte efecto de inmediato.
- Límite de intentos: 5 fallos por usuario+IP en 15 min (y 20 por IP). Un login correcto limpia los fallos de ese usuario+IP. Se usa `REMOTE_ADDR`, no `X-Forwarded-For`.
- CSRF: token por sesión exigido en todo POST (incluido login y logout).
- Cabeceras: CSP restrictiva (sin scripts ni estilos en línea), `X-Frame-Options: DENY`, `nosniff`, `Cache-Control: no-store`. `display_errors` desactivado; errores solo en el log de PHP.
- Usuarios: no hay borrado físico; un admin no puede desactivarse ni cambiarse el rol, y siempre debe quedar al menos un administrador activo (comprobado con `SELECT ... FOR UPDATE` dentro de una transacción).
- Contraseñas: mínimo 8 caracteres, con letra y número, máximo 72 (límite de bcrypt).

**Cómo probar:** inicia sesión con las credenciales de la sección 3 y recorre los casos de `docs/pruebas.md`. Para revisar la bitácora: `SELECT tipo, usuario_txt, ip, detalle, fecha FROM log_eventos ORDER BY id DESC;`.

**Si te bloqueas con el límite de intentos** (desarrollo): `DELETE FROM intentos_login;` desde phpMyAdmin con el usuario root.

## 11. Fase 2 — Sucursales y catálogo

**Rutas nuevas (solo admin):** `sucursales/index|crear|guardar|editar|actualizar|estado` y `productos/index|crear|guardar|editar|actualizar|estado`.

**Reglas**
- Sucursales: nombre único (sin distinguir mayúsculas) y código de 3 caracteres único. El código **no se edita** porque forma parte del folio de venta. Desactivar una sucursal impide el acceso de sus empleados de inmediato (la sesión se revalida en cada petición).
- Productos: SKU único, guardado en mayúsculas. El precio se valida como texto (0.00 a 99999999.99, máx. 2 decimales; acepta coma o punto) y nunca pasa por `float`. No hay borrado físico: solo activar/desactivar.
- Listado de productos: 50 por página, búsqueda por SKU/nombre y filtro por estado, todo en SQL con parámetros enlazados (los comodines `%` y `_` del usuario se escapan).
- Ante un duplicado simultáneo, la restricción `UNIQUE` de la BD es la última defensa y se traduce a un mensaje de validación.
- Bitácora: `sucursal_creada|editada|estado`, `producto_creado|editado|estado`.
- El inventario por sucursal se crea en la Fase 3 (no se generan filas automáticas al dar de alta sucursales o productos).

Casos de prueba: `docs/pruebas.md` (F2-01 a F2-21).

## 12. Fase 3 — Inventario

**Rutas nuevas:** `inventario/index` (admin y empleado), `inventario/ajuste`, `inventario/ajustar` (POST), `inventario/minimo` (POST) e `inventario/historial` (solo admin).

**Reglas**
- **Ámbito:** el empleado ve únicamente el inventario de su sucursal, tomada de la BD a través de la sesión; un `sucursal` recibido en la URL se ignora. El admin ve todo y filtra por sucursal, producto (SKU o nombre) y estado de existencia, siempre en SQL. 50 filas por página.
- **Estados:** Agotado (existencia 0), Stock bajo (existencia ≤ mínimo) y Normal.
- **Ajustes (solo admin):** entrada o salida, cantidad entera de 1 a 1,000,000 y motivo obligatorio (5 a 255 caracteres). Solo con sucursal y producto activos. Cada ajuste guarda responsable, fecha, existencia anterior y nueva.
- **Atomicidad:** transacción PDO con `SELECT ... FOR UPDATE` sobre la fila de inventario. La existencia nunca queda negativa (validación en servidor + `CHECK` en la BD) y dos ajustes simultáneos no se pisan.
- **Primera entrada:** crea la fila (existencia 0, mínimo 0) con `INSERT ... ON DUPLICATE KEY UPDATE id = id`, apoyado en `UNIQUE(sucursal_id, producto_id)`. Una salida sobre un producto sin inventario se rechaza. Si el ajuste se rechaza después de crear la fila, el `rollBack` la deshace.
- **Stock mínimo:** editable por el admin (0 a 1,000,000) por producto y sucursal.
- **Bitácora:** `ajuste_inventario` e `inventario_minimo`.

Casos de prueba: `docs/pruebas.md` (F3-01 a F3-24).

## 13. Fase 4 — Punto de venta

**Migración obligatoria (instalaciones existentes):** ejecuta **una vez** `database/migracion_fase4.sql` en phpMyAdmin (pestaña SQL, con `root`). Agrega `ventas.token`. El usuario `locall_app` no tiene permisos de DDL a propósito. Las instalaciones nuevas ya la incluyen en `schema.sql`. Sin la migración, confirmar ventas fallará.

**Rutas nuevas:** `pos/index`, `api/pos/buscar`, `api/pos/confirmar` (POST), `api/pos/estado` (solo empleado); `ventas/index` y `ventas/ver` (admin y empleado). Las rutas `api/*` responden JSON y heredan sesión, rol y CSRF (cabecera `X-CSRF-Token`).

**Cómo se garantiza la integridad**
- El navegador solo envía `producto_id`, `cantidad` y el precio que mostró (solo para detectar cambios). El servidor lee precios, calcula importes, subtotal y total, y fija folio y fecha. Cualquier total enviado se ignora.
- El dinero se calcula en **centavos enteros** (`Dinero`), nunca con `float`.
- Una sola transacción PDO: bloquea el inventario de todos los productos con `SELECT ... FOR UPDATE` (en orden de `producto_id`, para evitar interbloqueos), valida existencia y precio, toma el folio, inserta encabezado y detalle, descuenta existencias y hace `commit`. Cualquier fallo hace `rollBack` de todo.
- **Folio** `CODIGO-AAAAMMDD-NNNNNN`: el consecutivo diario por sucursal vive en `secuencia_folios` y se incrementa dentro de la transacción; un rollback no deja huecos.
- **Idempotencia:** el navegador genera un `token` por intento de venta (`ventas.token`, `UNIQUE`). Si la respuesta se pierde y el cajero reintenta, el servidor devuelve la venta ya registrada en lugar de duplicarla. Solo el mismo usuario y sucursal pueden recuperarla.
- **Cambio de precio:** si el precio vigente difiere del que vio el cajero, la venta se rechaza y el carrito se actualiza; nunca se cobra un precio que el cajero no vio.
- **Fallos de red:** a los 15 s sin respuesta la pantalla dice **"La venta NO está confirmada"**, conserva el carrito, bloquea su edición y ofrece "Verificar estado". La interfaz nunca afirma que se registró sin una respuesta de éxito del servidor. Tras un resultado incierto, el carrito no se puede modificar hasta verificar (así no se confunde una venta ya registrada con otra distinta).
- **Límites:** hasta 50 renglones y de 1 a 10,000 unidades por producto; renglones repetidos del mismo producto se fusionan.
- Precios finales en MXN, sin desglose de IVA; descuentos deshabilitados (descuento 0); sin cancelaciones ni devoluciones en esta fase.
- Consulta de ventas: el empleado solo ve su sucursal (el ámbito va en el SQL); una venta ajena abierta por URL da 404 y deja el evento `venta_fuera_de_ambito`.

**Prueba de rollback por consola**
```
cd /d d:\documentos\htdocs\locall_sell
d:\documentos\php\php.exe database\probar_rollback.php
```
Fuerza un error justo antes del `commit` y comprueba que no cambió nada, además de probar stock insuficiente, venta válida e idempotencia. La prueba C registra una venta real de 1 pieza en la Sucursal A (datos de prueba).

Casos de prueba: `docs/pruebas.md` (F4-01 a F4-33).

## 14. Fase 5 — Reportes

**Rutas nuevas:** `reportes/index`, `reportes/ventas`, `reportes/stock` (admin y empleado) y `reportes/comparacion` (solo admin). No requieren cambios en la BD.

**Reglas**
- **Ámbito:** el empleado ve Ventas por periodo y Stock bajo únicamente de su sucursal (de la BD vía sesión; un `sucursal` en la URL se ignora). El admin ve todo y puede filtrar por sucursal. La comparación entre sucursales es exclusiva del admin.
- **Periodo:** por defecto los últimos 30 días (hoy incluido); fechas "desde" y "hasta" inclusivas; máximo 366 días; se valida que sean fechas reales y que `desde ≤ hasta`. Solo cuentan ventas `completada`.
- **Ventas por periodo:** ventas, piezas, importe total y ticket promedio, con desglose por día o por mes (paginado a 50).
- **Comparación:** una fila por sucursal (las que tienen empleados o ventas en el periodo), con su participación en el total (barra `<progress>`, compatible con la CSP sin estilos en línea).
- **Stock bajo:** productos y sucursales activos con existencia ≤ stock mínimo, ordenados por faltante (mayor primero). Como el mínimo por defecto es 0, un producto agotado con mínimo 0 también aparece.
- **Rendimiento:** todas las agregaciones (`COUNT`, `SUM`, `GROUP BY`) se ejecutan en SQL; los rangos de fecha usan `fecha >= desde AND fecha < hasta+1 día` para aprovechar `idx_ventas_fecha` e `idx_ventas_sucursal_fecha`. Cada reporte muestra su tiempo de consulta en milisegundos.
- **Dinero:** los importes se agregan y se presentan en centavos enteros (sin `float`).

**Datos de prueba con volumen**
```
cd /d d:\documentos\htdocs\locall_sell
d:\documentos\php\php.exe database\seed_ventas_demo.php 20000
```
Genera ventas sintéticas repartidas en 12 meses (folios con `-T`, sin tocar el inventario). Para eliminarlas, ejecuta `database/limpiar_demo.sql` en phpMyAdmin como `root` (`locall_app` no tiene permiso `DELETE`). Mientras existan, aparecen también en la lista de ventas.

Casos de prueba: `docs/pruebas.md` (F5-01 a F5-28).

## 15. Fase 6 — Endurecimiento y pruebas

**Qué cambia (sin cambios en las tablas)**
- **`.htaccess` en la raíz y en `public/`:** impiden descargar `.env`, `.md`, `.sql`, `.bat`, `.cnf`, `.log`, `.example` y archivos ocultos, y desactivan el listado de directorios. Antes solo las subcarpetas internas estaban protegidas. Comprueba que `http://localhost:8081/locall_sell/.env` responda **403**.
- **Cabeceras nuevas:** `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `Strict-Transport-Security` (solo bajo HTTPS) y se quita `X-Powered-By`.
- **Bitácora:** los caracteres de control se eliminan de lo que se registra (no se pueden falsear líneas). Nuevo **visor de bitácora** (solo admin, solo lectura) con filtros por evento, usuario y fechas, paginado a 50.
- **Sesión:** además de los 30 min de inactividad, tope absoluto de **8 horas** desde el login.
- **Intentos de login:** se depuran automáticamente los de más de 30 días.
- **Vistas:** las salidas numéricas pasan por `(int)` y los textos por `e()`, de forma explícita.

**Scripts de verificación** (consola, desde `d:\documentos\htdocs\locall_sell`)
```
d:\documentos\php\php.exe database\auditoria_codigo.php
d:\documentos\php\php.exe database\verificar_seguridad.php
d:\documentos\php\php.exe database\medir_rendimiento.php
```
- **`auditoria_codigo.php`** (estática, no necesita servidor): busca superglobales dentro de consultas SQL, salidas HTML sin escapar, `innerHTML`/`eval` en JavaScript, formularios POST sin `Csrf::campo()`, funciones peligrosas, rutas públicas inesperadas y la presencia de los controles esperados. Es heurística: los `REVISAR` se confirman a mano.
- **`verificar_seguridad.php`** (con Apache encendido; acepta otra URL base como argumento): ~35 pruebas HTTP de rutas protegidas, roles, CSRF, bloqueo por intentos, cabeceras, cookie de sesión, archivos internos, parámetros hostiles y ámbito por sucursal. Genera eventos en la bitácora y 6 intentos fallidos del usuario ficticio `zz_prueba`, que borra al terminar. No crea ventas ni toca inventario.
- **`medir_rendimiento.php`:** p50/p95 de inventario (≤ 2 s), venta (≤ 3 s) y reporte de 30 días (≤ 5 s). La venta se mide hasta justo antes del `commit` y se revierte (no deja datos). Úsalo después de `seed_ventas_demo.php 20000`.

**Respaldos (RPO 24 h, RTO 4 h)**
1. Como `root`, ejecuta `database/crear_usuario_respaldo.sql` (usuario `locall_backup`, solo lectura; cambia la contraseña).
2. Copia `database\backup.cnf.example` como `database\backup.cnf` y escribe esa contraseña (el archivo no se versiona).
3. Ajusta las rutas al inicio de `database\respaldo.bat` y pruébalo. Prográmalo una vez al día en el Programador de tareas de Windows. Conserva 7 días; **copia también los respaldos a otro equipo o medio**.
4. Prueba la restauración con `database\restaurar_prueba.bat ruta\respaldo.sql`: restaura en una base temporal (`locall_sell_restauracion`), muestra hora de inicio y fin, y los conteos para compararlos con la base real. Un respaldo que no se ha probado no cuenta para cumplir el RTO.
5. Restauración real: `mysql -u root -p -e "DROP DATABASE locall_sell; CREATE DATABASE locall_sell CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"` y luego `mysql -u root -p locall_sell < respaldo.sql`. Después revisa que `locall_app` conserve sus privilegios.

**Lista de comprobación para XAMPP (regla 10)**
- Poner contraseña a `root` de MySQL y no usarlo en la aplicación (ya se usa `locall_app`).
- Restringir phpMyAdmin a `localhost` (`Require local` en `httpd-xampp.conf`) o desinstalarlo en el servidor operativo.
- Que las sucursales solo alcancen el puerto web del servidor; el puerto 3306 no debe ser accesible desde sus subredes (Fase 7).
- Apache: `ServerTokens Prod` y `ServerSignature Off`; PHP: `expose_php = Off`.

**Matriz de aceptación:** `docs/matriz_pruebas.md` (RF-01 a RF-21, RNF y reglas de seguridad, con columnas para registrar el resultado). Casos F6-01 a F6-19 en `docs/pruebas.md`.

**Limitaciones declaradas:** el límite de intentos es por usuario + IP (un ataque distribuido lo evadiría); sin doble factor ni cambio de contraseña por el propio usuario; HTTPS y red en la Fase 7.
