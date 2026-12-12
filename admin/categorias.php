<?php
require __DIR__ . '/../includes/admin.php';
exigir_login();

/** Lee y revisa nombre, nombre corto y dibujo. Devuelve el error, o '' si está todo bien. */
function leer_categoria(): array
{
    $c = [
        'nombre' => limpiar_texto($_POST['nombre'] ?? ''),
        'corto'  => limpiar_texto($_POST['corto'] ?? ''),
        'dibujo' => (string) ($_POST['dibujo'] ?? ''),
    ];
    $error = '';
    if ($c['nombre'] === '') {
        $error = 'Escribí el nombre de la categoría.';
    } elseif (largo($c['nombre']) > 40) {
        $error = 'El nombre es muy largo (hasta 40 letras).';
    } elseif (largo($c['corto']) > 20) {
        $error = 'El nombre corto es muy largo (hasta 20 letras): es el que va en el círculo.';
    } elseif (!isset(DIBUJOS[$c['dibujo']])) {
        $error = 'Elegí un dibujo.';
    }
    if ($c['corto'] === '') {
        $c['corto'] = $c['nombre'];
    }
    return [$c, $error];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string) ($_POST['accion'] ?? '');
    $id = (string) ($_POST['id'] ?? '');
    $pdo = db();

    if ($accion === 'crear' || $accion === 'guardar') {
        [$c, $error] = leer_categoria();
        if ($error !== '') {
            avisar('error', $error);
            redirigir('categorias.php');
        }
        if ($accion === 'crear') {
            $orden = (int) $pdo->query('SELECT COALESCE(MAX(orden), -1) + 1 FROM categorias')->fetchColumn();
            $pdo->prepare('INSERT INTO categorias (id, nombre, corto, dibujo, orden) VALUES (?, ?, ?, ?, ?)')
                ->execute([id_categoria_libre($c['nombre']), $c['nombre'], $c['corto'], $c['dibujo'], $orden]);
            avisar('ok', 'Se agregó la categoría "' . $c['nombre'] . '".');
        } else {
            $pdo->prepare('UPDATE categorias SET nombre = ?, corto = ?, dibujo = ? WHERE id = ?')
                ->execute([$c['nombre'], $c['corto'], $c['dibujo'], $id]);
            avisar('ok', 'Se guardó "' . $c['nombre'] . '".');
        }
    } elseif ($accion === 'subir' || $accion === 'bajar') {
        mover_fila('categorias', 'orden, nombre', $id, $accion);
    } elseif ($accion === 'borrar') {
        $c = $pdo->prepare('SELECT COUNT(*) FROM productos WHERE categoria_id = ?');
        $c->execute([$id]);
        if ((int) $c->fetchColumn() > 0) {
            avisar('error', 'Esa categoría todavía tiene productos. Pasalos a otra categoría o borralos primero.');
        } else {
            $pdo->prepare('DELETE FROM categorias WHERE id = ?')->execute([$id]);
            avisar('ok', 'Se borró la categoría.');
        }
    }
    redirigir('categorias.php');
}

function opciones_dibujo(string $elegido): string
{
    $html = '';
    foreach (DIBUJOS as $valor => $texto) {
        $html .= '<option value="' . e($valor) . '"' . ($valor === $elegido ? ' selected' : '') . '>' . e($texto) . '</option>';
    }
    return $html;
}

$cats = categorias();
$cuenta = productos_por_categoria();
$total = count($cats);

cabecera_admin('Categorías', 'categorias');
?>
<div class="titulo">
  <h1>Categorías</h1>
</div>
<p class="intro">Aparecen en la página en este orden: en los círculos de arriba (como los destacados de Instagram) y en los filtros del catálogo. El dibujo es el del círculo y el de los productos que no tienen foto.</p>

