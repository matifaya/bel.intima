<?php
/*
 * BEL INTIMMA: la página de la tienda.
 *
 * Es la misma página que estaba en Netlify. El diseño está en includes/pagina.html,
 * css/styles.css y js/app.js; los textos, productos, fotos y datos de contacto
 * salen de la base de datos y se cambian desde el panel (admin/).
 */
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/tienda.php';

try {
    $pagina = renderizar_pagina();
} catch (Throwable $ex) {
    error_log('BEL INTIMMA, armar la página: ' . $ex->getMessage());
    http_response_code(503);
    header('Retry-After: 300');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $wa = preg_replace('/\D/', '', (string) (datos_iniciales()['tienda']['whatsapp'] ?? ''));
    } catch (Throwable $ex) {
        $wa = '';
    }
    ?>
<!doctype html>
<html lang="es-AR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Volvemos enseguida · Bel Intimma</title>
<link rel="icon" href="img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="css/fuentes.css">
<link rel="stylesheet" href="css/styles.css">
</head>
<body>
<main class="contenedor">
  <h1 class="titulo-seccion">Volvemos enseguida</h1>
  <p>La tienda no se puede mostrar en este momento. Probá de nuevo en unos minutos<?= $wa ? ' o escribinos por <a href="https://wa.me/' . e($wa) . '" rel="noopener noreferrer">WhatsApp</a>' : '' ?>.</p>
</main>
</body>
</html>
    <?php
    exit;
}

headers_pagina();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
echo $pagina;
