<?php
/*
 * BEL INTIMMA: fotos de productos subidas desde el panel.
 *
 * Cada foto se guarda en img/productos/ achicada a 1600 px como máximo y sin metadatos
 * (ubicación GPS, celular, fecha): en WebP si el servidor puede, si no en JPG.
 * El panel además las achica en el celular antes de subirlas (admin/admin.js).
 * Si el servidor no tiene la extensión GD, se guarda la foto tal como llegó.
 */

const CARPETA_FOTOS = 'img/productos';
const LADO_MAXIMO = 1600;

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

/** ¿Se puede guardar en WebP (como las fotos que ya tenía la página)? */
function guarda_webp(): bool
{
    return function_exists('imagewebp') && (gd_info()['WebP Support'] ?? false);
}

/** Guarda $img achicada a LADO_MAXIMO (si es más grande), en WebP o JPG, sin metadatos. */
function guardar_achicada($img, string $destino, bool $webp): void
{
    $w = imagesx($img);
    $h = imagesy($img);
    $escala = min(1, LADO_MAXIMO / max($w, $h));
    $nw = max(1, (int) round($w * $escala));
    $nh = max(1, (int) round($h * $escala));
    $lienzo = imagecreatetruecolor($nw, $nh);
    // fondo blanco por si la foto es PNG con partes transparentes
    imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
    imagecopyresampled($lienzo, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    if ($webp) {
        $ok = imagewebp($lienzo, $destino, 82);
    } else {
        imageinterlace($lienzo, true);
        $ok = imagejpeg($lienzo, $destino, 84);
    }
    liberar_imagen($lienzo);
    if (!$ok) {
        throw new RuntimeException('el servidor no pudo guardarla. Revisá los permisos de la carpeta img/productos.');
    }
    @chmod($destino, 0644);
}

/**
 * Guarda una foto subida y devuelve su ruta, ej. "img/productos/conjunto-ambar-a1b2c3.webp".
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
            $webp = guarda_webp();
            $nombre = $base . ($webp ? '.webp' : '.jpg');
            try {
                guardar_achicada($img, "$carpeta/$nombre", $webp);
            } catch (RuntimeException $ex) {
                @unlink("$carpeta/$nombre");
                throw $ex;
            } finally {
                liberar_imagen($img);
            }
            return CARPETA_FOTOS . '/' . $nombre;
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

/** Borra del disco una foto de img/productos, si ningún producto la sigue usando. */
function borrar_archivo_foto(string $ruta): void
{
    if (strpos($ruta, CARPETA_FOTOS . '/') !== 0) {
        return;
    }
    $nombre = basename($ruta);
    if (!preg_match('/^[A-Za-z0-9_-]+\.(jpe?g|png|webp)$/', $nombre)) {
        return;
    }
    $c = db()->prepare('SELECT COUNT(*) FROM producto_fotos WHERE ruta = ?');
    $c->execute([$ruta]);
    if ((int) $c->fetchColumn() > 0) {
        return;
    }
    @unlink(RAIZ . '/' . CARPETA_FOTOS . '/' . $nombre);
}