<?php if ($cats): ?>
<ol class="lista">
  <?php foreach ($cats as $i => $c):
      $n = $cuenta[$c['id']] ?? 0;
      $f = 'cat-' . $i;
  ?>
  <li class="tarjeta">
    <form method="post" class="formulario">
      <?= campo_csrf() ?>
      <input type="hidden" name="accion" value="guardar">
      <input type="hidden" name="id" value="<?= e($c['id']) ?>">
      <div class="campos-2">
        <div class="campo">
          <label for="<?= $f ?>-nombre">Nombre</label>
          <input id="<?= $f ?>-nombre" name="nombre" value="<?= e($c['nombre']) ?>" maxlength="40" required>
        </div>
        <div class="campo">
          <label for="<?= $f ?>-corto">Nombre corto <span class="opcional">(el del círculo)</span></label>
          <input id="<?= $f ?>-corto" name="corto" value="<?= e($c['corto']) ?>" maxlength="20">
        </div>
      </div>
      <div class="campo">
        <label for="<?= $f ?>-dibujo">Dibujo</label>
        <select id="<?= $f ?>-dibujo" name="dibujo"><?= opciones_dibujo($c['dibujo']) ?></select>
      </div>
      <div class="acciones-form">
        <button class="btn btn--chico btn--primario" type="submit">Guardar<span class="sr"> <?= e($c['nombre']) ?></span></button>
        <span class="fila__meta"><?= $n === 1 ? '1 producto' : $n . ' productos' ?></span>
      </div>
    </form>
    <div class="fila__acciones">
      <div class="orden">
        <form method="post">
          <?= campo_csrf() ?><input type="hidden" name="accion" value="subir"><input type="hidden" name="id" value="<?= e($c['id']) ?>">
          <button class="icono" type="submit" title="Subir" aria-label="Subir <?= e($c['nombre']) ?>"<?= $i === 0 ? ' disabled' : '' ?>>↑</button>
        </form>
        <form method="post">
          <?= campo_csrf() ?><input type="hidden" name="accion" value="bajar"><input type="hidden" name="id" value="<?= e($c['id']) ?>">
          <button class="icono" type="submit" title="Bajar" aria-label="Bajar <?= e($c['nombre']) ?>"<?= $i === $total - 1 ? ' disabled' : '' ?>>↓</button>
        </form>
      </div>
      <form method="post" data-confirmar="¿Borrar la categoría &quot;<?= e($c['nombre']) ?>&quot;?">
        <?= campo_csrf() ?><input type="hidden" name="accion" value="borrar"><input type="hidden" name="id" value="<?= e($c['id']) ?>">
        <button class="btn btn--chico btn--peligro" type="submit"<?= $n > 0 ? ' disabled title="Tiene productos: pasalos a otra categoría para poder borrarla"' : '' ?>>Borrar<span class="sr"> <?= e($c['nombre']) ?></span></button>
      </form>
    </div>
  </li>
  <?php endforeach; ?>
</ol>
<?php endif; ?>

<section class="tarjeta">
  <h2>Nueva categoría</h2>
  <form method="post" class="formulario">
    <?= campo_csrf() ?>
    <input type="hidden" name="accion" value="crear">
    <div class="campos-2">
      <div class="campo">
        <label for="nueva-nombre">Nombre</label>
        <input id="nueva-nombre" name="nombre" maxlength="40" required placeholder="Ej: Conjuntos sin aro">
      </div>
      <div class="campo">
        <label for="nueva-corto">Nombre corto <span class="opcional">(el del círculo)</span></label>
        <input id="nueva-corto" name="corto" maxlength="20" placeholder="Ej: Sin aro">
      </div>
    </div>
    <div class="campo">
      <label for="nueva-dibujo">Dibujo</label>
      <select id="nueva-dibujo" name="dibujo"><?= opciones_dibujo('sin-aro') ?></select>
    </div>
    <button class="btn btn--primario" type="submit">Agregar categoría</button>
  </form>
</section>
<?php pie_admin();
