<?php
declare(strict_types=1);

/**
 * Crea/actualiza los usuarios de PRUEBA con password_hash() (bcrypt por defecto).
 * Uso (solo consola):  php database/seed_usuarios.php
 * Requiere haber ejecutado schema.sql y seed.sql, y tener .env configurado.
 * NO usar estas credenciales fuera de desarrollo.
 */
if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("Solo disponible desde consola.\n");
}

require_once __DIR__ . "/../config/database.php";

// [usuario, nombre, contrasena de prueba, rol, codigo de sucursal (null para admin)]
$usuarios = [
    ["admin",      "Administrador Matriz",  "Admin#2026", "admin",    null],
    ["empleadoA1", "Empleado Sucursal A",   "EmpA#2026",  "empleado", "SUA"],
    ["empleadoB1", "Empleado Sucursal B",   "EmpB#2026",  "empleado", "SUB"],
];

$pdo = Database::conexion();
$buscaSucursal = $pdo->prepare("SELECT id FROM sucursales WHERE codigo = :codigo");
// Upsert: reejecutar el script restablece las contrasenas de prueba.
$upsert = $pdo->prepare(
    "INSERT INTO usuarios (usuario, nombre, password_hash, rol, sucursal_id, activo)
     VALUES (:usuario, :nombre, :hash, :rol, :sucursal_id, 1)
     ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), password_hash = VALUES(password_hash),
                             rol = VALUES(rol), sucursal_id = VALUES(sucursal_id), activo = 1"
);

foreach ($usuarios as [$usuario, $nombre, $clave, $rol, $codigo]) {
    $sucursalId = null;
    if ($codigo !== null) {
        $buscaSucursal->execute([":codigo" => $codigo]);
        $sucursalId = $buscaSucursal->fetchColumn();
        if ($sucursalId === false) {
            fwrite(STDERR, "Sucursal $codigo no existe. Ejecuta seed.sql primero.\n");
            exit(1);
        }
    }
    $upsert->execute([
        ":usuario"     => $usuario,
        ":nombre"      => $nombre,
        ":hash"        => password_hash($clave, PASSWORD_DEFAULT),
        ":rol"         => $rol,
        ":sucursal_id" => $sucursalId,
    ]);
    echo "OK  $usuario ($rol)\n";
}
echo "Listo. Usuarios de prueba creados/actualizados.\n";
