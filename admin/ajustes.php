<?php
require __DIR__ . '/../includes/admin.php';
$usuario = exigir_login();

$t = tienda();
$v = [
    'nombre'                 => $t['nombre'],
    'whatsapp'               => $t['whatsapp'],
    'instagram'              => $t['instagram'],
    'tiktok'                 => $t['tiktok'],
    'zona'                   => $t['zona'],
    'avisos'                 => $t['avisos'],
    'descuentoTransferencia' => (string) $t['descuentoTransferencia'],
    'mediosDePago'           => $t['mediosDePago'],
    'entregas'               => $t['entregas'],
];
$errTienda = [];
$errClave = [];

/** Una lista de textos del formulario (avisos, medios de pago), sin vacíos ni repetidos. */
function textos_post(string $campo, array &$errores, int $maxLargo, int $maxCantidad, string $que): array
{
    $salida = [];
    foreach (lista_post($campo) as $fila) {
        $texto = is_scalar($fila) ? limpiar_texto($fila) : '';
        if ($texto === '' || in_array($texto, $salida, true)) {
            continue;
        }
        revisar_largo($errores, $campo, $texto, $maxLargo, $que . ' «' . $texto . '»');
        $salida[] = $texto;
    }
    if (count($salida) > $maxCantidad) {
        $errores[$campo] = 'Hasta ' . $maxCantidad . '.';
    }
    return $salida;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string) ($_POST['accion'] ?? '');

    if ($accion === 'tienda') {
        $v['nombre'] = limpiar_texto($_POST['nombre'] ?? '');
        $v['whatsapp'] = preg_replace('/\D/', '', (string) ($_POST['whatsapp'] ?? ''));
        $v['instagram'] = trim((string) ($_POST['instagram'] ?? ''));
        $v['tiktok'] = trim((string) ($_POST['tiktok'] ?? ''));
        $v['zona'] = limpiar_texto($_POST['zona'] ?? '');
        $v['descuentoTransferencia'] = trim((string) ($_POST['descuentoTransferencia'] ?? ''));
        $v['avisos'] = textos_post('avisos', $errTienda, 90, 6, 'el aviso');
        $v['mediosDePago'] = textos_post('mediosDePago', $errTienda, 40, 10, 'el medio de pago');
        $v['entregas'] = [];
        foreach (lista_post('entregas') as $fila) {
            $e = ['nombre' => dato_fila($fila, 'nombre'), 'detalle' => dato_fila($fila, 'detalle'), 'pideDireccion' => !empty($fila['pideDireccion'])];
            if ($e['nombre'] === '' && $e['detalle'] === '') {
                continue;
            }
            if ($e['nombre'] === '') {
                $errTienda['entregas'] = 'Cada forma de entrega necesita un nombre (el detalle es opcional).';
            }
            revisar_largo($errTienda, 'entregas', $e['nombre'], 60, 'el nombre de la entrega «' . $e['nombre'] . '»');
            revisar_largo($errTienda, 'entregas', $e['detalle'], 120, 'el detalle de «' . $e['nombre'] . '»');
            $v['entregas'][] = $e;
        }

        if ($v['nombre'] === '') {
            $errTienda['nombre'] = 'Poné el nombre de la tienda.';
        } else {
            revisar_largo($errTienda, 'nombre', $v['nombre'], 40, 'el nombre');
        }
        if (!whatsapp_valido($v['whatsapp'])) {
            $errTienda['whatsapp'] = 'El número va así: 549 + código de área sin 0 + número sin 15. Ej: 11 1234-5678 → 5491112345678.';
        }
        $ig = usuario_de_red($v['instagram']);
        $tk = usuario_de_red($v['tiktok']);
        if ($ig === null) {
            $errTienda['instagram'] = 'Escribí solo el usuario de Instagram, sin @ ni link. Ej: bel.intimma';
        }
        if ($tk === null) {
            $errTienda['tiktok'] = 'Escribí solo el usuario de TikTok, sin @ ni link. Ej: bel.intimma';
        }
        revisar_largo($errTienda, 'zona', $v['zona'], 80, 'la zona');
        $descuento = $v['descuentoTransferencia'] === '' ? 0 : (int) $v['descuentoTransferencia'];
        if (!preg_match('/^\d{0,2}$/', $v['descuentoTransferencia']) || $descuento > 90) {
            $errTienda['descuentoTransferencia'] = 'Poné un número del 0 al 90 (0 para no mostrar descuento).';
        }
        if (!$v['mediosDePago'] && !isset($errTienda['mediosDePago'])) {
            $errTienda['mediosDePago'] = 'Cargá al menos un medio de pago.';
        }
        if (!$v['entregas'] && !isset($errTienda['entregas'])) {
            $errTienda['entregas'] = 'Cargá al menos una forma de entrega.';
        } elseif (count($v['entregas']) > 5) {
            $errTienda['entregas'] = 'Hasta 5 formas de entrega.';
        }

        if (!$errTienda) {
            $pdo = db();
            $pdo->beginTransaction();
            guardar_ajuste('nombre', $v['nombre']);
            guardar_ajuste('whatsapp', $v['whatsapp']);
            guardar_ajuste('instagram', (string) $ig);
            guardar_ajuste('tiktok', (string) $tk);
            guardar_ajuste('zona', $v['zona']);
            guardar_ajuste('avisos', $v['avisos']);
            guardar_ajuste('descuentoTransferencia', (string) $descuento);
            guardar_ajuste('mediosDePago', $v['mediosDePago']);
            guardar_ajuste('entregas', $v['entregas']);
            $pdo->commit();
            avisar('ok', 'Se guardaron los datos de la tienda.');
            redirigir('ajustes.php');
        }
    } elseif ($accion === 'clave') {
        $actual = (string) ($_POST['actual'] ?? '');
        $nueva = (string) ($_POST['nueva'] ?? '');
        $repetir = (string) ($_POST['repetir'] ?? '');
        if (!password_verify($actual, $usuario['clave_hash'])) {
            $errClave['actual'] = 'La contraseña actual no coincide.';
        }
        if (strlen($nueva) < 8) {
            $errClave['nueva'] = 'La contraseña nueva tiene que tener al menos 8 caracteres.';
        } elseif ($nueva !== $repetir) {
            $errClave['repetir'] = 'Las dos contraseñas nuevas no son iguales.';
        }
        if (!$errClave) {
            db()->prepare('UPDATE usuarios SET clave_hash = ? WHERE id = ?')
                ->execute([password_hash($nueva, PASSWORD_DEFAULT), $usuario['id']]);
            session_regenerate_id(true);
            avisar('ok', 'Se cambió la contraseña.');
            redirigir('ajustes.php');
        }
    }
}

