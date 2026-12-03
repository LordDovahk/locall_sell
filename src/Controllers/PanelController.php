<?php
declare(strict_types=1);

/** Paneles de inicio. La ruta ya valida el rol; aqui solo se arma la vista. */
final class PanelController
{
    public function matriz(): void
    {
        vista('admin/panel', ['titulo' => 'Panel Matriz']);
    }

    public function sucursal(): void
    {
        $u = Auth::usuario();
        // La sucursal sale de la BD (via Auth), nunca de un parametro del navegador.
        vista('branch/panel', ['titulo' => 'Panel de sucursal', 'sucursal' => (string) $u['sucursal_nombre']]);
    }
}
