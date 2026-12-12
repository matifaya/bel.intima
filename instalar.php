<?php
/*
 * BEL INTIMMA: instalación. Se usa una sola vez.
 * Crea las tablas en la base de datos, carga las categorías (y si querés los productos de muestra)
 * y crea el usuario del panel. Cuando termina intenta borrarse solo; si no puede, borralo vos.
 */
require __DIR__ . '/includes/inicio.php';
require __DIR__ . '/includes/tienda.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

function explicar_error_conexion(PDOException $ex): string
{
    $codigo = preg_match('/\[(\d{4})\]/', $ex->getMessage(), $m) ? (int) $m[1] : (int) $ex->getCode();
    switch ($codigo) {
        case 1045:
            return 'El usuario o la contraseña de la base de datos no son correctos. Revisá db_usuario y db_clave en includes/config.php.';
        case 1044:
            return 'El usuario de la base de datos no tiene permiso sobre esa base. En el hosting (cPanel > Bases de datos MySQL) agregá el usuario a la base con todos los privilegios.';
        case 1049:
            return 'La base de datos "' . config('db_nombre') . '" no existe. Creala en tu hosting o revisá db_nombre en includes/config.php.';
        case 2002:
        case 2003:
        case 2005:
            return 'No se encuentra el servidor de la base de datos. Revisá db_host (casi siempre es "localhost") y db_puerto en includes/config.php.';
    }
    return 'No se pudo conectar a la base de datos (error ' . $codigo . '). Revisá los datos en includes/config.php.';
}