function fila_texto(string $campo, string $i, string $valor, int $max, string $que, string $ejemplo, bool $extra = false): string
{
    return '<li class="item" data-item' . ($extra ? ' data-extra' : '') . '>'
        . '<div class="item__campos"><label class="sr" for="' . $campo . '-' . $i . '">' . e(ucfirst($que)) . '</label>'
        . '<input id="' . $campo . '-' . $i . '" name="' . $campo . '[' . $i . ']" value="' . e($valor) . '" maxlength="' . $max . '" placeholder="' . e($ejemplo) . '"></div>'
        . botones_fila($que) . '</li>';
}

function fila_entrega(string $i, array $e, bool $extra = false): string
{
    ob_start(); ?>
      <li class="item" data-item<?= $extra ? ' data-extra' : '' ?>>
        <div class="item__campos">
          <div class="campo">
            <label for="entrega-<?= $i ?>-nombre">Nombre</label>
            <input id="entrega-<?= $i ?>-nombre" name="entregas[<?= $i ?>][nombre]" value="<?= e($e['nombre']) ?>" maxlength="60" placeholder="Ej: Retiro en Gral. San Martín">
          </div>
          <div class="campo">
            <label for="entrega-<?= $i ?>-detalle">Detalle <span class="opcional">(opcional)</span></label>
            <input id="entrega-<?= $i ?>-detalle" name="entregas[<?= $i ?>][detalle]" value="<?= e($e['detalle']) ?>" maxlength="120" placeholder="Ej: Sin cargo. Coordinamos día y horario.">
          </div>
          <label class="casilla"><input type="checkbox" name="entregas[<?= $i ?>][pideDireccion]" value="1"<?= !empty($e['pideDireccion']) ? ' checked' : '' ?>> Pedirle localidad o barrio a la clienta</label>
        </div>
        <?= botones_fila('forma de entrega') ?>
      </li>
    <?php
    return (string) ob_get_clean();
}

