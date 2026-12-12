<?php
require __DIR__ . '/../includes/admin.php';
exigir_login();

// botones rápidos de la lista: stock y orden
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $accion = (string) ($_POST['accion'] ?? '');
    $p = producto_por_id($id);
    if (!$p) {
        avisar('error', 'Ese producto ya no existe.');
        redirigir('index.php');
    }
    if ($accion === 'stock') {
        db()->prepare('UPDATE productos SET agotado = ? WHERE id = ?')->execute([$p['agotado'] ? 0 : 1, $id]);
        avisar('ok', $p['agotado'] ? '"' . $p['nombre'] . '" volvió a tener stock.' : '"' . $p['nombre'] . '" quedó sin stock.');
    } elseif ($accion === 'subir' || $accion === 'bajar') {
        mover_fila('productos', 'orden, id', $id, $accion);
    }
    redirigir('index.php#p-' . $id);
}

$productos = productos();
$nombresCat = array_column(categorias(), 'nombre', 'id');
$wa = tienda()['whatsapp'];
$total = count($productos);

cabecera_admin('Productos', 'productos');
?>
<div class="titulo">
  <h1>Productos <span class="titulo__n"><?= $total ?></span></h1>
  <a class="btn btn--primario" href="producto.php">Agregar producto</a>
</div>

<?php if (!whatsapp_valido($wa)): ?>
  <p class="aviso aviso--info">Todavía no cargaste el número de WhatsApp: los pedidos no te van a llegar. <a href="ajustes.php">Cargalo en Datos de la tienda</a>.</p>
<?php endif; ?>

<?php if (!$productos): ?>
  <div class="vacio tarjeta">
    <p>Todavía no hay productos.</p>
    <a class="btn btn--primario" href="producto.php">Agregar el primero</a>
  </div>
<?php else: ?>
  <?php if ($total > 6): ?>
  <div class="buscador">
    <label for="buscar" class="sr">Buscar un producto</label>
    <input id="buscar" type="search" placeholder="Buscar por nombre o categoría" data-buscador="#lista-productos" autocomplete="off">
    <p class="buscador__nada" data-sin-resultados hidden>No hay productos con ese nombre.</p>
  </div>
  <?php endif; ?>

  <ol class="lista" id="lista-productos">
    <?php foreach ($productos as $i => $p):
        $foto = $p['fotos'][0]['ruta'] ?? '';
        $cat = $nombresCat[$p['categoria_id']] ?? 'Sin categoría';
        $tallesSinStock = array_column(array_filter($p['talles'], function ($t) { return $t['agotado']; }), 'talle');
    ?>
    <li class="fila<?= $p['disponible'] ? '' : ' fila--oculta' ?>" id="p-<?= $p['id'] ?>" data-buscar="<?= e($p['nombre'] . ' ' . $cat) ?>">
      <a class="fila__foto" href="producto.php?id=<?= $p['id'] ?>" tabindex="-1" aria-hidden="true">
        <?php if ($foto): ?><img src="../<?= e($foto) ?>" alt="" width="64" height="80" loading="lazy"><?php endif; ?>
      </a>
      <div class="fila__info">
        <a class="fila__nombre" href="producto.php?id=<?= $p['id'] ?>"><?= e($p['nombre']) ?></a>
        <p class="fila__meta"><?= e($cat) ?> · <?= pesos($p['precio']) ?><?= $p['precio_antes'] ? ' <s>' . pesos($p['precio_antes']) . '</s>' : '' ?></p>
        <p class="insignias">
          <?php if ($p['agotado']): ?><span class="insignia insignia--alerta">Sin stock</span><?php endif; ?>
          <?php if (!$p['agotado'] && $tallesSinStock): ?><span class="insignia">Sin stock: <?= e(implode(', ', $tallesSinStock)) ?></span><?php endif; ?>
          <?php if (!$p['disponible']): ?><span class="insignia">Oculto</span><?php endif; ?>
          <?php if ($p['etiqueta'] !== ''): ?><span class="insignia insignia--marca"><?= e($p['etiqueta']) ?></span><?php endif; ?>
          <?php if (!$foto): ?><span class="insignia">Sin foto (se ve un dibujo)</span><?php endif; ?>
        </p>
      </div>
      <div class="fila__acciones">
        <form method="post">
          <?= campo_csrf() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="accion" value="stock">
          <button class="btn btn--chico<?= $p['agotado'] ? ' btn--marcado' : '' ?>" type="submit"><?= $p['agotado'] ? 'Volvió el stock' : 'Marcar sin stock' ?><span class="sr"> <?= e($p['nombre']) ?></span></button>
        </form>
        <a class="btn btn--chico" href="producto.php?id=<?= $p['id'] ?>">Editar<span class="sr"> <?= e($p['nombre']) ?></span></a>
        <div class="orden">
          <form method="post">
            <?= campo_csrf() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="accion" value="subir">
            <button class="icono" type="submit" title="Subir" aria-label="Subir <?= e($p['nombre']) ?> en la lista"<?= $i === 0 ? ' disabled' : '' ?>>↑</button>
          </form>
          <form method="post">
            <?= campo_csrf() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="accion" value="bajar">
            <button class="icono" type="submit" title="Bajar" aria-label="Bajar <?= e($p['nombre']) ?> en la lista"<?= $i === $total - 1 ? ' disabled' : '' ?>>↓</button>
          </form>
        </div>
      </div>
    </li>
    <?php endforeach; ?>
  </ol>
  <p class="nota">Los productos se ven en la página en este mismo orden. Los nuevos aparecen primero. «Marcar sin stock» es para todo el producto; para un talle o un color, entrá a Editar.</p>
<?php endif; ?>
<?php pie_admin();
