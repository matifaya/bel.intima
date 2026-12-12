<?php
require __DIR__ . '/../includes/admin.php';
$usuario = exigir_login();

$aj = ajustes();
$v = [
    'nombre'    => $aj['nombre'],
    'whatsapp'  => $aj['whatsapp'],
    'instagram' => red_para_mostrar($aj['instagram'], 'instagram'),
    'tiktok'    => red_para_mostrar($aj['tiktok'], 'tiktok'),
];
$errTienda = [];
$errClave = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string) ($_POST['accion'] ?? '');

    if ($accion === 'tienda') {
        $v['nombre'] = limpiar_texto($_POST['nombre'] ?? '');
        $v['whatsapp'] = preg_replace('/\D/', '', (string) ($_POST['whatsapp'] ?? ''));
        $v['instagram'] = trim((string) ($_POST['instagram'] ?? ''));
        $v['tiktok'] = trim((string) ($_POST['tiktok'] ?? ''));

        if ($v['nombre'] === '' || largo($v['nombre']) > 60) {
            $errTienda['nombre'] = 'Poné el nombre de la tienda (hasta 60 letras).';
        }
        $largoWa = strlen($v['whatsapp']);
        if ($largoWa < 10 || $largoWa > 15) {
            $errTienda['whatsapp'] = 'El número tiene que tener entre 10 y 15 números, con el código de país adelante (ej. 5491123456789).';
        }
        $ig = link_red($v['instagram'], 'instagram');
        $tk = link_red($v['tiktok'], 'tiktok');
        if ($ig === null) {
            $errTienda['instagram'] = 'Escribí tu usuario de Instagram (ej. @bel.intimma) o el link completo.';
        }
        if ($tk === null) {
            $errTienda['tiktok'] = 'Escribí tu usuario de TikTok (ej. @bel.intimma) o el link completo.';
        }

        if (!$errTienda) {
            guardar_ajuste('nombre', $v['nombre']);
            guardar_ajuste('whatsapp', $v['whatsapp']);
            guardar_ajuste('instagram', (string) $ig);
            guardar_ajuste('tiktok', (string) $tk);
            avisar('ok', 'Se guardaron los datos de la tienda.');
            if (strpos($v['whatsapp'], '54') === 0 && strpos($v['whatsapp'], '549') !== 0) {
                avisar('info', 'Ojo: para un celular de Argentina el número va con 549 adelante (ej. 5491123456789). Tocá "Probar el número" para ver que abra tu chat.');
            }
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

cabecera_admin('Ajustes', 'ajustes');
?>
<div class="titulo">
  <h1>Ajustes</h1>
</div>

<section class="tarjeta">
  <h2>Datos de la tienda</h2>
  <form method="post" class="formulario" novalidate>
    <?= campo_csrf() ?>
    <input type="hidden" name="accion" value="tienda">
    <div class="campo">
      <label for="nombre">Nombre de la tienda</label>
      <input id="nombre" name="nombre" maxlength="60" required value="<?= e($v['nombre']) ?>"<?= atributos_error($errTienda, 'nombre') ?>>
      <?= mensaje_error($errTienda, 'nombre') ?>
    </div>
    <div class="campo">
      <label for="whatsapp">Número de WhatsApp</label>
      <input id="whatsapp" name="whatsapp" inputmode="tel" autocomplete="off" required value="<?= e($v['whatsapp']) ?>" placeholder="5491123456789" aria-describedby="ayuda-wa<?= isset($errTienda['whatsapp']) ? ' error-whatsapp' : '' ?>"<?= isset($errTienda['whatsapp']) ? ' aria-invalid="true"' : '' ?>>
      <p class="ayuda" id="ayuda-wa">Va 549, el código de área sin el 0 y el número sin el 15. Ej.: 11 15 2345-6789 se escribe 5491123456789. Ahí llegan los pedidos.</p>
      <?= mensaje_error($errTienda, 'whatsapp') ?>
      <?php if ($aj['whatsapp'] !== ''): ?>
        <p><a class="link" href="https://wa.me/<?= e($aj['whatsapp']) ?>" target="_blank" rel="noopener">Probar el número guardado<span class="sr"> (se abre WhatsApp)</span> ↗</a></p>
      <?php endif; ?>
    </div>
    <div class="campos-2">
      <div class="campo">
        <label for="instagram">Instagram <span class="opcional">(opcional)</span></label>
        <input id="instagram" name="instagram" autocapitalize="none" spellcheck="false" value="<?= e($v['instagram']) ?>" placeholder="@bel.intimma"<?= atributos_error($errTienda, 'instagram') ?>>
        <?= mensaje_error($errTienda, 'instagram') ?>
      </div>
      <div class="campo">
        <label for="tiktok">TikTok <span class="opcional">(opcional)</span></label>
        <input id="tiktok" name="tiktok" autocapitalize="none" spellcheck="false" value="<?= e($v['tiktok']) ?>" placeholder="@bel.intimma"<?= atributos_error($errTienda, 'tiktok') ?>>
        <?= mensaje_error($errTienda, 'tiktok') ?>
      </div>
    </div>
    <div class="acciones-form">
      <button class="btn btn--primario" type="submit">Guardar datos</button>
    </div>
  </form>
</section>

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