/** Lista de textos editable (avisos o medios de pago). */
function lista_textos(string $campo, array $valores, int $max, int $maxLargo, string $que, string $ejemplo, string $agregar): string
{
    $html = '<ol class="items" data-items>';
    foreach ($valores as $i => $valor) {
        $html .= fila_texto($campo, (string) $i, (string) $valor, $maxLargo, $que, $ejemplo);
    }
    for ($x = 0; $x < 2; $x++) {
        $html .= fila_texto($campo, (string) (count($valores) + $x), '', $maxLargo, $que, $ejemplo, true);
    }
    $html .= '</ol><template data-plantilla>' . fila_texto($campo, '__n__', '', $maxLargo, $que, $ejemplo) . '</template>';
    return $html . boton_agregar($agregar);
}

cabecera_admin('Datos de la tienda', 'ajustes');
?>
<div class="titulo">
  <h1>Datos de la tienda</h1>
</div>

<?php if ($errTienda): ?>
  <div class="aviso aviso--error" role="alert">
    <p><strong>No se guardó. Revisá esto:</strong></p>
    <ul>
      <?php foreach ($errTienda as $campo => $mensaje): ?>
        <li><a href="#<?= e($campo) ?>"><?= e($mensaje) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" class="formulario" data-cambios novalidate>
  <?= campo_csrf() ?>
  <input type="hidden" name="accion" value="tienda">

  <section class="tarjeta">
    <h2>Contacto</h2>
    <div class="campo">
      <label for="nombre">Nombre de la tienda</label>
      <input id="nombre" name="nombre" maxlength="40" required value="<?= e($v['nombre']) ?>"<?= atributos_error($errTienda, 'nombre') ?>>
      <?= mensaje_error($errTienda, 'nombre') ?>
    </div>
    <div class="campo">
      <label for="whatsapp">Número de WhatsApp</label>
      <input id="whatsapp" name="whatsapp" inputmode="tel" autocomplete="off" required value="<?= e($v['whatsapp']) ?>" placeholder="5491112345678" aria-describedby="ayuda-wa<?= isset($errTienda['whatsapp']) ? ' error-whatsapp' : '' ?>"<?= isset($errTienda['whatsapp']) ? ' aria-invalid="true"' : '' ?>>
      <p class="ayuda" id="ayuda-wa">Recibe los pedidos. 549 + código de área sin 0 + número sin 15. Ej: 11 1234-5678 → 5491112345678.</p>
      <?= mensaje_error($errTienda, 'whatsapp') ?>
      <?php if ($t['whatsapp'] !== ''): ?>
        <p><a class="link" href="https://wa.me/<?= e($t['whatsapp']) ?>" target="_blank" rel="noopener">Probar el número guardado<span class="sr"> (se abre WhatsApp)</span> ↗</a></p>
      <?php endif; ?>
    </div>
    <div class="campos-2">
      <div class="campo">
        <label for="instagram">Usuario de Instagram</label>
        <input id="instagram" name="instagram" autocapitalize="none" spellcheck="false" required value="<?= e($v['instagram']) ?>" placeholder="bel.intimma"<?= atributos_error($errTienda, 'instagram') ?>>
        <?= mensaje_error($errTienda, 'instagram') ?>
      </div>
      <div class="campo">
        <label for="tiktok">Usuario de TikTok</label>
        <input id="tiktok" name="tiktok" autocapitalize="none" spellcheck="false" required value="<?= e($v['tiktok']) ?>" placeholder="bel.intimma"<?= atributos_error($errTienda, 'tiktok') ?>>
        <?= mensaje_error($errTienda, 'tiktok') ?>
      </div>
    </div>
    <div class="campo">
      <label for="zona">Zona</label>
      <input id="zona" name="zona" maxlength="80" value="<?= e($v['zona']) ?>" placeholder="Ej: Gral. San Martín, Buenos Aires" aria-describedby="ayuda-zona"<?= isset($errTienda['zona']) ? ' aria-invalid="true"' : '' ?>>
      <p class="ayuda" id="ayuda-zona">Se ve al pie de la página.</p>
      <?= mensaje_error($errTienda, 'zona') ?>
    </div>
  </section>

  <section class="tarjeta">
    <h2 id="avisos">Avisos de la franja de arriba</h2>
    <div class="lista-editable" data-lista data-max="6">
      <p class="ayuda">Van rotando. Uno por renglón, cortitos.</p>
      <?= mensaje_error($errTienda, 'avisos') ?>
      <?= lista_textos('avisos', $v['avisos'], 6, 90, 'aviso', 'Ej: Envíos a todo el país', 'Agregar aviso') ?>
    </div>
  </section>

  <section class="tarjeta">
    <h2>Pagos</h2>
    <div class="campo">
      <label for="descuentoTransferencia">Descuento por transferencia o efectivo (%)</label>
      <input id="descuentoTransferencia" name="descuentoTransferencia" type="number" min="0" max="90" step="1" inputmode="numeric" value="<?= e($v['descuentoTransferencia']) ?>" aria-describedby="ayuda-desc"<?= isset($errTienda['descuentoTransferencia']) ? ' aria-invalid="true"' : '' ?>>
      <p class="ayuda" id="ayuda-desc">Poné 0 para no mostrar descuento.</p>
      <?= mensaje_error($errTienda, 'descuentoTransferencia') ?>
    </div>
    <div class="campo lista-editable" id="mediosDePago" data-lista data-max="10" data-min="1">
      <span class="campo__titulo">Medios de pago</span>
      <p class="ayuda">Aparecen en la página y en el pedido. Uno por renglón.</p>
      <?= mensaje_error($errTienda, 'mediosDePago') ?>
      <?= lista_textos('mediosDePago', $v['mediosDePago'], 10, 40, 'medio de pago', 'Ej: Mercado Pago', 'Agregar medio de pago') ?>
    </div>
  </section>

  <section class="tarjeta">
    <h2 id="entregas">Formas de entrega</h2>
    <div class="lista-editable" data-lista data-max="5" data-min="1">
      <?= mensaje_error($errTienda, 'entregas') ?>
      <ol class="items" data-items>
        <?php foreach ($v['entregas'] as $i => $e): ?>
          <?= fila_entrega((string) $i, $e) ?>
        <?php endforeach; ?>
        <?= fila_entrega((string) count($v['entregas']), ['nombre' => '', 'detalle' => '', 'pideDireccion' => false], true) ?>
      </ol>
      <template data-plantilla><?= fila_entrega('__n__', ['nombre' => '', 'detalle' => '', 'pideDireccion' => false]) ?></template>
      <?= boton_agregar('Agregar forma de entrega') ?>
    </div>
  </section>

  <div class="acciones-form">
    <button class="btn btn--primario" type="submit" data-guardar>Guardar datos</button>
  </div>
