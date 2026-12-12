<?php
require __DIR__ . '/../includes/admin.php';
exigir_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string) ($_POST['accion'] ?? '');
    $id = (string) ($_POST['id'] ?? '');
    $nombre = limpiar_texto($_POST['nombre'] ?? '');
    $pdo = db();

    if ($accion === 'crear' || $accion === 'renombrar') {
        if ($nombre === '') {
            avisar('error', 'Escribí el nombre de la categoría.');
            redirigir('categorias.php');
        }
        if (largo($nombre) > 120) {
            avisar('error', 'El nombre es muy largo (hasta 120 letras).');
            redirigir('categorias.php');
        }
    }

    if ($accion === 'crear') {
        $orden = (int) $pdo->query('SELECT COALESCE(MAX(orden), -1) + 1 FROM categorias')->fetchColumn();
        $pdo->prepare('INSERT INTO categorias (id, nombre, orden) VALUES (?, ?, ?)')
            ->execute([id_categoria_libre($nombre), $nombre, $orden]);
        avisar('ok', 'Se agregó la categoría "' . $nombre . '".');
    } elseif ($accion === 'renombrar') {
        $pdo->prepare('UPDATE categorias SET nombre = ? WHERE id = ?')->execute([$nombre, $id]);
        avisar('ok', 'Se guardó el nombre "' . $nombre . '".');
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

$cats = categorias();
$cuenta = productos_por_categoria();
$total = count($cats);

cabecera_admin('Categorías', 'categorias');
?>
<div class="titulo">
  <h1>Categorías</h1>
</div>
<p class="intro">Aparecen en la tienda en este orden, como filtros del catálogo y en la lista de categorías. Las que no tienen productos a la vista no se muestran.</p>

<?php if ($cats): ?>
<ol class="lista">
  <?php foreach ($cats as $i => $c):
      $n = $cuenta[$c['id']] ?? 0;
      $campo = 'cat-' . $i;
  ?>
  <li class="fila fila--cat">
    <form method="post" class="cat-nombre">
      <?= campo_csrf() ?>
      <input type="hidden" name="accion" value="renombrar">
      <input type="hidden" name="id" value="<?= e($c['id']) ?>">
      <label class="sr" for="<?= $campo ?>">Nombre de la categoría</label>
      <input id="<?= $campo ?>" name="nombre" value="<?= e($c['nombre']) ?>" maxlength="120" required>
      <button class="btn btn--chico" type="submit">Guardar<span class="sr"> nombre</span></button>
    </form>
    <p class="fila__meta"><?= $n === 1 ? '1 producto' : $n . ' productos' ?></p>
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
  <form method="post" class="cat-nueva">
    <?= campo_csrf() ?>
    <input type="hidden" name="accion" value="crear">
    <div class="campo">
      <label for="nueva">Nombre</label>
      <input id="nueva" name="nombre" maxlength="120" required placeholder="Ej.: Bodys">
    </div>
    <button class="btn btn--primario" type="submit">Agregar categoría</button>
  </form>
</section>
<?php pie_admin();