function ya_instalada(PDO $pdo): bool
{
    if (!$pdo->query("SHOW TABLES LIKE 'usuarios'")->fetchColumn()) {
        return false;
    }
    return (int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0;
}

function crear_tablas(PDO $pdo): void
{
    $sql = (string) file_get_contents(__DIR__ . '/includes/esquema.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (explode(';', (string) $sql) as $sentencia) {
        if (trim($sentencia) !== '') {
            $pdo->exec($sentencia);
        }
    }
}

/** Carga los datos de includes/datos-iniciales.json (lo que antes era productos.json). */
function cargar_datos(PDO $pdo, bool $conProductos, string $whatsapp): int
{
    $datos = json_decode((string) file_get_contents(__DIR__ . '/includes/datos-iniciales.json'), true);
    if (!is_array($datos)) {
        throw new RuntimeException('No se pudo leer includes/datos-iniciales.json.');
    }
    $tienda = $datos['tienda'] ?? [];
    $pdo->beginTransaction();

    $existe = $pdo->prepare('SELECT COUNT(*) FROM ajustes WHERE clave = ?');
    $ajuste = $pdo->prepare('INSERT INTO ajustes (clave, valor) VALUES (?, ?)');
    $valores = [
        'nombre'    => (string) ($tienda['nombre'] ?? 'BEL INTIMMA'),
        'whatsapp'  => $whatsapp,
        'instagram' => (string) ($tienda['instagram'] ?? ''),
        'tiktok'    => (string) ($tienda['tiktok'] ?? ''),
    ];
    foreach ($valores as $clave => $valor) {
        $existe->execute([$clave]);
        if ((int) $existe->fetchColumn() === 0) {
            $ajuste->execute([$clave, $valor]);
        }
    }

    $categoria = $pdo->prepare('INSERT IGNORE INTO categorias (id, nombre, orden) VALUES (?, ?, ?)');
    foreach (($datos['categorias'] ?? []) as $i => $c) {
        $categoria->execute([(string) $c['id'], (string) $c['nombre'], $i]);
    }

    $cargados = 0;
    $hayProductos = (int) $pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn() > 0;
    if ($conProductos && !$hayProductos) {
        $producto = $pdo->prepare('INSERT INTO productos (codigo, nombre, categoria_id, precio, talles, colores, etiqueta, sin_stock, visible, alt, orden)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)');
        $foto = $pdo->prepare('INSERT INTO producto_fotos (producto_id, ruta, orden) VALUES (?, ?, ?)');
        foreach (($datos['productos'] ?? []) as $i => $p) {
            $producto->execute([
                (string) $p['id'],
                (string) $p['nombre'],
                (string) $p['categoria'],
                (int) $p['precio'],
                json_texto(array_values($p['talles'] ?? [])),
                json_texto(array_values($p['colores'] ?? [])),
                (string) ($p['etiqueta'] ?? ''),
                !empty($p['sinStock']) ? 1 : 0,
                (string) ($p['alt'] ?? ''),
                $i,
            ]);
            $productoId = (int) $pdo->lastInsertId();
            foreach (($p['fotos'] ?? []) as $j => $ruta) {
                $foto->execute([$productoId, (string) $ruta, $j]);
            }
            $cargados++;
        }
    }
    $pdo->commit();
    return $cargados;
}

// ---------------------------------------------------------------------------

$estado = 'formulario';   // formulario | listo | ya-instalada | error
$mensaje = '';
$errores = [];
$usuario = 'admin';
$whatsapp = '';
$muestra = true;
$cargados = 0;
$seBorro = false;
$pdo = null;

$carpetaFotos = __DIR__ . '/img/productos';
$requisitos = [
    ['PHP 7.4 o más nuevo (tenés ' . PHP_VERSION . ')', PHP_VERSION_ID >= 70400, true],
    ['Extensión pdo_mysql', extension_loaded('pdo_mysql'), true],
    ['Extensión GD, para achicar las fotos', extension_loaded('gd'), false],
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
    if ($whatsapp !== '' && (strlen($whatsapp) < 10 || strlen($whatsapp) > 15)) {
        $errores['whatsapp'] = 'El número tiene que tener entre 10 y 15 números, ej. 5491123456789. Podés dejarlo vacío y cargarlo después.';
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
<title>Instalación · BEL INTIMMA</title>
<link rel="icon" href="favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=EB+Garamond:wght@400..600&family=Jost:wght@400..600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="admin/admin.css?v=1">
</head>
<body>
<header class="barra">
  <div class="barra__fila"><span class="marca"><span class="marca__texto">bel.intimma</span><span class="marca__panel">instalación</span></span></div>
</header>
<main class="contenido contenido--angosto">

<?php if ($estado === 'listo'): ?>
  <h1>¡Listo! La tienda ya funciona con la base de datos</h1>
  <div class="tarjeta">
    <p>Se crearon las tablas<?= $cargados ? ', se cargaron ' . $cargados . ' productos de muestra' : '' ?> y tu usuario <strong><?= e($usuario) ?></strong>.</p>
    <?php if ($seBorro): ?>
      <p class="aviso aviso--ok">Por seguridad, este instalador se borró solo del servidor.</p>
    <?php else: ?>
      <p class="aviso aviso--error"><strong>Importante:</strong> borrá el archivo <code>instalar.php</code> del servidor. Ya no hace falta.</p>
    <?php endif; ?>
    <div class="acciones-form">
      <a class="btn btn--primario" href="admin/">Entrar al panel</a>
      <a class="btn" href="./">Ver la tienda</a>
    </div>
  </div>

<?php elseif ($estado === 'ya-instalada'): ?>
  <h1>La tienda ya está instalada</h1>
  <div class="tarjeta">
    <p>Ya hay un usuario creado, así que este instalador no hace nada más. Borrá <code>instalar.php</code> del servidor.</p>
    <div class="acciones-form"><a class="btn btn--primario" href="admin/">Ir al panel</a></div>
  </div>

<?php else: ?>
  <h1>Instalar la tienda</h1>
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
        <p class="ayuda" id="ayuda-db">La misma que pusiste en <code>includes/config.php</code>. Así nadie más puede instalar la tienda antes que vos.</p>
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
        <label for="whatsapp">Número de WhatsApp para los pedidos <span class="opcional">(lo podés cargar después)</span></label>
        <input id="whatsapp" name="whatsapp" inputmode="tel" value="<?= e($whatsapp) ?>" placeholder="5491123456789" aria-describedby="ayuda-wa"<?= isset($errores['whatsapp']) ? ' aria-invalid="true"' : '' ?>>
        <p class="ayuda" id="ayuda-wa">549 + código de área sin el 0 + número sin el 15.</p>
        <?= error_debajo($errores, 'whatsapp') ?>
      </div>
      <label class="interruptor">
        <input type="checkbox" name="muestra" value="1"<?= $muestra ? ' checked' : '' ?>>
        <span><strong>Cargar los productos de muestra</strong><small>Los 8 productos que tenía la página. Después los editás o los borrás desde el panel.</small></span>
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
