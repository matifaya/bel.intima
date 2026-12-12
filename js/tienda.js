/* BEL INTIMMA: catálogo, filtros, pedido (carrito) y visor de fotos.
   Los productos y los datos de la tienda los escribe index.php (desde la base de datos) en
   <script id="datos-tienda">. Se cargan desde el panel: no hace falta tocar este archivo. */
(function () {
  'use strict';

  var CLAVE = 'belintimma-pedido-v1';
  var datos = { tienda: {}, categorias: [], productos: [] };
  var filtro = { categoria: 'todas', talle: 'todos' };
  var pedido = leerPedido();

  var $ = function (sel, raiz) { return (raiz || document).querySelector(sel); };
  var $$ = function (sel, raiz) { return Array.prototype.slice.call((raiz || document).querySelectorAll(sel)); };
  var pesos = function (n) { return '$' + Math.round(n).toLocaleString('es-AR'); };
  var escapar = function (t) { return String(t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };

  /* ---------- carga (se llama al final, cuando todo lo de abajo ya está listo) ---------- */
  function cargar() {
    var json = null;
    try { json = JSON.parse(($('#datos-tienda') || {}).textContent || 'null'); } catch (e) { json = null; }
    if (!json || !json.productos) {
      $('[data-estado]').textContent = 'No pudimos cargar el catálogo. Probá recargar la página o escribinos por WhatsApp.';
      pintarPedido();
      return;
    }
    datos = json;
    armarFiltros();
    mostrarProductos();
    limpiarPedido();
    pintarPedido();
  }

  /* ---------- filtros ---------- */
  function armarFiltros() {
    var cats = [{ id: 'todas', nombre: 'Todo' }].concat(datos.categorias || []);
    var orden = ['85', '90', '95', '100', '105', '110', 'XS', 'S', 'M', 'L', 'XL', 'XXL'];
    var talles = [];
    datos.productos.forEach(function (p) { (p.talles || []).forEach(function (t) { if (talles.indexOf(t) < 0) talles.push(t); }); });
    talles.sort(function (a, b) { var ia = orden.indexOf(a), ib = orden.indexOf(b); return (ia < 0 ? 99 : ia) - (ib < 0 ? 99 : ib); });

    chips($('[data-filtro="categoria"]'), cats.map(function (c) { return { valor: c.id, texto: c.nombre }; }), 'categoria');
    chips($('[data-filtro="talle"]'), [{ valor: 'todos', texto: 'Todos' }].concat(talles.map(function (t) { return { valor: t, texto: t }; })), 'talle');

    // las tarjetas de categoría filtran el catálogo
    $$('[data-ir-categoria]').forEach(function (a) {
      a.addEventListener('click', function () { elegir('categoria', a.getAttribute('data-ir-categoria')); });
    });
  }

  function chips(caja, opciones, clave) {
    caja.innerHTML = opciones.map(function (o) {
      return '<button type="button" class="chip" data-valor="' + escapar(o.valor) + '" aria-pressed="' + (filtro[clave] === o.valor) + '">' + escapar(o.texto) + '</button>';
    }).join('');
    caja.addEventListener('click', function (e) {
      var b = e.target.closest('.chip'); if (b) elegir(clave, b.getAttribute('data-valor'));
    });
  }

  function elegir(clave, valor) {
    filtro[clave] = valor;
    $$('[data-filtro="' + clave + '"] .chip').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-valor') === valor)); });
    mostrarProductos();
  }

  /* ---------- catálogo ---------- */
  function mostrarProductos() {
    var caja = $('[data-productos]');
    var lista = datos.productos.filter(function (p) {
      return (filtro.categoria === 'todas' || p.categoria === filtro.categoria) &&
             (filtro.talle === 'todos' || (p.talles || []).indexOf(filtro.talle) >= 0);
    });
    $('[data-estado]').textContent = lista.length === 1 ? '1 producto' : lista.length + ' productos';
    if (!lista.length) {
      caja.innerHTML = '<p class="vacio-filtro">No hay productos con ese filtro. Probá con otro talle o categoría, o consultanos por WhatsApp.</p>';
      return;
    }
    caja.innerHTML = lista.map(tarjeta).join('');
  }

  function tarjeta(p) {
    var id = escapar(p.id);
    var fotos = p.fotos || [];
    var etiqueta = p.sinStock ? '<span class="etiqueta etiqueta--sinstock">Sin stock</span>'
      : (p.etiqueta ? '<span class="etiqueta etiqueta--nuevo">' + escapar(p.etiqueta) + '</span>' : '');
    var nFotos = fotos.length > 1 ? '<span class="prod__fotos-n">' + fotos.length + ' fotos</span>' : '';
    var colores = p.colores || [];
    var unColor = colores.length === 1;

    return '<article class="prod' + (p.sinStock ? ' is-agotado' : '') + '" data-id="' + id + '">' +
      '<button type="button" class="prod__foto" data-ver-fotos="' + id + '" aria-label="Ver fotos de ' + escapar(p.nombre) + '">' +
        (fotos[0] ? '<img src="' + escapar(fotos[0]) + '"' + srcset(fotos[0]) + ' alt="' + escapar(p.alt || p.nombre) + '" loading="lazy" decoding="async" width="480" height="600">' : '') +
        etiqueta + nFotos +
      '</button>' +
      '<p class="prod__nombre">' + escapar(p.nombre) + '</p>' +
      '<p class="prod__precio">' + pesos(p.precio) + '</p>' +
      '<form class="prod__form" data-form="' + id + '" novalidate>' +
        grupo('Talle', 'talle', id, p.talles || [], p.sinStock, false) +
        grupo('Color', 'color', id, colores, p.sinStock, unColor) +
        '<p class="prod__error" data-error hidden></p>' +
        '<div class="prod__acciones">' +
          (p.sinStock
            ? '<button class="btn btn--primary" type="button" disabled>Sin stock</button>'
            : '<button class="btn btn--primary" type="submit">Agregar al pedido</button>') +
        '</div>' +
      '</form>' +
    '</article>';
  }

  // en el celular, talle y color son listas desplegables (ocupan menos lugar); en la computadora, botones
  var celular = window.matchMedia('(max-width: 639px)');
  var anchoPrevio = celular.matches;
  celular.addEventListener && celular.addEventListener('change', function () {
    if (celular.matches !== anchoPrevio) { anchoPrevio = celular.matches; if (datos.productos.length) mostrarProductos(); }
  });

  // si la foto tiene una versión chica (nombre-500.jpg junto a nombre-960.jpg), el navegador elige la que necesita
  function srcset(f) {
    var m = /^(.*)-960(\.(?:jpe?g|webp|png))$/i.exec(f);
    if (!m) return '';
    return ' srcset="' + escapar(m[1] + '-500' + m[2]) + ' 500w, ' + escapar(f) + ' 960w" sizes="(max-width: 639px) 45vw, (max-width: 1023px) 30vw, 22vw"';
  }

  function grupo(titulo, nombre, id, valores, apagado, marcado) {
    if (!valores.length) return '';
    if (celular.matches) {
      var campo = nombre + '-' + id;
      return '<div class="selector"><label for="' + campo + '">' + titulo + '</label>' +
        '<select id="' + campo + '" name="' + nombre + '"' + (apagado ? ' disabled' : '') + '>' +
        (marcado ? '' : '<option value="">Elegí</option>') +
        valores.map(function (v) { return '<option>' + escapar(v) + '</option>'; }).join('') +
        '</select></div>';
    }
    return '<fieldset class="prod__opcion"><legend>' + titulo + '</legend><div class="opciones">' +
      valores.map(function (v) {
        return '<label class="opcion"><input type="radio" name="' + nombre + '" value="' + escapar(v) + '"' +
          (apagado ? ' disabled' : '') + (marcado ? ' checked' : '') + '><span>' + escapar(v) + '</span></label>';
      }).join('') + '</div></fieldset>';
  }

  // el valor elegido, sea botón o lista
  function valorDe(form, nombre) {
    var c = form.elements[nombre];
    if (!c) return '';
    return c.value || '';
  }

  // agregar al pedido
  document.addEventListener('submit', function (e) {
    var form = e.target.closest('[data-form]'); if (!form) return;
    e.preventDefault();
    var id = form.getAttribute('data-form');
    var p = buscar(id); if (!p || p.sinStock) return;
    var talle = valorDe(form, 'talle');
    var color = valorDe(form, 'color');
    var error = form.querySelector('[data-error]');
    var falta = [];
    if ((p.talles || []).length && !talle) falta.push('un talle');
    if ((p.colores || []).length && !color) falta.push('un color');
    if (falta.length) {
      error.textContent = 'Elegí ' + falta.join(' y ') + ' para agregarlo.';
      error.hidden = false;
      var primero = form.querySelector(!talle && (p.talles || []).length ? '[name="talle"]' : '[name="color"]');
      if (primero) primero.focus();
      return;
    }
    error.hidden = true;
    agregar(p, talle, color);
    var btn = form.querySelector('button[type="submit"]');
    btn.textContent = 'Agregado al pedido';
    btn.classList.add('is-ok');
    setTimeout(function () { btn.textContent = 'Agregar al pedido'; btn.classList.remove('is-ok'); }, 1600);
  });

  // el mensaje de error se va cuando elige
  document.addEventListener('change', function (e) {
    var form = e.target.closest('[data-form]'); if (form) { var err = form.querySelector('[data-error]'); if (err) err.hidden = true; }
  });

  function buscar(id) { for (var i = 0; i < datos.productos.length; i++) if (datos.productos[i].id === id) return datos.productos[i]; return null; }

  /* ---------- pedido ---------- */
  function leerPedido() { try { return JSON.parse(localStorage.getItem(CLAVE)) || []; } catch (e) { return []; } }
  function guardarPedido() { try { localStorage.setItem(CLAVE, JSON.stringify(pedido)); } catch (e) {} }
  // saca del pedido guardado lo que ya no está en el catálogo o quedó sin stock
  function limpiarPedido() {
    pedido = pedido.filter(function (it) { var p = buscar(it.id); return p && !p.sinStock; });
    guardarPedido();
  }

  function agregar(p, talle, color) {
    var it = pedido.filter(function (x) { return x.id === p.id && x.talle === talle && x.color === color; })[0];
    if (it) it.cantidad += 1;
    else pedido.push({ id: p.id, talle: talle, color: color, cantidad: 1 });
    guardarPedido();
    pintarPedido();
    $$('.carrito-btn').forEach(function (b) { b.classList.remove('is-pop'); void b.offsetWidth; b.classList.add('is-pop'); });
  }

  function total() {
    return pedido.reduce(function (s, it) { var p = buscar(it.id); return s + (p ? p.precio * it.cantidad : 0); }, 0);
  }

  function pintarPedido() {
    var n = pedido.reduce(function (s, it) { return s + it.cantidad; }, 0);
    $$('[data-contador]').forEach(function (c) { c.textContent = n; c.hidden = n === 0; });
    $$('.carrito-btn').forEach(function (b) { b.setAttribute('aria-label', 'Ver mi pedido, ' + n + (n === 1 ? ' producto' : ' productos')); });

    var lista = $('[data-lista]');
    lista.innerHTML = pedido.map(function (it, i) {
      var p = buscar(it.id); if (!p) return '';
      var detalle = [it.talle && 'Talle ' + it.talle, it.color].filter(Boolean).join(' · ');
      return '<li class="item">' +
        '<img src="' + escapar((p.fotos || [])[0] || '') + '" alt="" width="72" height="90" loading="lazy">' +
        '<div><p class="item__nombre">' + escapar(p.nombre) + '</p>' +
        '<p class="item__detalle">' + escapar(detalle) + ' · ' + pesos(p.precio) + '</p>' +
        '<div class="item__fila"><div class="cantidad">' +
          '<button type="button" data-menos="' + i + '" aria-label="Uno menos de ' + escapar(p.nombre) + '">−</button>' +
          '<output aria-live="polite">' + it.cantidad + '</output>' +
          '<button type="button" data-mas="' + i + '" aria-label="Uno más de ' + escapar(p.nombre) + '">+</button>' +
        '</div><button type="button" class="link item__quitar pedido__vaciar" data-quitar="' + i + '">Quitar</button></div></div>' +
      '</li>';
    }).join('');
    $('[data-vacio]').hidden = pedido.length > 0;
    $('[data-pie]').hidden = pedido.length === 0;
    $('[data-total]').textContent = pesos(total());
    $('[data-enviar]').href = enlaceWhatsApp();
  }

  function enlaceWhatsApp() {
    var lineas = ['Hola ' + ((datos.tienda && datos.tienda.nombre) || 'BEL INTIMMA') + ', quiero hacer este pedido:', ''];
    pedido.forEach(function (it) {
      var p = buscar(it.id); if (!p) return;
      var detalle = [it.talle && 'talle ' + it.talle, it.color && 'color ' + it.color].filter(Boolean).join(', ');
      lineas.push('• ' + it.cantidad + ' x ' + p.nombre + (detalle ? ' (' + detalle + ')' : '') + ': ' + pesos(p.precio * it.cantidad));
    });
    lineas.push('', 'Total: ' + pesos(total()), '', '¿Me confirman si hay stock? Gracias.');
    return 'https://wa.me/' + ((datos.tienda && datos.tienda.whatsapp) || '') + '?text=' + encodeURIComponent(lineas.join('\n'));
  }

  var dlgPedido = $('#pedido');
  $$('[data-abrir-pedido]').forEach(function (b) { b.addEventListener('click', function () { abrir(dlgPedido); }); });
  dlgPedido.addEventListener('click', function (e) {
    var t = e.target;
    if (t === dlgPedido || t.closest('[data-cerrar]')) return dlgPedido.close();
    var i;
    if ((i = t.closest('[data-mas]'))) { pedido[+i.getAttribute('data-mas')].cantidad++; }
    else if ((i = t.closest('[data-menos]'))) { var it = pedido[+i.getAttribute('data-menos')]; it.cantidad--; if (it.cantidad < 1) pedido.splice(+i.getAttribute('data-menos'), 1); }
    else if ((i = t.closest('[data-quitar]'))) { pedido.splice(+i.getAttribute('data-quitar'), 1); }
    else if (t.closest('[data-vaciar]')) { pedido = []; }
    else return;
    guardarPedido(); pintarPedido();
  });

  function abrir(d) { if (typeof d.showModal === 'function') d.showModal(); else d.setAttribute('open', ''); }

  /* ---------- visor de fotos ---------- */
  var visor = $('#visor'), vFotos = [], vI = 0, vAlt = '';
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ver-fotos]'); if (!b) return;
    var p = buscar(b.getAttribute('data-ver-fotos')); if (!p || !(p.fotos || []).length) return;
    vFotos = p.fotos; vI = 0; vAlt = p.alt || p.nombre;
    visor.setAttribute('aria-label', 'Fotos de ' + p.nombre);
    $('[data-visor-minis]').innerHTML = vFotos.length > 1 ? vFotos.map(function (f, i) {
      return '<button type="button" data-ir="' + i + '" aria-label="Foto ' + (i + 1) + ' de ' + vFotos.length + '"><img src="' + escapar(f) + '" alt=""></button>';
    }).join('') : '';
    $('.visor__nav').hidden = vFotos.length < 2;
    verFoto(0);
    abrir(visor);
  });
  function verFoto(i) {
    vI = (i + vFotos.length) % vFotos.length;
    var img = $('[data-visor-img]');
    img.src = vFotos[vI]; img.alt = vAlt + (vFotos.length > 1 ? ', foto ' + (vI + 1) + ' de ' + vFotos.length : '');
    $$('[data-visor-minis] button').forEach(function (b, k) { b.setAttribute('aria-current', String(k === vI)); });
  }
  visor.addEventListener('click', function (e) {
    var t = e.target, m;
    if (t === visor || t.closest('[data-cerrar]')) return visor.close();
    if (t.closest('[data-visor-prev]')) verFoto(vI - 1);
    else if (t.closest('[data-visor-next]')) verFoto(vI + 1);
    else if ((m = t.closest('[data-ir]'))) verFoto(+m.getAttribute('data-ir'));
  });
  visor.addEventListener('keydown', function (e) {
    if (vFotos.length < 2) return;
    if (e.key === 'ArrowLeft') verFoto(vI - 1);
    if (e.key === 'ArrowRight') verFoto(vI + 1);
  });

  cargar();
})();
