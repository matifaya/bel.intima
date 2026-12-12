<?php
/*
 * BEL INTIMMA: lo que usan todas las páginas (configuración, base de datos y funciones chicas).
 * Funciona con PHP 7.4 o más nuevo.
 */

define('RAIZ', dirname(__DIR__));

if (!is_file(__DIR__ . '/config.php')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Falta includes/config.php: copiá includes/config.ejemplo.php con el nombre config.php y completá los datos de la base de datos.');
}
$GLOBALS['config_tienda'] = require __DIR__ . '/config.php';

function config(string $clave, $porDefecto = null)
{
    $c = $GLOBALS['config_tienda'];
    return array_key_exists($clave, $c) ? $c[$clave] : $porDefecto;
}

date_default_timezone_set((string) config('zona_horaria', 'America/Argentina/Buenos_Aires'));

if (config('mostrar_errores')) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

/** La conexión a MySQL / MariaDB (se abre una sola vez por pedido). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            config('db_host', 'localhost'),
            (int) config('db_puerto', 3306),
            config('db_nombre')
        );
        $pdo = new PDO($dsn, (string) config('db_usuario'), (string) config('db_clave'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

/** Escapa texto para mostrarlo en HTML. */
function e($texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Cantidad de letras (no de bytes) de un texto UTF-8. */
function largo(string $texto): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($texto, 'UTF-8');
    }
    return (int) preg_match_all('/./us', $texto);
}

/** Saca espacios de más: " hola   mundo " -> "hola mundo". */
function limpiar_texto($texto): string
{
    $t = preg_replace('/\s+/u', ' ', (string) $texto);
    return trim($t === null ? (string) $texto : $t);
}

/** "Conjunto lila con encaje" -> "conjunto-lila-con-encaje" */
function slug(string $texto, int $max = 60): string
{
    $mapa = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n', 'Ç' => 'c',
        'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u', 'â' => 'a', 'ê' => 'e', 'ô' => 'o',
    ];
    $t = strtolower(strtr($texto, $mapa));
    $t = preg_replace('/[^a-z0-9]+/', '-', $t);
    $t = trim(substr((string) $t, 0, $max), '-');
    return $t !== '' ? $t : 'item';
}

/** "85, 90 ,95" -> ["85", "90", "95"] (sin repetidos ni vacíos) */
function lista_desde_texto($texto, int $maxLargo = 40): array
{
    $salida = [];
    foreach (explode(',', (string) $texto) as $parte) {
        $parte = limpiar_texto($parte);
        if ($parte === '' || largo($parte) > $maxLargo) {
            continue;
        }
        if (!in_array($parte, $salida, true)) {
            $salida[] = $parte;
        }
    }
    return $salida;
}

/** Lee una lista guardada como JSON en la base. */
function lista_desde_json($texto): array
{
    $lista = json_decode((string) $texto, true);
    return is_array($lista) ? array_values(array_map('strval', $lista)) : [];
}

function json_texto($valor): string
{
    return (string) json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** 21900 -> "$21.900" */
function pesos($numero): string
{
    return '$' . number_format((float) $numero, 0, ',', '.');
}

function es_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443;
}

/**
 * La dirección de la página sin barra final, ej. "https://belintimma.com.ar" o ".../tienda".
 * Pensada para las páginas de la raíz (index.php, creditos.php).
 */
function url_base(): string
{
    $fija = rtrim((string) config('url_sitio', ''), '/');
    if ($fija !== '') {
        return $fija;
    }
    $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    // carpeta donde está la página (vacía si está en la raíz del dominio)
    $carpeta = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
    return (es_https() ? 'https' : 'http') . '://' . $host . $carpeta;
}

function redirigir(string $destino): void
{
    header('Location: ' . $destino, true, 303);
    exit;
}
