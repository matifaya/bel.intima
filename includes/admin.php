<?php
/*
 * BEL INTIMMA: sesión, seguridad y diseño común del panel de administración.
 */

require_once __DIR__ . '/inicio.php';
require_once __DIR__ . '/tienda.php';

// la sesión dura mientras el panel esté abierto (admin.js la mantiene viva) y hasta 8 horas sin uso
ini_set('session.gc_maxlifetime', (string) (8 * 3600));
ini_set('session.use_strict_mode', '1');
session_name('belintimma_admin');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => es_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
// solo archivos propios; blob: para ver las fotos elegidas antes de subirlas
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' blob: data:; "
    . "font-src 'self'; connect-src 'self'; media-src 'none'; object-src 'none'; frame-src 'none'; base-uri 'none'; "
    . "form-action 'self'; frame-ancestors 'none'");

const MAX_INTENTOS = 5;          // intentos fallidos de entrar...
const MINUTOS_BLOQUEO = 15;      // ...en estos minutos, desde la misma conexión

function usuario_actual(): ?array
{
    static $usuario = false;
    if ($usuario === false) {
        $usuario = null;
        if (!empty($_SESSION['usuario_id'])) {
            $c = db()->prepare('SELECT id, usuario, clave_hash FROM usuarios WHERE id = ?');
            $c->execute([(int) $_SESSION['usuario_id']]);
            $usuario = $c->fetch() ?: null;
        }
    }
    return $usuario;
}

/** Si no entró, la manda al login. */
function exigir_login(): array
{
    $u = usuario_actual();
    if (!$u) {
        redirigir('login.php');
    }
    return $u;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function campo_csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Corta si el formulario no vino de este panel (o la sesión venció). */
function verificar_csrf(): void
{
    $enviado = (string) ($_POST['csrf'] ?? '');
    if ($enviado === '' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $enviado)) {
        avisar('error', 'Pasó mucho tiempo y la sesión se renovó. Volvé a intentarlo.');
        redirigir(esta_pagina());
    }
}

/** La página actual del panel, ej. "producto.php?id=3" (siempre dentro de admin/). */
function esta_pagina(): string
{
    $pagina = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    $consulta = (string) ($_SERVER['QUERY_STRING'] ?? '');
    return $pagina . ($consulta !== '' ? '?' . $consulta : '');
}

/** Mensaje que se muestra en la próxima página ("Se guardó", etc.). */
function avisar(string $tipo, string $texto): void
{
    $_SESSION['avisos'][] = ['tipo' => $tipo, 'texto' => $texto];
}

function mostrar_avisos(): string
{
    $html = '';
    foreach ($_SESSION['avisos'] ?? [] as $a) {
        $rol = $a['tipo'] === 'error' ? 'alert' : 'status';
        $html .= '<p class="aviso aviso--' . e($a['tipo']) . '" role="' . $rol . '">' . e($a['texto']) . '</p>';
    }
    unset($_SESSION['avisos']);
    return $html;
}

/** Atributos para un campo con error (lo marca y lo une a su mensaje). */
function atributos_error(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? ' aria-invalid="true" aria-describedby="error-' . $campo . '"' : '';
}

/** El mensaje de error que va debajo de un campo. */
function mensaje_error(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? '<p class="error" id="error-' . $campo . '">' . e($errores[$campo]) . '</p>' : '';
}