</form>

<section class="tarjeta">
  <h2>Cambiar la contraseña</h2>
  <p class="intro">Entrás como <strong><?= e($usuario['usuario']) ?></strong>.</p>
  <form method="post" class="formulario" novalidate>
    <?= campo_csrf() ?>
    <input type="hidden" name="accion" value="clave">
    <input type="text" name="usuario" value="<?= e($usuario['usuario']) ?>" autocomplete="username" hidden>
    <div class="campo">
      <label for="actual">Contraseña actual</label>
      <input id="actual" name="actual" type="password" autocomplete="current-password" required<?= atributos_error($errClave, 'actual') ?>>
      <?= mensaje_error($errClave, 'actual') ?>
    </div>
    <div class="campos-2">
      <div class="campo">
        <label for="nueva">Contraseña nueva</label>
        <input id="nueva" name="nueva" type="password" autocomplete="new-password" minlength="8" required<?= atributos_error($errClave, 'nueva') ?>>
        <?= mensaje_error($errClave, 'nueva') ?>
      </div>
      <div class="campo">
        <label for="repetir">Repetila</label>
        <input id="repetir" name="repetir" type="password" autocomplete="new-password" minlength="8" required<?= atributos_error($errClave, 'repetir') ?>>
        <?= mensaje_error($errClave, 'repetir') ?>
      </div>
    </div>
    <div class="acciones-form">
      <button class="btn btn--primario" type="submit">Cambiar contraseña</button>
    </div>
  </form>
</section>
<?php pie_admin();
