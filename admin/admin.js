/* BEL INTIMMA: ayudas del panel. Todo se puede guardar sin este archivo; esto lo hace más cómodo. */
(function () {
  'use strict';

  var $ = function (sel, raiz) { return (raiz || document).querySelector(sel); };
  var $$ = function (sel, raiz) { return Array.prototype.slice.call((raiz || document).querySelectorAll(sel)); };

  /* ---------- confirmar antes de borrar ---------- */
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute && e.target.getAttribute('data-confirmar');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  /* ---------- buscador de la lista de productos ---------- */
  var buscador = $('[data-buscador]');
  if (buscador) {
    var lista = $(buscador.getAttribute('data-buscador'));
    var nada = $('[data-sin-resultados]');
    var normal = function (t) { return String(t).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
    buscador.addEventListener('input', function () {
      var q = normal(buscador.value.trim());
      var visibles = 0;
      Array.prototype.forEach.call(lista.children, function (li) {
        var ok = !q || normal(li.getAttribute('data-buscar') || '').indexOf(q) >= 0;
        li.hidden = !ok;
        if (ok) visibles++;
      });
      if (nada) nada.hidden = visibles > 0;
    });
  }

  /* ---------- listas que se editan: agregar, subir, bajar y quitar filas ----------
     <div data-lista data-max="6" data-min="1">
       <ol data-items> <li data-item> ...campos... </li> <li data-item data-extra> (fila vacía para usar sin JS) </li> </ol>
       <template data-plantilla> <li data-item> ...campos con name="x[__n__][...]"... </li> </template>
       <button data-agregar>
     </div> */
  var contador = 1000;
  var ATRIBUTOS = ['name', 'id', 'for', 'aria-describedby', 'data-nombre'];

  // Lo que es de esta lista o de esta fila (y no de una lista que tenga adentro)
  function propios(raiz, sel, dueno, de) {
    return $$(sel, raiz).filter(function (el) { return el.closest(de) === dueno; });
  }
  function itemsDe(lista) { return propios(lista, '[data-items]', lista, '[data-lista]')[0]; }
  function agregarDe(lista) { return propios(lista, '[data-agregar]', lista, '[data-lista]')[0]; }
  function filasDe(lista) { var items = itemsDe(lista); return items ? $$(':scope > [data-item]', items) : []; }
  function botonesDe(fila) { return propios(fila, '[data-botones]', fila, '[data-item]'); }

  function avisarCambio(el) { el.dispatchEvent(new Event('change', { bubbles: true })); }

  function estado(lista) {
    var filas = filasDe(lista);
    var max = Number(lista.getAttribute('data-max')) || 99;
    var min = Number(lista.getAttribute('data-min')) || 0;
    filas.forEach(function (fila, i) {
      botonesDe(fila).forEach(function (caja) {
        var b = function (sel) { return caja.querySelector(sel); };
        if (b('[data-subir]')) b('[data-subir]').disabled = i === 0;
        if (b('[data-bajar]')) b('[data-bajar]').disabled = i === filas.length - 1;
        if (b('[data-quitar]')) b('[data-quitar]').disabled = filas.length <= min;
      });
    });
    var agregar = agregarDe(lista);
    if (agregar) agregar.disabled = filas.length >= max;
  }

  function prepararLista(lista) {
    var items = itemsDe(lista);
    if (!items) return;
    $$(':scope > [data-extra]', items).forEach(function (f) { f.remove(); });
    filasDe(lista).forEach(function (f) { botonesDe(f).forEach(function (b) { b.hidden = false; }); });
    var agregar = agregarDe(lista);
    if (agregar) {
      agregar.hidden = false;
      agregar.addEventListener('click', function () {
        var plantilla = propios(lista, 'template[data-plantilla]', lista, '[data-lista]')[0];
        if (!plantilla) return;
        var n = String(contador++);
        var nueva = plantilla.content.firstElementChild.cloneNode(true);
        [nueva].concat($$('*', nueva)).forEach(function (el) {
          ATRIBUTOS.forEach(function (a) {
            var v = el.getAttribute(a);
            if (v && v.indexOf('__n__') >= 0) el.setAttribute(a, v.split('__n__').join(n));
          });
        });
        botonesDe(nueva).forEach(function (b) { b.hidden = false; });
        itemsDe(lista).appendChild(nueva);
        $$('[data-lista]', nueva).forEach(prepararLista);
        estado(lista);
        actualizarChips();
        var primero = nueva.querySelector('input:not([type="checkbox"]):not([type="hidden"]), textarea, select');
        if (primero) primero.focus();
        avisarCambio(lista);
      });
    }
    estado(lista);
  }

  $$('[data-lista]').forEach(prepararLista);

  document.addEventListener('click', function (e) {
    var boton = e.target.closest && e.target.closest('[data-subir], [data-bajar], [data-quitar]');
    if (!boton) return;
    var fila = boton.closest('[data-item]');
    var lista = fila && fila.closest('[data-lista]');
    if (!lista) return;
    if (boton.hasAttribute('data-subir') && fila.previousElementSibling) {
      fila.parentNode.insertBefore(fila, fila.previousElementSibling);
    } else if (boton.hasAttribute('data-bajar') && fila.nextElementSibling) {
      fila.parentNode.insertBefore(fila.nextElementSibling, fila);
    } else if (boton.hasAttribute('data-quitar')) {
      var siguiente = fila.nextElementSibling || fila.previousElementSibling;
      fila.remove();
      var foco = siguiente && siguiente.querySelector('[data-quitar]');
      (foco || agregarDe(lista) || lista).focus();
    }
    if (document.body.contains(boton)) boton.focus();
    estado(lista);
    actualizarChips();
    avisarCambio(lista);
  });

  /* ---------- producto: los talles sin stock de cada color siguen a la lista de talles ---------- */
  function tallesActuales() {
    var vistos = [];
    $$('[data-talle-nombre]').forEach(function (input) {
      var t = input.value.replace(/\s+/g, ' ').trim();
      if (t && vistos.indexOf(t) < 0) vistos.push(t);
    });
    return vistos;
  }

  function actualizarChips() {
    var cajas = $$('[data-chips-talles]');
    if (!cajas.length) return;
    var talles = tallesActuales();
    cajas.forEach(function (caja) {
      var marcados = $$('input:checked', caja).map(function (i) { return i.value; });
      var nombre = caja.getAttribute('data-nombre');
      caja.textContent = '';
      talles.forEach(function (t) {
        var label = document.createElement('label');
        label.className = 'opcion';
        var input = document.createElement('input');
        input.type = 'checkbox';
        input.name = nombre;
        input.value = t;
        input.checked = marcados.indexOf(t) >= 0;
        var span = document.createElement('span');
        span.textContent = t;
        label.appendChild(input);
        label.appendChild(span);
        caja.appendChild(label);
      });
    });
  }

  document.addEventListener('input', function (e) {
    if (e.target.hasAttribute && e.target.hasAttribute('data-talle-nombre')) actualizarChips();
  });
  actualizarChips();

  /* ---------- fotos: se achican y pierden los datos de ubicación en el celular, antes de subir ---------- */
  var MAX_LADO = 1600;      // px del lado más largo (como el panel anterior)
  var CALIDAD = 0.86;
  var campoFotos = $('[data-fotos]');
  var previas = $('[data-previas]');
  var guardar = $('[data-guardar]');
  var textoGuardar = guardar ? guardar.textContent : 'Guardar';
  var urls = [];
  var tanda = 0;

  function cargarImagen(archivo) {
    return new Promise(function (ok, mal) {
      var url = URL.createObjectURL(archivo);
      var img = new Image();
      img.onload = function () { ok({ img: img, url: url }); };
      img.onerror = function () { URL.revokeObjectURL(url); mal(new Error('no se pudo leer')); };
      img.src = url;
    });
  }

  // Siempre se vuelve a dibujar: así la foto sale sin EXIF (ubicación GPS, celular, fecha)
  function achicar(archivo) {
    if (!/^image\//.test(archivo.type) || /gif|svg/.test(archivo.type)) return Promise.resolve(archivo);
    return cargarImagen(archivo).then(function (r) {
      var w = r.img.naturalWidth, h = r.img.naturalHeight;
      var escala = Math.min(1, MAX_LADO / Math.max(w, h));
      var lienzo = document.createElement('canvas');
      lienzo.width = Math.round(w * escala);
      lienzo.height = Math.round(h * escala);
      var ctx = lienzo.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, lienzo.width, lienzo.height);
      ctx.drawImage(r.img, 0, 0, lienzo.width, lienzo.height);
      URL.revokeObjectURL(r.url);
      return new Promise(function (ok) {
        lienzo.toBlob(function (blob) {
          if (!blob) return ok(archivo);
          try {
            ok(new File([blob], archivo.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() }));
          } catch (e) { ok(archivo); }
        }, 'image/jpeg', CALIDAD);
      });
    }).catch(function () { return archivo; });
  }

  function tamano(bytes) {
    return bytes >= 1048576 ? (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
  }

  function pintarPrevias(archivos, preparando) {
    if (!previas) return;
    urls.forEach(URL.revokeObjectURL);
    urls = [];
    previas.textContent = '';
    archivos.forEach(function (f, i) {
      var fig = document.createElement('figure');
      fig.className = 'previa';
      var img = document.createElement('img');
      img.alt = 'Foto nueva ' + (i + 1);
      img.onerror = function () { img.style.visibility = 'hidden'; };
      var url = URL.createObjectURL(f);
      urls.push(url);
      img.src = url;
      var pie = document.createElement('figcaption');
      pie.textContent = preparando ? 'Preparando…' : 'Nueva · ' + tamano(f.size);
      fig.appendChild(img);
      fig.appendChild(pie);
      previas.appendChild(fig);
    });
  }

  function bloquearGuardar(si) {
    if (!guardar) return;
    guardar.disabled = si;
    guardar.textContent = si ? 'Preparando fotos…' : textoGuardar;
  }

  if (campoFotos) {
    campoFotos.addEventListener('change', function () {
      var archivos = Array.prototype.slice.call(campoFotos.files || []);
      var puede = archivos.length && typeof DataTransfer !== 'undefined' && HTMLCanvasElement.prototype.toBlob;
      pintarPrevias(archivos, !!puede);
      if (!puede) return;
      var esta = ++tanda;
      bloquearGuardar(true);
      Promise.all(archivos.map(achicar)).then(function (listos) {
        if (esta !== tanda) return; // eligió otras fotos mientras tanto
        try {
          var dt = new DataTransfer();
          listos.forEach(function (f) { dt.items.add(f); });
          campoFotos.files = dt.files;
        } catch (e) { /* el navegador no deja cambiar los archivos: se suben como están */ }
        pintarPrevias(Array.prototype.slice.call(campoFotos.files || []), false);
        bloquearGuardar(false);
      });
    });
  }

  /* ---------- no perder lo cargado sin querer ---------- */
  var ficha = $('form[data-cambios]');
  if (ficha) {
    var cambiado = false, enviando = false;
    var marcar = function () { cambiado = true; };
    ficha.addEventListener('input', marcar);
    ficha.addEventListener('change', marcar);
    ficha.addEventListener('submit', function (e) {
      if (e.defaultPrevented) return;
      enviando = true;
      if (guardar) setTimeout(function () { guardar.disabled = true; guardar.textContent = 'Guardando…'; }, 0);
    });
    window.addEventListener('beforeunload', function (e) {
      if (cambiado && !enviando) { e.preventDefault(); e.returnValue = ''; }
    });
    // si vuelve con el botón "atrás" del navegador, el botón Guardar tiene que andar
    window.addEventListener('pageshow', function (e) {
      if (e.persisted && guardar) { enviando = false; guardar.disabled = false; guardar.textContent = textoGuardar; }
    });
  }

  /* ---------- la sesión no se cierra mientras el panel está abierto ---------- */
  if (document.body.hasAttribute('data-sesion')) {
    setInterval(function () {
      fetch('ping.php', { credentials: 'same-origin', cache: 'no-store' }).catch(function () {});
    }, 10 * 60 * 1000);
  }
})();
