<?php
declare(strict_types=1);

/** CRUD del catalogo de productos: solo administrador (lo exige la tabla de rutas). */
final class ProductoController
{
    private const POR_PAGINA = 50;
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::conexion();
    }

    public function index(): void
    {
        // Filtros y pagina: se leen y validan aqui; el filtrado ocurre en SQL (servidor).
        $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
        $estado = in_array($_GET['estado'] ?? '', ['activo', 'inactivo'], true) ? $_GET['estado'] : '';
        $pagina = entero_o_null($_GET['pagina'] ?? null) ?? 1;

        $res = (new ProductoRepository($this->pdo))->listar($q, $estado, $pagina, self::POR_PAGINA);
        vista('admin/productos/index', [
            'titulo' => 'Productos', 'q' => $q, 'estado' => $estado,
            'productos' => $res['filas'], 'total' => $res['total'],
            'pagina' => $res['pagina'], 'paginas' => $res['paginas'],
        ]);
    }

    public function crear(): void
    {
        $this->formulario('crear', ['sku' => '', 'nombre' => '', 'precio' => ''], []);
    }

    public function guardar(): void
    {
        $errores = (new ProductoService($this->pdo))->crear($_POST, (int) Auth::usuario()['id']);
        if ($errores === []) {
            Sesion::flash('ok', 'Producto creado correctamente.');
            redirigir('productos/index');
        }
        $this->formulario('crear', $this->datosPrevios(), $errores);
    }

    public function editar(): void
    {
        $id = entero_o_null($_GET['id'] ?? null);
        $p = $id !== null ? (new ProductoRepository($this->pdo))->buscarPorId($id) : null;
        if ($p === null) {
            abortar(404, 'El producto no existe.');
        }
        $this->formulario('editar', ['id' => $p['id'], 'sku' => $p['sku'], 'nombre' => $p['nombre'], 'precio' => $p['precio']], []);
    }

    public function actualizar(): void
    {
        $id = entero_o_null($_POST['id'] ?? null);
        $p = $id !== null ? (new ProductoRepository($this->pdo))->buscarPorId($id) : null;
        if ($p === null) {
            abortar(404, 'El producto no existe.');
        }
        $errores = (new ProductoService($this->pdo))->actualizar($id, $_POST, (int) Auth::usuario()['id']);
        if ($errores === []) {
            Sesion::flash('ok', 'Producto actualizado correctamente.');
            redirigir('productos/index');
        }
        $datos = $this->datosPrevios();
        $datos['id'] = $p['id'];
        $this->formulario('editar', $datos, $errores);
    }

    public function estado(): void
    {
        $id = entero_o_null($_POST['id'] ?? null);
        if ($id === null || !in_array($_POST['activo'] ?? null, ['0', '1'], true)) {
            abortar(404, 'Solicitud no válida.');
        }
        $activo = $_POST['activo'] === '1';
        $errores = (new ProductoService($this->pdo))->cambiarEstado($id, $activo, (int) Auth::usuario()['id']);
        if ($errores === []) {
            Sesion::flash('ok', $activo ? 'Producto activado.' : 'Producto desactivado.');
        } else {
            Sesion::flash('error', implode(' ', $errores));
        }
        redirigir('productos/index');
    }

    private function datosPrevios(): array
    {
        $t = static fn (string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
        return ['sku' => $t('sku'), 'nombre' => $t('nombre'), 'precio' => $t('precio')];
    }

    private function formulario(string $modo, array $datos, array $errores): void
    {
        vista('admin/productos/form', [
            'titulo'  => $modo === 'crear' ? 'Nuevo producto' : 'Editar producto',
            'modo'    => $modo,
            'datos'   => $datos,
            'errores' => $errores,
        ]);
    }
}
