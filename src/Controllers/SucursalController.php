<?php
declare(strict_types=1);

/** CRUD de sucursales: solo administrador (lo exige la tabla de rutas). */
final class SucursalController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::conexion();
    }

    public function index(): void
    {
        vista('admin/sucursales/index', [
            'titulo'     => 'Sucursales',
            'sucursales' => (new SucursalRepository($this->pdo))->listar(),
        ]);
    }

    public function crear(): void
    {
        $this->formulario('crear', ['codigo' => '', 'nombre' => '', 'direccion' => ''], []);
    }

    public function guardar(): void
    {
        $errores = (new SucursalService($this->pdo))->crear($_POST, (int) Auth::usuario()['id']);
        if ($errores === []) {
            Sesion::flash('ok', 'Sucursal creada correctamente.');
            redirigir('sucursales/index');
        }
        $this->formulario('crear', $this->datosPrevios(), $errores);
    }

    public function editar(): void
    {
        $id = entero_o_null($_GET['id'] ?? null);
        $s = $id !== null ? (new SucursalRepository($this->pdo))->buscarPorId($id) : null;
        if ($s === null) {
            abortar(404, 'La sucursal no existe.');
        }
        $this->formulario('editar', [
            'id' => $s['id'], 'codigo' => $s['codigo'], 'nombre' => $s['nombre'], 'direccion' => $s['direccion'] ?? '',
        ], []);
    }

    public function actualizar(): void
    {
        $id = entero_o_null($_POST['id'] ?? null);
        $s = $id !== null ? (new SucursalRepository($this->pdo))->buscarPorId($id) : null;
        if ($s === null) {
            abortar(404, 'La sucursal no existe.');
        }
        $errores = (new SucursalService($this->pdo))->actualizar($id, $_POST, (int) Auth::usuario()['id']);
        if ($errores === []) {
            Sesion::flash('ok', 'Sucursal actualizada correctamente.');
            redirigir('sucursales/index');
        }
        $datos = $this->datosPrevios();
        $datos['id'] = $s['id'];
        $datos['codigo'] = $s['codigo'];   // el codigo no se edita
        $this->formulario('editar', $datos, $errores);
    }

    public function estado(): void
    {
        $id = entero_o_null($_POST['id'] ?? null);
        if ($id === null || !in_array($_POST['activa'] ?? null, ['0', '1'], true)) {
            abortar(404, 'Solicitud no válida.');
        }
        $activa = $_POST['activa'] === '1';
        $errores = (new SucursalService($this->pdo))->cambiarEstado($id, $activa, (int) Auth::usuario()['id']);
        if ($errores === []) {
            Sesion::flash('ok', $activa ? 'Sucursal activada.' : 'Sucursal desactivada.');
        } else {
            Sesion::flash('error', implode(' ', $errores));
        }
        redirigir('sucursales/index');
    }

    private function datosPrevios(): array
    {
        $t = static fn (string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
        return ['codigo' => $t('codigo'), 'nombre' => $t('nombre'), 'direccion' => $t('direccion')];
    }

    private function formulario(string $modo, array $datos, array $errores): void
    {
        vista('admin/sucursales/form', [
            'titulo'  => $modo === 'crear' ? 'Nueva sucursal' : 'Editar sucursal',
            'modo'    => $modo,
            'datos'   => $datos,
            'errores' => $errores,
        ]);
    }
}
