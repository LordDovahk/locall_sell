/* Locall Sell - comportamiento de interfaz. La seguridad real vive en el servidor. */
(function () {
    'use strict';

    // Confirmacion en acciones sensibles: <form data-confirm="mensaje">
    document.addEventListener('submit', function (ev) {
        var f = ev.target;
        var msg = f.getAttribute && f.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) {
            ev.preventDefault();
        }
    });

    // Formulario de usuario: la sucursal solo aplica a empleados.
    document.addEventListener('DOMContentLoaded', function () {
        var rol = document.getElementById('rol');
        var campo = document.getElementById('campo-sucursal');
        if (!rol || !campo) { return; }
        var sel = campo.querySelector('select');
        function actualizar() {
            var empleado = rol.value === 'empleado';
            campo.hidden = !empleado;
            if (sel) { sel.disabled = !empleado; }
        }
        rol.addEventListener('change', actualizar);
        actualizar();
    });
})();
