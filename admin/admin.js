/* BEL INTIMMA: ayudas del panel. Todo funciona igual sin este archivo; esto lo hace más cómodo. */
(function () {
  'use strict';

  var $ = function (sel, raiz) { return (raiz || document).querySelector(sel); };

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

  /* ---------- fotos: se achican en el celular antes de subir, y se ven antes de guardar ---------- */
  var MAX_LADO = 2000;      // px del lado más largo
  var CALIDAD = 0.86;
  var campoFotos = $('[data-fotos]');
  var previas = $('[data-previas]');
  var guardar = $('[data-guardar]');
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

  function achicar(archivo) {
    if (!/^image\//.test(archivo.type) || /gif|svg/.test(archivo.type)) return Promise.resolve(archivo);
    return cargarImagen(archivo).then(function (r) {
      var w = r.img.naturalWidth, h = r.img.naturalHeight;
      var escala = Math.min(1, MAX_LADO / Math.max(w, h));
      // si ya es chica, liviana y de un formato común, no se toca
      if (escala === 1 && archivo.size < 1500000 && /jpeg|png|webp/.test(archivo.type)) {
        URL.revokeObjectURL(r.url);
        return archivo;
      }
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
          if (!blob || (escala === 1 && blob.size >= archivo.size)) return ok(archivo);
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
    previas.innerHTML = '';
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
    guardar.textContent = si ? 'Preparando fotos…' : 'Guardar';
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
      if (e.persisted && guardar) { enviando = false; guardar.disabled = false; guardar.textContent = 'Guardar'; }
    });
  }

  /* ---------- la sesión no se cierra mientras el panel está abierto ---------- */
  if (document.body.hasAttribute('data-sesion')) {
    setInterval(function () {
      fetch('ping.php', { credentials: 'same-origin', cache: 'no-store' }).catch(function () {});
    }, 10 * 60 * 1000);
  }
})();
