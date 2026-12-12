<?php
/*
 * BEL INTIMMA: instalación. Se usa una sola vez.
 * Crea las tablas en la base de datos, carga lo que tenía la página en Netlify
 * (productos, categorías, datos de la tienda, guía de talles y preguntas)
 * y crea el usuario del panel. Cuando termina intenta borrarse solo; si no puede, borralo vos.
 */
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/tienda.php';
require __DIR__ . '/includes/instalacion.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self'; img-src 'self' data:; font-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

$estado = 'formulario';   // formulario | listo | ya-instalada | error
$mensaje = '';
$errores = [];
$usuario = 'admin';
$whatsapp = (string) (datos_iniciales()['tienda']['whatsapp'] ?? '');
$muestra = true;
$cargados = 0;
$seBorro = false;
$pdo = null;
$cantidadProductos = count(datos_iniciales()['productos']);

$carpetaFotos = __DIR__ . '/img/productos';
$requisitos = [
    ['PHP 7.4 o más nuevo (tenés ' . PHP_VERSION . ')', PHP_VERSION_ID >= 70400, true],
    ['Extensión pdo_mysql', extension_loaded('pdo_mysql'), true],
    ['Extensión GD, para achicar las fotos y borrarles la ubicación', extension_loaded('gd'), false],
    ['Permiso para guardar fotos en img/productos', is_dir($carpetaFotos) ? is_writable($carpetaFotos) : is_writable(__DIR__ . '/img'), false],
];

if (PHP_VERSION_ID < 70400 || !extension_loaded('pdo_mysql')) {
    $estado = 'error';
    $mensaje = 'Al servidor le falta algo de la lista de abajo. En cPanel se cambia en "Select PHP Version"; si no, pedíselo a tu hosting.';
} elseif (config('db_clave') === 'CAMBIAR-ESTA-CLAVE') {
    $estado = 'error';
    $mensaje = 'Primero completá los datos de la base de datos en includes/config.php (host, nombre, usuario y contraseña) y volvé a abrir esta página.';
} else {
    try {
        $pdo = db();
        if (ya_instalada($pdo)) {
            $estado = 'ya-instalada';
        }
    } catch (PDOException $ex) {
        $estado = 'error';
        $mensaje = explicar_error_conexion($ex);
    }
}

if ($estado === 'formulario' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = limpiar_texto($_POST['usuario'] ?? '');
    $clave = (string) ($_POST['clave'] ?? '');
    $repetir = (string) ($_POST['repetir'] ?? '');
    $whatsapp = preg_replace('/\D/', '', (string) ($_POST['whatsapp'] ?? ''));
    $muestra = !empty($_POST['muestra']);

    // prueba de que quien instala es quien configuró el servidor
    if (!hash_equals((string) config('db_clave'), (string) ($_POST['clave_db'] ?? ''))) {
        $errores['clave_db'] = 'No coincide con la contraseña de la base que pusiste en includes/config.php.';
    }
    if (!preg_match('/^[A-Za-z0-9._@-]{3,60}$/', $usuario)) {
        $errores['usuario'] = 'El usuario va de 3 a 60 caracteres, sin espacios (letras, números, punto o guion).';
    }
    if (strlen($clave) < 8) {
        $errores['clave'] = 'La contraseña tiene que tener al menos 8 caracteres.';
    } elseif ($clave !== $repetir) {
        $errores['repetir'] = 'Las dos contraseñas no son iguales.';
    }
    if (!whatsapp_valido($whatsapp)) {
        $errores['whatsapp'] = 'El número va así: 549 + código de área sin 0 + número sin 15. Ej: 5491123456789.';
    }

    if (!$errores) {
        try {
            crear_tablas($pdo);
            $cargados = cargar_datos($pdo, $muestra, $whatsapp);
            $pdo->prepare('INSERT INTO usuarios (usuario, clave_hash) VALUES (?, ?)')
                ->execute([$usuario, password_hash($clave, PASSWORD_DEFAULT)]);
            $estado = 'listo';
            $seBorro = @unlink(__FILE__);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $estado = 'error';
            $mensaje = 'No se pudo terminar la instalación: ' . $ex->getMessage();
        }
    }
}

function campo_con_error(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? ' aria-invalid="true" aria-describedby="error-' . $campo . '"' : '';
}
function error_debajo(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? '<p class="error" id="error-' . $campo . '">' . e($errores[$campo]) . '</p>' : '';
}
?>
<!doctype html>
<html lang="es-AR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Instalación · Bel Intimma</title>
<link rel="icon" href="img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="css/fuentes.css">
<link rel="stylesheet" href="admin/admin.css?v=2">
</head>
<body>
<header class="barra">
  <div class="barra__fila"><span class="marca"><span class="marca__texto">bel.intimma</span><span class="marca__panel">instalación</span></span></div>
</header>
<main class="contenido contenido--angosto">

