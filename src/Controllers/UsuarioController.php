<?php
declare(strict_types=1);

/** CRUD de usuarios: solo administrador (lo exige la tabla de rutas). */
final class UsuarioController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::conexion();
    }

    public function index(): void
    {
        vista('admin/usuarios/index', [
            'titulo'   => 'Usuarios',
            'usuarios' => (new UsuarioRepository($this->pdo))->listar(),
            'actorId'  => (int) Auth::usuario()['id'],
        ]);
    }

    public function crear(): void
    {
        $this->formulario('crear', ['usuario' => '', 'nombre' => '', 'rol' => 'empleado', 'sucursal_id' => ''], []);
    }

    public function guardar(): void
    {
        $errores = (new UsuarioService($this->pdo))->crear($_POST, (int) Auth::usuario()['id']);
        if ($errores === []) {
            Sesion::flash('ok', 'Usuario creado correctamente.');
            redirigir('usuarios/index');
        }
        $this->formulario('crear', $this->datosPrevios(), $errores);
    }

    public function editar(): void
    {
        $id = entero_o_null($_GET['id'] ?? null);
        $u = $id !== null ? (new UsuarioRepository($this->pdo))->buscarPorId($id) : null;
        if ($u === null) {
            abortar(404, 'El usuario no existe.');
        }
        $this->formulario('editar', [
            'id' => $u['id'], 'usuario' => $u['usuario'], 'nombre' => $u['nombre'],
            'rol' => $u['rol'], 'sucursal_id' => $u['sucursal_id'] ?? '',
        ], []);
    }

    public function actualizar(): void
    {
        $id = entero_o_null($_POST['id'] ?? null);
        $repo = new UsuarioRepository($this->pdo);
        $u = $id !== null ? $repo->buscarPorId($id) : null;
        if ($u === null) {
            abortar(404, 'El usuario no existe.');
        }
        $errores = (new UsuarioService($this->pdo))->actualizar($id, $_POST, (int) Auth::usuario()['id']);
        if ($errores === []) {
            Sesion::flash('ok', 'Usuario actualizado correctamente.');
            redirigir('usuarios/index');
        }
        $datos = $this->datosPrevios();
        $datos['id'] = $u['id'];
        $datos['usuario'] = $u['usuario']; // el nombre de usuario no se edita
        $this->formulario('editar', $datos, $errores);
    }

    public function estado(): void
    {
        $id = entero_o_null($_POST['id'] ?? null);
        if ($id === null || !in_array($_POST['activo'] ?? null, ['0', '1'], true)) {
            abortar(404, 'Solicitud no válida.');
        }
        $activo = $_POST['activo'] === '1';
        $errores = (new UsuarioService($this->pdo))->cambiarEstado($id, $activo, (int) Auth::usuario()['id']);
        if ($errores === []) {
            Sesion::flash('ok', $activo ? 'Usuario activado.' : 'Usuario desactivado.');
        } else {
            Sesion::flash('error', implode(' ', $errores));
        }
        redirigir('usuarios/index');
    }

    private function datosPrevios(): array
    {
        $t = static fn (string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
        return ['usuario' => $t('usuario'), 'nombre' => $t('nombre'), 'rol' => $t('rol'), 'sucursal_id' => $t('sucursal_id')];
    }

    private function formulario(string $modo, array $datos, array $errores): void
    {
        $actorId = (int) Auth::usuario()['id'];
        vista('admin/usuarios/form', [
            'titulo'     => $modo === 'crear' ? 'Nuevo usuario' : 'Editar usuario',
            'modo'       => $modo,
            'datos'      => $datos,
            'errores'    => $errores,
            'sucursales' => (new SucursalRepository($this->pdo))->listarActivas(),
            'esPropio'   => $modo === 'editar' && (int) ($datos['id'] ?? 0) === $actorId,
        ]);
    }
}