function ip_cliente(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function login_bloqueado(): bool
{
    $desde = date('Y-m-d H:i:s', time() - MINUTOS_BLOQUEO * 60);
    $c = db()->prepare('SELECT COUNT(*) FROM intentos_login WHERE ip = ? AND momento > ?');
    $c->execute([ip_cliente(), $desde]);
    return (int) $c->fetchColumn() >= MAX_INTENTOS;
}

function anotar_intento_fallido(): void
{
    db()->prepare('INSERT INTO intentos_login (ip, momento) VALUES (?, ?)')->execute([ip_cliente(), date('Y-m-d H:i:s')]);
    // limpieza de intentos viejos
    db()->prepare('DELETE FROM intentos_login WHERE momento < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
}

function borrar_intentos(): void
{
    db()->prepare('DELETE FROM intentos_login WHERE ip = ?')->execute([ip_cliente()]);
}

/** Parte de arriba de cada página del panel. $seccion marca el link activo del menú. */
function cabecera_admin(string $titulo, string $seccion = ''): void
{
    $menu = [
        'productos'  => ['index.php', 'Productos'],
        'categorias' => ['categorias.php', 'Categorías'],
        'ajustes'    => ['ajustes.php', 'Datos de la tienda'],
        'talles'     => ['talles.php', 'Guía de talles'],
        'preguntas'  => ['preguntas.php', 'Preguntas'],
        'textos'     => ['textos.php', 'Textos de la página'],
    ];
    $u = usuario_actual();
    ?>
<!doctype html>
<html lang="es-AR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title><?= e($titulo) ?> · Panel Bel Intimma</title>
<link rel="icon" href="../img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="../css/fuentes.css">
<link rel="stylesheet" href="admin.css?v=2">
<script src="admin.js?v=2" defer></script>
</head>
<body<?= $u ? ' data-sesion' : '' ?>>
<a class="saltar" href="#contenido">Saltar al contenido</a>
<header class="barra">
  <div class="barra__fila">
    <a class="marca" href="<?= $u ? 'index.php' : '../' ?>"><span class="marca__texto">bel.intimma</span><span class="marca__panel">panel</span></a>
    <?php if ($u): ?>
    <nav class="menu" aria-label="Panel">
      <?php foreach ($menu as $clave => $item): ?>
        <a href="<?= $item[0] ?>"<?= $clave === $seccion ? ' aria-current="page"' : '' ?>><?= $item[1] ?></a>
      <?php endforeach; ?>
      <a href="../" target="_blank" rel="noopener">Ver la tienda<span class="sr"> (se abre en otra pestaña)</span> ↗</a>
    </nav>
    <form class="salir" method="post" action="salir.php"><?= campo_csrf() ?><button type="submit" class="link">Salir</button></form>
    <?php endif; ?>
  </div>
</header>
<main id="contenido" class="contenido">
<?= mostrar_avisos() ?>
    <?php
}

function pie_admin(): void
{
    ?>
</main>
</body>
</html>
    <?php
}

/* ---------- listas que se editan (avisos, entregas, colores, preguntas...) ---------- */

/**
 * Lo que llegó del formulario para una lista: $_POST['entregas'] = [7 => ['nombre' => ..], 2 => [..]]
 * -> lista en el orden en que estaban en la pantalla (admin.js puede haberlas movido).
 */
function lista_post(string $campo): array
{
    $valor = $_POST[$campo] ?? [];
    return is_array($valor) ? array_values($valor) : [];
}

/** Un texto de una fila de la lista, limpio. */
function dato_fila($fila, string $clave): string
{
    return is_array($fila) && isset($fila[$clave]) && is_scalar($fila[$clave]) ? limpiar_texto($fila[$clave]) : '';
}

/** Botones de cada fila: subir, bajar y quitar. Los muestra admin.js (sin JavaScript no hacen falta). */
function botones_fila(string $que): string
{
    return '<div class="item__botones" data-botones hidden>'
        . '<button type="button" class="icono" data-subir aria-label="Subir ' . e($que) . '">↑</button>'
        . '<button type="button" class="icono" data-bajar aria-label="Bajar ' . e($que) . '">↓</button>'
        . '<button type="button" class="icono icono--quitar" data-quitar aria-label="Quitar ' . e($que) . '">✕</button>'
        . '</div>';
}

/** El botón "Agregar ..." de una lista (lo muestra admin.js). */
function boton_agregar(string $texto): string
{
    return '<button type="button" class="btn btn--chico" data-agregar hidden>+ ' . e($texto) . '</button>';
}

/** Error si un texto es más largo que $max letras. */
function revisar_largo(array &$errores, string $campo, string $texto, int $max, string $que): void
{
    if (largo($texto) > $max) {
        $errores[$campo] = ucfirst($que) . ' es muy largo: hasta ' . $max . ' letras (tiene ' . largo($texto) . ').';
    }
}