<?php if ($estado === 'listo'): ?>
  <h1>¡Listo! La página ya funciona con la base de datos</h1>
  <div class="tarjeta">
    <p>Se crearon las tablas<?= $cargados ? ', se cargaron los ' . $cargados . ' productos que tenía la página' : '' ?> y tu usuario <strong><?= e($usuario) ?></strong>.</p>
    <?php if ($seBorro): ?>
      <p class="aviso aviso--ok">Por seguridad, este instalador se borró solo del servidor.</p>
    <?php else: ?>
      <p class="aviso aviso--error"><strong>Importante:</strong> borrá el archivo <code>instalar.php</code> del servidor. Ya no hace falta.</p>
    <?php endif; ?>
    <div class="acciones-form">
      <a class="btn btn--primario" href="admin/">Entrar al panel</a>
      <a class="btn" href="./">Ver la página</a>
    </div>
  </div>

<?php elseif ($estado === 'ya-instalada'): ?>
  <h1>La página ya está instalada</h1>
  <div class="tarjeta">
    <p>Ya hay un usuario creado, así que este instalador no hace nada más. Borrá <code>instalar.php</code> del servidor.</p>
    <div class="acciones-form"><a class="btn btn--primario" href="admin/">Ir al panel</a></div>
  </div>

<?php else: ?>
  <h1>Instalar la página</h1>
  <p class="intro">Esto crea las tablas en la base de datos y tu usuario para el panel. Se hace una sola vez.</p>

  <section class="tarjeta">
    <h2>Lo que necesita el servidor</h2>
    <ul class="requisitos">
      <?php foreach ($requisitos as $r): ?>
        <li class="<?= $r[1] ? 'si' : ($r[2] ? 'no' : 'falta') ?>">
          <span aria-hidden="true"><?= $r[1] ? '✓' : '✕' ?></span>
          <?= e($r[0]) ?><?= $r[1] ? '' : ($r[2] ? ': falta (es necesario)' : ': falta (sin esto las fotos se suben sin achicar)') ?>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <?php if ($estado === 'error'): ?>
    <p class="aviso aviso--error" role="alert"><?= e($mensaje) ?></p>
  <?php else: ?>
    <?php if ($errores): ?>
      <p class="aviso aviso--error" role="alert">Revisá los datos marcados.</p>
    <?php endif; ?>
    <form method="post" class="tarjeta formulario" novalidate>
      <div class="campo">
        <label for="clave_db">Contraseña de la base de datos</label>
        <input id="clave_db" name="clave_db" type="password" autocomplete="off" aria-describedby="ayuda-db<?= isset($errores['clave_db']) ? ' error-clave_db' : '' ?>"<?= isset($errores['clave_db']) ? ' aria-invalid="true"' : '' ?>>
        <p class="ayuda" id="ayuda-db">La misma que pusiste en <code>includes/config.php</code>. Así nadie más puede instalar la página antes que vos.</p>
        <?= error_debajo($errores, 'clave_db') ?>
      </div>
      <h2>Tu usuario para el panel</h2>
      <div class="campo">
        <label for="usuario">Usuario</label>
        <input id="usuario" name="usuario" autocomplete="username" autocapitalize="none" spellcheck="false" required value="<?= e($usuario) ?>"<?= campo_con_error($errores, 'usuario') ?>>
        <?= error_debajo($errores, 'usuario') ?>
      </div>
      <div class="campos-2">
        <div class="campo">
          <label for="clave">Contraseña</label>
          <input id="clave" name="clave" type="password" autocomplete="new-password" minlength="8" required<?= campo_con_error($errores, 'clave') ?>>
          <?= error_debajo($errores, 'clave') ?>
        </div>
        <div class="campo">
          <label for="repetir">Repetila</label>
          <input id="repetir" name="repetir" type="password" autocomplete="new-password" minlength="8" required<?= campo_con_error($errores, 'repetir') ?>>
          <?= error_debajo($errores, 'repetir') ?>
        </div>
      </div>
      <div class="campo">
        <label for="whatsapp">Número de WhatsApp para los pedidos</label>
        <input id="whatsapp" name="whatsapp" inputmode="tel" value="<?= e($whatsapp) ?>" placeholder="5491123456789" aria-describedby="ayuda-wa"<?= isset($errores['whatsapp']) ? ' aria-invalid="true"' : '' ?>>
        <p class="ayuda" id="ayuda-wa">549 + código de área sin el 0 + número sin el 15. Viene cargado el que tenía la página.</p>
        <?= error_debajo($errores, 'whatsapp') ?>
      </div>
      <label class="interruptor">
        <input type="checkbox" name="muestra" value="1"<?= $muestra ? ' checked' : '' ?>>
        <span><strong>Cargar los productos que tenía la página</strong><small>Los <?= $cantidadProductos ?> productos de la versión anterior, con sus fotos, precios y stock. Destildalo si los vas a cargar de cero.</small></span>
      </label>
      <div class="acciones-form">
        <button class="btn btn--primario" type="submit">Instalar</button>
      </div>
    </form>
  <?php endif; ?>
<?php endif; ?>

</main>
</body>
</html>
