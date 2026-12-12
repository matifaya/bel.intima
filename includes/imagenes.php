<?php
/*
 * BEL INTIMMA: fotos de productos subidas desde el panel.
 *
 * Cada foto se guarda en img/productos/ en dos tamaños: nombre-960.jpg (la que se ve)
 * y nombre-500.jpg (la que usa el celular). Si el servidor no tiene la extensión GD,
 * se guarda la foto tal como llegó.
 */

const CARPETA_FOTOS = 'img/productos';

/** Ordena $_FILES['campo'] (con varias fotos) como una lista. Saltea los campos vacíos. */
function fotos_subidas(string $campo): array
{
    if (empty($_FILES[$campo]) || !is_array($_FILES[$campo]['name'])) {
        return [];
    }
    $f = $_FILES[$campo];
    $lista = [];
    foreach ($f['name'] as $i => $nombre) {
        if ((int) $f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $lista[] = [
            'name'     => (string) $nombre,
            'tmp_name' => (string) $f['tmp_name'][$i],
            'error'    => (int) $f['error'][$i],
            'size'     => (int) $f['size'][$i],
        ];
    }
    return $lista;
}

function error_de_subida(int $codigo): string
{
    switch ($codigo) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'pesa más de lo que permite el servidor (' . ini_get('upload_max_filesize') . ').';
        case UPLOAD_ERR_PARTIAL:
            return 'no terminó de subirse. Probá de nuevo.';
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
            return 'el servidor no pudo guardarla (falta una carpeta temporal o permisos).';
        default:
            return 'no se pudo subir (error ' . $codigo . ').';
    }
}

/** ¿El POST llegó vacío porque las fotos superaron post_max_size? */
function post_demasiado_grande(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && empty($_POST) && empty($_FILES)
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

function puede_procesar(int $tipo): bool
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
        return false;
    }
    switch ($tipo) {
        case IMAGETYPE_JPEG: return function_exists('imagecreatefromjpeg');
        case IMAGETYPE_PNG:  return function_exists('imagecreatefrompng');
        case IMAGETYPE_WEBP: return function_exists('imagecreatefromwebp');
    }
    return false;
}

function abrir_imagen(string $archivo, int $tipo)
{
    switch ($tipo) {
        case IMAGETYPE_JPEG: return @imagecreatefromjpeg($archivo);
        case IMAGETYPE_PNG:  return @imagecreatefrompng($archivo);
        case IMAGETYPE_WEBP: return @imagecreatefromwebp($archivo);
    }
    return false;
}

function liberar_imagen($img): void
{
    // desde PHP 8 la memoria se libera sola (e imagedestroy quedó obsoleta)
    if (PHP_VERSION_ID < 80000 && $img) {
        imagedestroy($img);
    }
}

/** Gira las fotos de celular que vienen "acostadas" (dato EXIF de orientación). */
function enderezar($img, string $archivo, int $tipo)
{
    if ($tipo !== IMAGETYPE_JPEG || !function_exists('exif_read_data') || !function_exists('imagerotate')) {
        return $img;
    }
    $exif = @exif_read_data($archivo);
    $giro = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
    if ($giro === 0) {
        return $img;
    }
    $girada = imagerotate($img, $giro, 0);
    if (!$girada) {
        return $img;
    }
    liberar_imagen($img);
    return $girada;
}

/** Guarda una copia de $img de $ancho px (o menos, si la original es más chica) como JPG. */
function guardar_version($img, string $destino, int $ancho): void
{
    $w = imagesx($img);
    $h = imagesy($img);
    $nw = min($ancho, $w);
    $nh = max(1, (int) round($h * $nw / $w));
    $lienzo = imagecreatetruecolor($nw, $nh);
    // fondo blanco por si la foto es PNG con partes transparentes
    imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
    imagecopyresampled($lienzo, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imageinterlace($lienzo, true);
    $ok = imagejpeg($lienzo, $destino, 82);
    liberar_imagen($lienzo);
    if (!$ok) {
        throw new RuntimeException('el servidor no pudo guardarla. Revisá los permisos de la carpeta img/productos.');
    }
    @chmod($destino, 0644);
}

/**
 * Guarda una foto subida y devuelve su ruta, ej. "img/productos/conjunto-lila-a1b2c3-960.jpg".
 * Si algo falla, tira RuntimeException con el motivo (para mostrarle a la persona).
 */
function guardar_foto(array $archivo, string $prefijo): string
{
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException(error_de_subida($archivo['error']));
    }
    if (!is_uploaded_file($archivo['tmp_name'])) {
        throw new RuntimeException('no se pudo leer.');
    }
    $info = @getimagesize($archivo['tmp_name']);
    $extensiones = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($extensiones[$info[2]])) {
        throw new RuntimeException('no es una foto JPG, PNG o WEBP.');
    }
    $tipo = (int) $info[2];

    $carpeta = RAIZ . '/' . CARPETA_FOTOS;
    if (!is_dir($carpeta) && !@mkdir($carpeta, 0755, true)) {
        throw new RuntimeException('no existe la carpeta img/productos y no se pudo crear.');
    }
    if (!is_writable($carpeta)) {
        throw new RuntimeException('el servidor no puede escribir en la carpeta img/productos. Revisá sus permisos.');
    }

    $base = slug($prefijo, 50) . '-' . bin2hex(random_bytes(3));

    if (puede_procesar($tipo)) {
        if ($info[0] * $info[1] > 50000000) {
            throw new RuntimeException('es demasiado grande (más de 50 megapíxeles).');
        }
        // una foto de celular abierta ocupa bastante memoria
        $limite = ini_get('memory_limit');
        if ($limite !== '-1' && (int) $limite > 0 && (int) $limite < 256 && stripos((string) $limite, 'G') === false) {
            @ini_set('memory_limit', '256M');
        }
        $img = abrir_imagen($archivo['tmp_name'], $tipo);
        if ($img) {
            $img = enderezar($img, $archivo['tmp_name'], $tipo);
            try {
                guardar_version($img, "$carpeta/$base-960.jpg", 960);
                guardar_version($img, "$carpeta/$base-500.jpg", 500);
            } catch (RuntimeException $ex) {
                @unlink("$carpeta/$base-960.jpg");
                @unlink("$carpeta/$base-500.jpg");
                throw $ex;
            } finally {
                liberar_imagen($img);
            }
            return CARPETA_FOTOS . "/$base-960.jpg";
        }
    }

    // sin GD (o la foto no se pudo abrir): se guarda tal cual
    $nombre = $base . '.' . $extensiones[$tipo];
    if (!move_uploaded_file($archivo['tmp_name'], "$carpeta/$nombre")) {
        throw new RuntimeException('el servidor no pudo guardarla. Revisá los permisos de la carpeta img/productos.');
    }
    @chmod("$carpeta/$nombre", 0644);
    return CARPETA_FOTOS . '/' . $nombre;
}

/** Borra del disco una foto subida desde el panel (y su versión chica). Las fotos de muestra no se tocan. */
function borrar_archivo_foto(string $ruta): void
{
    if (strpos($ruta, CARPETA_FOTOS . '/') !== 0) {
        return;
    }
    $nombre = basename($ruta);
    if (!preg_match('/^[a-z0-9-]+\.(jpg|png|webp)$/', $nombre)) {
        return;
    }
    $carpeta = RAIZ . '/' . CARPETA_FOTOS;
    @unlink("$carpeta/$nombre");
    if (preg_match('/^(.+)-960\.jpg$/', $nombre, $m)) {
        @unlink("$carpeta/{$m[1]}-500.jpg");
    }
}
