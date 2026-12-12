<?php
/*
 * BEL INTIMMA: los datos que usa js/app.js (window.TIENDA y window.PRODUCTOS).
 * Reemplaza al js/datos.js que se generaba en Netlify: se arma en el momento
 * con lo que está cargado en el panel, así un cambio se ve enseguida.
 */
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/tienda.php';

header('Content-Type: application/javascript; charset=utf-8');
header('X-Content-Type-Options: nosniff');
// que el navegador pregunte siempre si hay algo nuevo (un precio cambiado se ve enseguida)
header('Cache-Control: no-cache');

try {
    $datos = datos_publicos();
} catch (Throwable $ex) {
    error_log('BEL INTIMMA, datos de la tienda: ' . $ex->getMessage());
    http_response_code(503);
    header('Cache-Control: no-store');
    echo "/* La base de datos no respondió. */\n";
    exit;
}

$formato = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
$js = "/* Lo arma datos.php con lo que está cargado en el panel (/admin/). */\n"
    . 'window.TIENDA = ' . json_encode($datos['tienda'], $formato) . ";\n"
    . 'window.PRODUCTOS = ' . json_encode($datos['productos'], $formato) . ";\n";

$etag = '"' . md5($js) . '"';
header('ETag: ' . $etag);
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}
echo $js;
