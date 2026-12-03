/*
 * Locall Sell - Punto de venta (cliente).
 * IMPORTANTE: este archivo SOLO arma el carrito y lo envia. Precios, importes, totales,
 * folio y fecha los decide el servidor; el total que se ve aqui es informativo.
 * Jamas se afirma que una venta se registro sin una respuesta de exito del servidor.
 * Todo el texto dinamico se inserta con textContent (nunca innerHTML).
 */
(function () {
    'use strict';

    var raiz = document.getElementById('pos');
    if (!raiz) { return; }

    var CSRF = raiz.getAttribute('data-csrf');
    var URL_BUSCAR = raiz.getAttribute('data-url-buscar');
    var URL_CONFIRMAR = raiz.getAttribute('data-url-confirmar');
    var URL_ESTADO = raiz.getAttribute('data-url-estado');
    var ESPERA_MS = 15000;
    var MAX_CANTIDAD = 10000;

    var qInput = document.getElementById('pos-q');
    var lista = document.getElementById('pos-resultados');
    var cuerpo = document.getElementById('pos-carrito');
    var totalEl = document.getElementById('pos-total');
    var estadoEl = document.getElementById('pos-estado');
    var btnConfirmar = document.getElementById('pos-confirmar');
    var btnVerificar = document.getElementById('pos-verificar');
    var btnVaciar = document.getElementById('pos-vaciar');

    var carrito = [];            // {id, sku, nombre, precio:"45.90", existencia, cantidad}
    var token = nuevoToken();    // identifica ESTE intento de venta (idempotencia en el servidor)
    var ocupado = false;         // peticion en curso
    var bloqueado = false;       // resultado incierto: el carrito no se puede modificar hasta verificar
    var resultados = [];
    var temporizador = null;
    var busquedaId = 0;

    // ---------- utilidades ----------
    function nuevoToken() {
        var a = new Uint8Array(16);
        (window.crypto || window.msCrypto).getRandomValues(a);
        return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }
    function el(tag, texto, clase) {
        var n = document.createElement(tag);
        if (texto !== undefined && texto !== null) { n.textContent = texto; }
        if (clase) { n.className = clase; }
        return n;
    }
    function aCentavos(s) {
        var p = String(s).split('.');
        var ent = parseInt(p[0], 10) || 0;
        var dec = parseInt(((p[1] || '') + '00').slice(0, 2), 10) || 0;
        return ent * 100 + dec;
    }
    function formato(c) {
        return '$' + Math.floor(c / 100).toLocaleString('en-US') + '.' + ('0' + (c % 100)).slice(-2);
    }
    function mostrar(tipo, mensajes) {
        estadoEl.className = 'alerta ' + (tipo === 'ok' ? 'alerta-ok' : (tipo === 'aviso' ? 'alerta-aviso' : 'alerta-error'));
        estadoEl.textContent = '';
        mensajes.forEach(function (m, i) {
            estadoEl.appendChild(el('p', m, i === 0 ? 'pos-msg-titulo' : ''));
        });
        estadoEl.hidden = false;
    }
    function ocultarEstado() { estadoEl.hidden = true; estadoEl.textContent = ''; }

    // ---------- carrito ----------
    function totalCentavos() {
        return carrito.reduce(function (s, it) { return s + aCentavos(it.precio) * it.cantidad; }, 0);
    }
    function actualizarBotones() {
        var vacio = carrito.length === 0;
        btnConfirmar.disabled = ocupado || vacio;
        btnVaciar.disabled = ocupado || vacio;
    }
    function renderCarrito() {
        cuerpo.textContent = '';
        if (carrito.length === 0) {
            var tr0 = el('tr');
            var td0 = el('td', 'El carrito está vacío.', 'nota');
            td0.colSpan = 6;
            tr0.appendChild(td0);
            cuerpo.appendChild(tr0);
        }
        carrito.forEach(function (it, idx) {
            var tr = el('tr');
            tr.appendChild(el('td', it.sku));
            tr.appendChild(el('td', it.nombre));
            tr.appendChild(el('td', formato(aCentavos(it.precio)), 'num'));

            var tdQ = el('td', null, 'num');
            var inp = el('input', null, 'entrada-min');
            inp.type = 'number'; inp.min = '1'; inp.max = String(Math.min(it.existencia, MAX_CANTIDAD)); inp.step = '1';
            inp.value = String(it.cantidad);
            inp.disabled = ocupado || bloqueado;
            inp.setAttribute('aria-label', 'Cantidad de ' + it.sku);
            inp.addEventListener('change', function () { cambiarCantidad(idx, inp.value); });
            tdQ.appendChild(inp);
            tr.appendChild(tdQ);

            tr.appendChild(el('td', formato(aCentavos(it.precio) * it.cantidad), 'num'));

            var tdX = el('td');
            var b = el('button', 'Quitar', 'btn btn-sec');
            b.type = 'button';
            b.disabled = ocupado || bloqueado;
            b.addEventListener('click', function () { carrito.splice(idx, 1); renderCarrito(); });
            tdX.appendChild(b);
            tr.appendChild(tdX);
            cuerpo.appendChild(tr);
        });
        totalEl.textContent = formato(totalCentavos());
        actualizarBotones();
    }
    function cambiarCantidad(idx, valor) {
        var it = carrito[idx];
        var n = parseInt(valor, 10);
        if (isNaN(n) || n < 1) { n = 1; }
        if (n > it.existencia) {
            n = it.existencia;
            mostrar('aviso', ['Solo hay ' + it.existencia + ' pieza(s) de ' + it.sku + ' en tu sucursal.']);
        }
        if (n > MAX_CANTIDAD) { n = MAX_CANTIDAD; }
        it.cantidad = n;
        renderCarrito();
    }
    function agregar(p) {
        if (bloqueado || ocupado) { return; }
        var it = null;
        carrito.forEach(function (x) { if (x.id === p.id) { it = x; } });
        if (it) {
            if (it.cantidad >= it.existencia) {
                mostrar('aviso', ['Ya agregaste toda la existencia disponible de ' + p.sku + '.']);
                return;
            }
            it.cantidad += 1;
            it.precio = p.precio;
            it.existencia = p.existencia;
        } else {
            if (p.existencia < 1) { return; }
            carrito.push({ id: p.id, sku: p.sku, nombre: p.nombre, precio: p.precio, existencia: p.existencia, cantidad: 1 });
        }
        ocultarEstado();
        renderCarrito();
    }

    // ---------- busqueda ----------
    function renderResultados(items) {
        resultados = items;
        lista.textContent = '';
        if (items.length === 0) {
            lista.appendChild(el('li', 'Sin resultados en el inventario de tu sucursal.', 'nota'));
            return;
        }
        items.forEach(function (p) {
            var li = el('li', null, 'pos-resultado');
            var info = el('div', null, 'pos-info');
            info.appendChild(el('strong', p.sku));
            info.appendChild(document.createTextNode(' · ' + p.nombre));
            info.appendChild(el('div', formato(aCentavos(p.precio)) + ' · Existencia: ' + p.existencia, 'nota'));
            li.appendChild(info);
            var b = el('button', p.existencia > 0 ? 'Agregar' : 'Agotado', 'btn btn-primario');
            b.type = 'button';
            b.disabled = p.existencia < 1 || bloqueado || ocupado;
            b.addEventListener('click', function () { agregar(p); });
            li.appendChild(b);
            lista.appendChild(li);
        });
    }
    function buscar() {
        var q = qInput.value.trim();
        if (q === '') { lista.textContent = ''; resultados = []; return; }
        var id = ++busquedaId;
        fetch(URL_BUSCAR + '&q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (id === busquedaId) { renderResultados(d.productos || []); } })
            .catch(function () {
                if (id !== busquedaId) { return; }
                lista.textContent = '';
                lista.appendChild(el('li', 'No se pudo buscar. Revisa la conexión.', 'nota'));
            });
    }
    qInput.addEventListener('input', function () {
        clearTimeout(temporizador);
        temporizador = setTimeout(buscar, 250);
    });
    qInput.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter') { return; }
        ev.preventDefault();
        var q = qInput.value.trim().toUpperCase();
        resultados.forEach(function (p) {
            if (String(p.sku).toUpperCase() === q) { agregar(p); qInput.select(); }
        });
    });

    // ---------- confirmacion ----------
    function bloquear(v) { ocupado = v; renderCarrito(); }

    function exito(d, textoTitulo) {
        mostrar('ok', [textoTitulo, 'Folio: ' + d.folio, 'Total: ' + formato(aCentavos(d.total))]);
        carrito = [];
        token = nuevoToken();      // la siguiente venta es un intento nuevo
        bloqueado = false;
        btnVerificar.hidden = true;
        qInput.value = '';
        lista.textContent = '';
        resultados = [];
        renderCarrito();
        qInput.focus();
    }
    function resultadoIncierto(mensajes) {
        bloqueado = true;          // no se permite cambiar el carrito hasta saber que paso
        btnVerificar.hidden = false;
        mostrar('error', mensajes);
        renderCarrito();
    }
    function sinRespuesta() {
        resultadoIncierto([
            'La venta NO está confirmada: no se recibió respuesta del servidor.',
            'No entregues la mercancía ni repitas el cobro todavía. Pulsa «Verificar estado» para saber si el servidor la registró.'
        ]);
    }
    function aplicarRefresco(lis) {
        (lis || []).forEach(function (r) {
            for (var i = carrito.length - 1; i >= 0; i--) {
                if (carrito[i].id === r.id) {
                    carrito[i].precio = r.precio;
                    carrito[i].existencia = r.existencia;
                    if (r.existencia < 1) { carrito.splice(i, 1); }
                    else if (carrito[i].cantidad > r.existencia) { carrito[i].cantidad = r.existencia; }
                }
            }
        });
        renderCarrito();
    }

    function confirmar() {
        if (ocupado || carrito.length === 0) { return; }
        bloquear(true);
        mostrar('aviso', ['Enviando la venta… espera la respuesta del servidor.']);

        var ctrl = new AbortController();
        var t = setTimeout(function () { ctrl.abort(); }, ESPERA_MS);
        var cuerpoJson = JSON.stringify({
            token: token,
            items: carrito.map(function (it) {
                return { producto_id: it.id, cantidad: it.cantidad, precio: it.precio };
            })
        });

        fetch(URL_CONFIRMAR, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': CSRF },
            body: cuerpoJson,
            signal: ctrl.signal
        })
        .then(function (r) {
            return r.json().then(
                function (d) { return { status: r.status, datos: d }; },
                function () { return { status: r.status, datos: null }; }
            );
        })
        .then(function (res) {
            clearTimeout(t);
            bloquear(false);
            procesar(res);
        })
        .catch(function () {
            clearTimeout(t);
            bloquear(false);
            sinRespuesta();
        });
    }

    function procesar(res) {
        var d = res.datos;
        if (d && d.ok === true) {
            exito(d, d.duplicada ? 'Esta venta ya estaba registrada (no se duplicó).' : 'Venta registrada correctamente.');
            return;
        }
        if (res.status >= 500 || d === null) {
            resultadoIncierto([
                'El servidor respondió con un error (código ' + res.status + '). La venta NO está confirmada.',
                'Pulsa «Verificar estado» antes de repetirla.'
            ]);
            return;
        }
        // Rechazo definitivo del servidor (422/401/403...): no se registro nada.
        var errores = (d.errores && d.errores.length) ? d.errores.slice() : ['La venta fue rechazada.'];
        if (res.status === 401 || res.status === 403) {
            errores.unshift('La venta NO se registró.');
            mostrar('error', errores);
            return;
        }
        errores.unshift('La venta NO se registró. Inventario sin cambios.');
        aplicarRefresco(d.refrescar);
        mostrar('error', errores);
    }

    function verificar() {
        if (ocupado) { return; }
        bloquear(true);
        mostrar('aviso', ['Consultando al servidor…']);
        fetch(URL_ESTADO + '&token=' + encodeURIComponent(token), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                bloquear(false);
                if (d && d.ok && d.existe) {
                    exito(d, 'El servidor SÍ registró esta venta.');
                } else if (d && d.ok) {
                    mostrar('aviso', [
                        'El servidor NO tiene registrada esta venta.',
                        'Puedes pulsar «Confirmar venta» de nuevo: es seguro, no se duplicará.'
                    ]);
                } else {
                    mostrar('error', ['No se pudo verificar. Inicia sesión de nuevo si tu sesión expiró.']);
                }
            })
            .catch(function () {
                bloquear(false);
                mostrar('error', ['No se pudo consultar al servidor. Revisa la conexión y vuelve a pulsar «Verificar estado».']);
            });
    }

    function vaciar() {
        if (ocupado || carrito.length === 0) { return; }
        var msg = bloqueado
            ? 'La última venta quedó en estado incierto. Si no verificaste, podría estar registrada. ¿Descartar el carrito de todos modos?'
            : '¿Vaciar el carrito?';
        if (!window.confirm(msg)) { return; }
        carrito = [];
        token = nuevoToken();
        bloqueado = false;
        btnVerificar.hidden = true;
        ocultarEstado();
        renderCarrito();
    }

    btnConfirmar.addEventListener('click', confirmar);
    btnVerificar.addEventListener('click', verificar);
    btnVaciar.addEventListener('click', vaciar);
    window.addEventListener('beforeunload', function (ev) {
        if (carrito.length > 0) { ev.preventDefault(); ev.returnValue = ''; }
    });

    renderCarrito();
})();
