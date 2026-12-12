<?php
/*
 * BEL INTIMMA: la página de la tienda.
 * Los productos, las categorías y los datos de contacto salen de la base de datos;
 * se cambian desde el panel (admin/). El resto del texto se edita acá.
 */
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/tienda.php';

try {
    $datos = datos_publicos();
} catch (Throwable $ex) {
    // si la base no responde, la página igual se ve (el catálogo avisa que no pudo cargar)
    error_log('BEL INTIMMA, cargar la tienda: ' . $ex->getMessage());
    $datos = null;
}

$tienda = $datos ? $datos['tienda'] : ['nombre' => 'BEL INTIMMA', 'whatsapp' => '', 'instagram' => '', 'tiktok' => ''];
$wa = 'https://wa.me/' . $tienda['whatsapp'];
$instagram = $tienda['instagram'];
$tiktok = $tienda['tiktok'];
$categorias = $datos ? $datos['categorias'] : [];
$desde = $datos ? precios_desde($datos) : [];
$base = url_base();
$jsonTienda = json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
?>
<!doctype html>
<html lang="es-AR" data-type="product" data-radius="round" data-buttons="arrow" data-motion>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>BEL INTIMMA: lencería y pijamas en Gral. San Martín</title>
<meta name="description" content="Conjuntos con y sin aro, pijamas, camisones y bombachas. Elegí del catálogo y mandá tu pedido por WhatsApp; retiro en Gral. San Martín o envío.">
<meta name="page-type" content="product">
<meta name="site-kind" content="other">
<meta name="theme-color" content="#fff7fa">
<meta property="og:type" content="website">
<meta property="og:locale" content="es_AR">
<meta property="og:site_name" content="BEL INTIMMA">
<meta property="og:title" content="BEL INTIMMA: lencería y pijamas en Gral. San Martín">
<meta property="og:description" content="Mirá el catálogo y hacé tu pedido por WhatsApp.">
<meta property="og:url" content="<?= e($base) ?>/">
<meta property="og:image" content="<?= e($base) ?>/share.jpg">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="favicon.svg" type="image/svg+xml">
<link rel="canonical" href="<?= e($base) ?>/">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=EB+Garamond:wght@400..700&family=Jost:wght@400..600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/system.css">
<link rel="stylesheet" href="assets/ui/cards.css">
<link rel="stylesheet" href="assets/motion/motion.css">
<link rel="stylesheet" href="assets/layout/layout.css">
<link rel="stylesheet" href="assets/icons/icon.css">
<style>
:root {
  --p-bg: #fff7fa; --p-surface: #fbe3ee; --p-ink: #2b2226; --p-muted: #6e5f66;
  --p-accent: #b93d76; --p-accent-ink: #ffffff; --p-action: #b93d76; --p-action-ink: #ffffff;
  --p-inv-bg: #2b2226; --p-inv-surface: #382e32; --p-inv-ink: #fff7fa; --p-inv-muted: #a89fa2;
  --p-inv-accent: #b93d76; --p-inv-accent-ink: #ffffff; --p-inv-action: #b93d76; --p-inv-action-ink: #ffffff;
  --font-display: "EB Garamond", Georgia, serif;
  --font-text: "Jost", system-ui, sans-serif;
  --display-weight: 400;
  --display-tracking: -0.012em;
  --display-tracking-xl: -0.018em;
  --ly-scale: 1.12;
}
</style>
<link rel="stylesheet" href="css/estilos.css">
<script>document.documentElement.classList.add('m-enter');setTimeout(()=>document.documentElement.classList.add('m-enter-done'),700)</script>
<script>document.documentElement.classList.add('mo-js');setTimeout(()=>document.documentElement.classList.add('mo-safe'),2500)</script>
<link rel="modulepreload" href="assets/moments/moments.js">
<link rel="modulepreload" href="assets/moments/lib.js">
<link rel="modulepreload" href="assets/moments/picture-develops/moment.js">
</head>
<body>
<!-- type: product (tienda online, sin local abierto al público)
     deal: hero photo, nav-split, close-photo, footer-dark, rhythm dark-band, buttons arrow, mark: el logo de la clienta
     palette: colores de la marca (rosa del logo #F9C6DE como superficie, rosa fuerte en botones, tinta gris oscura)
     type: garamond (EB Garamond / Jost)
     moments: picture-develops en #talles -->

<header class="nav nav--split">
  <div class="wrap nav__bar">
    <a class="skip-link" href="#top">Saltar al contenido</a>
    <a class="nav__logo marca" href="#top" aria-label="BEL INTIMMA, inicio">
      <img class="marca__logo" src="img/logo.png" alt="" width="44" height="44" onerror="this.remove()">
      <span class="marca__texto" aria-hidden="true">bel.intimma</span>
    </a>
    <nav class="nav__links" aria-label="Principal">
      <div class="nav__item"><a class="nav__link" href="#top">Inicio</a></div>
      <div class="nav__item"><a class="nav__link" href="#catalogo">Catálogo</a></div>
      <div class="nav__item"><a class="nav__link" href="#talles">Talles</a></div>
      <div class="nav__item"><a class="nav__link" href="#pagos">Pagos</a></div>
      <div class="nav__item"><a class="nav__link" href="#contacto">Contacto</a></div>
    </nav>
    <div class="nav__actions">
      <button class="carrito-btn" type="button" data-abrir-pedido aria-label="Ver mi pedido, 0 productos">
        <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M6 8h12l-1 12H7L6 8Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
        <span class="carrito-btn__n" data-contador hidden>0</span>
      </button>
      <a class="btn btn--primary" href="#catalogo">Ver catálogo</a>
    </div>
    <button class="carrito-btn carrito-btn--movil" type="button" data-abrir-pedido aria-label="Ver mi pedido, 0 productos">
      <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M6 8h12l-1 12H7L6 8Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
      <span class="carrito-btn__n" data-contador hidden>0</span>
    </button>
    <button class="nav__toggle" type="button" aria-expanded="false" aria-label="Menú">
      <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true"><path d="M2 5h14M2 13h14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
    </button>
  </div>
</header>

<main id="top">
  <section class="hero hero--photo" data-enter data-calm="left" aria-labelledby="hero-h">
    <img class="hero__bg" src="img/fotos/photo-f194578802-1280.jpg" srcset="img/fotos/photo-f194578802-500.jpg 500w, img/fotos/photo-f194578802-960.jpg 960w, img/fotos/photo-f194578802-1280.jpg 1280w" sizes="100vw" width="1280" height="1910" alt="Mujer con pijama rosa estampado y bata, tomando un café" style="--ly-pos: 50% 45%; --ly-pos-phone: 60% 50%" fetchpriority="high" decoding="async" data-phone-fill data-source="stand-in" data-subject="pijama">
    <div class="wrap"><div class="hero-text">
      <div class="hero__text">
        <p class="hero__kicker"><svg class="corazon" viewBox="0 0 16 14" aria-hidden="true"><path d="M8 13.2S1 9 1 4.6A3.6 3.6 0 0 1 8 3a3.6 3.6 0 0 1 7 1.6C15 9 8 13.2 8 13.2Z"/></svg>Gral. San Martín, Buenos Aires</p>
        <h1 id="hero-h">Lencería y pijamas para sentirte linda todos los días</h1>
        <p class="hero__lead">Conjuntos con y sin aro, pijamas, camisones y bombachas. Talles del 85 al 105 y de S a XL. Armás tu pedido acá, nos lo mandás por WhatsApp y lo retirás en San Martín o te lo enviamos.</p>
        <div class="btn-row"><a class="btn btn--primary" href="#catalogo">Ver catálogo<svg class="m-arrow" viewBox="0 0 12 12" aria-hidden="true"><path class="m-arrow__stem" d="M1 6h8"/><path class="m-arrow__head" d="M4.5 2.5 8 6l-3.5 3.5"/></svg></a><a class="btn btn--secondary" href="#talles">Ver guía de talles</a></div>
      </div>
    </div></div>
  </section>

  <section class="section" id="categorias" aria-labelledby="cat-h">
    <div class="wrap">
      <div class="section-head">
        <h2 id="cat-h">Conjuntos, pijamas y bombachas. <span class="muted">Elegí una categoría para ver sus modelos.</span></h2>
      </div>
      <div class="grid grid--top categorias">
        <ul class="rows span-6 cat-lista">
          <?php foreach ($categorias as $c): ?>
          <li><a class="cat-fila" href="#catalogo" data-ir-categoria="<?= e($c['id']) ?>"><span class="rows__name"><?= e($c['nombre']) ?></span><span class="rows__value"><?= e($desde[$c['id']] ?? '') ?></span></a></li>
          <?php endforeach; ?>
        </ul>
        <div class="cat-foto span-5 start-8"><img src="img/fotos/photo-f65848088-960.jpg" srcset="img/fotos/photo-f65848088-500.jpg 500w, img/fotos/photo-f65848088-960.jpg 960w" sizes="(max-width: 1023px) 100vw, 40vw" width="960" height="1440" alt="Top de encaje color crema visto de costado sobre un maniquí" loading="lazy" decoding="async" data-source="stand-in" data-subject="conjunto sin aro"></div>
      </div>
    </div>
  </section>

  <section class="section" id="catalogo" aria-labelledby="catalogo-h">
    <div class="wrap">
      <div class="section-head">
        <h2 id="catalogo-h">Catálogo de lencería y pijamas. <span class="muted">Precios en pesos; tocá una foto para verla en grande.</span></h2>
      </div>
      <div class="filtros" role="group" aria-label="Filtrar el catálogo">
        <div class="filtros__fila">
          <span class="filtros__titulo" id="f-cat">Categoría</span>
          <div class="chips" data-filtro="categoria" role="group" aria-labelledby="f-cat"></div>
        </div>
        <div class="filtros__fila">
          <span class="filtros__titulo" id="f-talle">Talle</span>
          <div class="chips" data-filtro="talle" role="group" aria-labelledby="f-talle"></div>
        </div>
      </div>
      <p class="catalogo__estado" role="status" data-estado></p>
      <div class="productos" data-productos>
        <noscript><p>Para ver el catálogo activá JavaScript en tu navegador, o escribinos por WhatsApp.</p></noscript>
      </div>
    </div>
  </section>

  <section class="section ground-inverse" id="pagos" aria-labelledby="pagos-h">
    <div class="wrap grid grid--top pagos">
      <div class="span-6 stack-6">
        <div class="section-head">
          <h2 id="pagos-h">Medios de pago y envíos. <span class="muted">Aceptamos todos los medios de pago.</span></h2>
        </div>
        <ul class="rows">
          <li><span class="rows__name">Transferencia bancaria</span><span class="rows__value">CBU o alias</span></li>
          <li><span class="rows__name">Efectivo</span><span class="rows__value">Al retirar</span></li>
          <li><span class="rows__name">Mercado Pago</span><span class="rows__value">Link de pago</span></li>
          <li><span class="rows__name">Tarjetas de débito y crédito</span><span class="rows__value">Por Mercado Pago</span></li>
        </ul>
        <ul class="rows">
          <li><span class="rows__name">Retiro en Gral. San Martín</span><span class="rows__value">Coordinamos por WhatsApp</span></li>
          <li><span class="rows__name">Envío en moto</span><span class="rows__value">San Martín y alrededores</span></li>
          <li><span class="rows__name">Envío por correo</span><span class="rows__value">A todo el país</span></li>
        </ul>
      </div>
      <div class="span-5 start-8 pagos__foto">
        <img src="img/fotos/photo-f65201373.jpg" srcset="img/fotos/photo-f65201373-500.jpg 500w, img/fotos/photo-f65201373-960.jpg 960w, img/fotos/photo-f65201373.jpg 1280w" sizes="(max-width: 1023px) 100vw, 80vw" width="1280" height="853" alt="Bombacha verde azulado con encaje en el frente" loading="lazy" decoding="async" data-source="stand-in" data-subject="bombacha">
      </div>
    </div>
  </section>

  <section class="section" id="talles" aria-labelledby="talles-h">
    <div class="wrap grid grid--top">
      <div class="span-7 stack-6">
        <div class="section-head">
          <h2 id="talles-h">Guía de talles. <span class="muted">Medidas en centímetros.</span></h2>
        </div>
        <div class="tabla-envoltorio">
          <table class="tabla">
            <caption>Corpiños y conjuntos</caption>
            <thead><tr><th scope="col">Talle</th><th scope="col">Bajo busto</th><th scope="col">Busto, copa B</th><th scope="col">Busto, copa C</th></tr></thead>
            <tbody>
              <tr><th scope="row">85</th><td>63 a 67</td><td>80 a 82</td><td>82 a 84</td></tr>
              <tr><th scope="row">90</th><td>68 a 72</td><td>85 a 87</td><td>87 a 89</td></tr>
              <tr><th scope="row">95</th><td>73 a 77</td><td>90 a 92</td><td>92 a 94</td></tr>
              <tr><th scope="row">100</th><td>78 a 82</td><td>95 a 97</td><td>97 a 99</td></tr>
              <tr><th scope="row">105</th><td>83 a 87</td><td>100 a 102</td><td>102 a 104</td></tr>
            </tbody>
          </table>
        </div>
        <div class="tabla-envoltorio">
          <table class="tabla">
            <caption>Bombachas y pijamas</caption>
            <thead><tr><th scope="col">Talle</th><th scope="col">Cintura</th><th scope="col">Cadera</th></tr></thead>
            <tbody>
              <tr><th scope="row">S</th><td>62 a 66</td><td>88 a 92</td></tr>
              <tr><th scope="row">M</th><td>67 a 71</td><td>93 a 97</td></tr>
              <tr><th scope="row">L</th><td>72 a 77</td><td>98 a 103</td></tr>
              <tr><th scope="row">XL</th><td>78 a 83</td><td>104 a 109</td></tr>
            </tbody>
          </table>
        </div>
        <div class="btn-row"><a class="btn btn--secondary" href="<?= e($wa) ?>" target="_blank" rel="noopener">Consultar mi talle por WhatsApp</a></div>
      </div>
      <figure class="develop span-5 start-8" data-moment="picture-develops"><img src="img/fotos/photo-f62458274-960.jpg" srcset="img/fotos/photo-f62458274-500.jpg 500w, img/fotos/photo-f62458274-960.jpg 960w" sizes="(max-width: 1023px) 100vw, 40vw" alt="Mujer de perfil con conjunto de encaje blanco, en blanco y negro" width="960" height="1440" loading="lazy" decoding="async" data-source="stand-in" data-subject="conjunto de encaje"></figure>
    </div>
  </section>
</main>

<footer class="footer closing footer--dark ground-inverse" id="contacto" aria-labelledby="close-h">
  <div class="wrap">
    <div class="closing__cta contacto">
      <div class="section-head">
        <h2 id="close-h">Pedidos por WhatsApp e Instagram</h2>
        <p class="t-lead">Escribinos para consultar talles, colores o el estado de tu pedido.</p>
      </div>
      <div class="redes">
        <a class="red red--wa" href="<?= e($wa) ?>" target="_blank" rel="noopener">
          <img src="assets/icons/whatsapp.svg" alt="" width="28" height="28"><span><strong>WhatsApp</strong><span class="red__sub">Mandanos tu pedido</span></span>
        </a>
        <?php if ($instagram !== ''): ?>
        <a class="red" href="<?= e($instagram) ?>" target="_blank" rel="noopener">
          <img src="assets/icons/instagram.svg" alt="" width="28" height="28"><span><strong>Instagram</strong><span class="red__sub"><?= e(usuario_red($instagram)) ?></span></span>
        </a>
        <?php endif; ?>
        <?php if ($tiktok !== ''): ?>
        <a class="red" href="<?= e($tiktok) ?>" target="_blank" rel="noopener">
          <img src="assets/icons/tiktok.svg" alt="" width="28" height="28"><span><strong>TikTok</strong><span class="red__sub"><?= e(usuario_red($tiktok)) ?></span></span>
        </a>
        <?php endif; ?>
      </div>
    </div>
    <div class="closing__links">
      <div class="grid">
        <div class="span-4 stack-4">
          <a class="nav__logo marca" href="#top" aria-label="BEL INTIMMA, volver al inicio"><span class="marca__texto" aria-hidden="true">bel.intimma</span></a>
          <p class="footer__lede">Lencería y pijamas. Gral. San Martín, Buenos Aires.</p>
        </div>
        <div class="span-2 start-7 footer__col"><h3>Tienda</h3><ul><li><a href="#catalogo">Catálogo</a></li><li><a href="#talles">Guía de talles</a></li><li><a href="#pagos">Medios de pago</a></li></ul></div>
        <div class="span-2 footer__col"><h3>Redes</h3><ul><?php if ($instagram !== ''): ?><li><a href="<?= e($instagram) ?>" target="_blank" rel="noopener">Instagram</a></li><?php endif; ?><?php if ($tiktok !== ''): ?><li><a href="<?= e($tiktok) ?>" target="_blank" rel="noopener">TikTok</a></li><?php endif; ?><li><a href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp</a></li></ul></div>
        <div class="span-2 footer__col"><h3>Ubicación</h3><ul><li>Gral. San Martín</li><li>Buenos Aires</li></ul></div>
      </div>
      <div class="footer__legal">
        <span>&copy; <?= date('Y') ?> <?= e($tienda['nombre']) ?></span>
        <a class="credits" href="creditos.php">Fotos de muestra vía Wikimedia Commons</a>
      </div>
    </div>
  </div>
  <!-- botón flotante de WhatsApp -->
  <a class="wa-flotante" href="<?= e($wa) ?>" target="_blank" rel="noopener" aria-label="Escribinos por WhatsApp"><img src="assets/icons/whatsapp.svg" alt="" width="30" height="30"></a>
</footer>


<!-- el pedido (carrito) -->
<dialog class="pedido" id="pedido" aria-labelledby="pedido-h">
  <div class="pedido__cabeza">
    <h2 id="pedido-h">Tu pedido</h2>
    <button class="icono-btn" type="button" data-cerrar aria-label="Cerrar el pedido"><svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path d="M3 3l10 10M13 3 3 13" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></button>
  </div>
  <ul class="pedido__lista" data-lista></ul>
  <p class="pedido__vacio" data-vacio>Todavía no agregaste nada. Elegí talle y color en el catálogo y tocá “Agregar al pedido”.</p>
  <div class="pedido__pie" data-pie hidden>
    <p class="pedido__total"><span>Total</span><strong data-total>$0</strong></p>
    <a class="btn btn--primary btn--wa" href="#" data-enviar target="_blank" rel="noopener">Enviar pedido por WhatsApp</a>
    <button class="link pedido__vaciar" type="button" data-vaciar>Vaciar el pedido</button>
    <p class="t-small muted">Te respondemos para confirmar stock, forma de pago y envío.</p>
  </div>
</dialog>

<!-- visor de fotos -->
<dialog class="visor" id="visor" aria-label="Fotos del producto">
  <button class="icono-btn visor__cerrar" type="button" data-cerrar aria-label="Cerrar las fotos"><svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path d="M3 3l10 10M13 3 3 13" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></button>
  <figure class="visor__foto"><img data-visor-img src="" alt=""></figure>
  <div class="visor__nav">
    <button class="icono-btn" type="button" data-visor-prev aria-label="Foto anterior"><svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path d="M10 3 5 8l5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
    <div class="visor__miniaturas" data-visor-minis></div>
    <button class="icono-btn" type="button" data-visor-next aria-label="Foto siguiente"><svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path d="m6 3 5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
  </div>
</dialog>

<!-- el catálogo: lo escribe PHP desde la base de datos y lo lee js/tienda.js -->
<script type="application/json" id="datos-tienda"><?= $jsonTienda ?></script>
<script type="module" src="assets/system.js"></script>
<script type="module" src="assets/motion/motion.js"></script>
<script type="module" src="assets/layout/layout.js"></script>
<script src="js/tienda.js?v=2" defer></script>
</body>
</html>
