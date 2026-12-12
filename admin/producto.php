<?php
require __DIR__ . '/../includes/admin.php';
require __DIR__ . '/../includes/imagenes.php';
exigir_login();

$id = (int) ($_GET['id'] ?? 0);
$producto = $id ? producto_por_id($id) : null;
if ($id && !$producto) {
    avisar('error', 'Ese producto ya no existe.');
    redirigir('index.php');
}

$cats = categorias();
if (!$cats) {
    avisar('info', 'Antes de cargar productos creá al menos una categoría.');
    redirigir('categorias.php');
}
$idsCat = array_column($cats, 'id');

// lo que muestra el formulario
if ($producto) {
    $v = [
        'nombre'    => $producto['nombre'],
        'categoria' => $producto['categoria_id'],
        'precio'    => (string) $producto['precio'],
        'talles'    => $producto['talles'],
        'colores'   => implode(', ', $producto['colores']),
        'etiqueta'  => $producto['etiqueta'],
        'sin_stock' => $producto['sin_stock'],
        'visible'   => $producto['visible'],
        'alt'       => $producto['alt'],
    ];
} else {
    $v = [
        'nombre' => '', 'categoria' => '', 'precio' => '', 'talles' => [], 'colores' => '',
        'etiqueta' => '', 'sin_stock' => false, 'visible' => true, 'alt' => '',
    ];
}
$fotos = $producto ? $producto['fotos'] : [];
$quitar = [];                          // fotos marcadas para quitar
$principal = $fotos[0]['id'] ?? 0;     // foto que va primera
$errores = [];
$habiaFotosNuevas = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post_demasiado_grande()) {
        $errores[] = 'Las fotos juntas pesan más de lo que acepta el servidor (' . ini_get('post_max_size') . '). Subilas de a una o dos.';
    } else {
        verificar_csrf();

        // borrar el producto
        if (($_POST['accion'] ?? '') === 'borrar' && $producto) {
            db()->prepare('DELETE FROM productos WHERE id = ?')->execute([$id]); // sus fotos se borran solas de la base
            foreach ($fotos as $f) {
                borrar_archivo_foto($f['ruta']);
            }
            avisar('ok', '"' . $producto['nombre'] . '" se borró.');
            redirigir('index.php');
        }

        // leer lo que se cargó
        $v['nombre'] = limpiar_texto($_POST['nombre'] ?? '');
        $v['categoria'] = (string) ($_POST['categoria'] ?? '');
        $v['precio'] = trim((string) ($_POST['precio'] ?? ''));
        $marcados = array_map('strval', (array) ($_POST['talles'] ?? []));
        $talles = array_values(array_intersect(TALLES_COMUNES, $marcados));
        foreach (lista_desde_texto($_POST['talles_otros'] ?? '', 20) as $t) {
            if (!in_array($t, $talles, true)) {
                $talles[] = $t;
            }
        }
        $v['talles'] = $talles;
        $v['colores'] = limpiar_texto($_POST['colores'] ?? '');
        $v['etiqueta'] = in_array($_POST['etiqueta'] ?? '', ETIQUETAS, true) ? (string) $_POST['etiqueta'] : '';
        $v['sin_stock'] = !empty($_POST['sin_stock']);
        $v['visible'] = !empty($_POST['visible']);
        $v['alt'] = limpiar_texto($_POST['alt'] ?? '');
        $quitar = array_map('intval', (array) ($_POST['quitar'] ?? []));
        $principal = (int) ($_POST['principal'] ?? 0);
        $colores = lista_desde_texto($v['colores'], 40);
        $precio = precio_desde_texto($v['precio']);
        $nuevas = fotos_subidas('fotos');
        $habiaFotosNuevas = count($nuevas) > 0;

        // revisar
        if ($v['nombre'] === '') {
            $errores['nombre'] = 'Poné el nombre del producto.';
        } elseif (largo($v['nombre']) > 160) {
            $errores['nombre'] = 'El nombre es muy largo (hasta 160 letras).';
        }
        if (!in_array($v['categoria'], $idsCat, true)) {
            $errores['categoria'] = 'Elegí una categoría.';
        }
        if ($precio === null) {
            $errores['precio'] = 'Poné el precio en números, por ejemplo 18500.';
        }
        if (largo($v['alt']) > 255) {
            $errores['alt'] = 'La descripción de la foto es muy larga (hasta 255 letras).';
        }
        $quedan = count(array_filter($fotos, function ($f) use ($quitar) {
            return !in_array($f['id'], $quitar, true);
        }));
        if ($quedan + count($nuevas) > MAX_FOTOS) {
            $errores['fotos'] = 'Cada producto puede tener hasta ' . MAX_FOTOS . ' fotos. Quitá alguna o subí menos.';
        }

        if (!$errores) {
            $pdo = db();
            $codigo = $producto ? $producto['codigo'] : codigo_libre($v['nombre']);

            // 1. las fotos nuevas, al disco
            $rutasNuevas = [];
            $problemas = [];
            foreach ($nuevas as $archivo) {
                try {
                    $rutasNuevas[] = guardar_foto($archivo, $codigo);
                } catch (Throwable $ex) {
                    if (!($ex instanceof RuntimeException)) {
                        error_log('BEL INTIMMA, guardar foto: ' . $ex->getMessage());
                    }
                    $motivo = $ex instanceof RuntimeException ? $ex->getMessage() : 'no se pudo procesar. Probá con otra foto.';
                    $problemas[] = 'La foto "' . $archivo['name'] . '" no se guardó: ' . $motivo;
                }
            }

            // 2. los datos, a la base
            $quitadas = [];
            try {
                $pdo->beginTransaction();
                $campos = [
                    $v['nombre'], $v['categoria'], $precio, json_texto($talles), json_texto($colores),
                    $v['etiqueta'], (int) $v['sin_stock'], (int) $v['visible'], $v['alt'],
                ];
                if ($producto) {
                    $pdo->prepare('UPDATE productos SET nombre = ?, categoria_id = ?, precio = ?, talles = ?, colores = ?,
                        etiqueta = ?, sin_stock = ?, visible = ?, alt = ? WHERE id = ?')
                        ->execute(array_merge($campos, [$id]));
                } else {
                    // los nuevos van primeros en la lista
                    $orden = (int) $pdo->query('SELECT COALESCE(MIN(orden), 0) - 1 FROM productos')->fetchColumn();
                    $pdo->prepare('INSERT INTO productos (codigo, nombre, categoria_id, precio, talles, colores,
                        etiqueta, sin_stock, visible, alt, orden) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute(array_merge([$codigo], $campos, [$orden]));
                    $id = (int) $pdo->lastInsertId();
                }

                // fotos: se quitan las marcadas, la principal va primera y las nuevas al final
                $quedanIds = [];
                $borrarIds = [];
                foreach ($fotos as $f) {
                    if (in_array($f['id'], $quitar, true)) {
                        $quitadas[] = $f['ruta'];
                        $borrarIds[] = $f['id'];
                    } else {
                        $quedanIds[] = $f['id'];
                    }
                }
                if ($borrarIds) {
                    $marcas = implode(',', array_fill(0, count($borrarIds), '?'));
                    $pdo->prepare("DELETE FROM producto_fotos WHERE producto_id = ? AND id IN ($marcas)")
                        ->execute(array_merge([$id], $borrarIds));
                }
                $pos = array_search($principal, $quedanIds, true);
                if ($pos !== false) {
                    array_splice($quedanIds, $pos, 1);
                    array_unshift($quedanIds, $principal);
                }
                $ordenar = $pdo->prepare('UPDATE producto_fotos SET orden = ? WHERE id = ? AND producto_id = ?');
                foreach ($quedanIds as $i => $fotoId) {
                    $ordenar->execute([$i, $fotoId, $id]);
                }
                $sumar = $pdo->prepare('INSERT INTO producto_fotos (producto_id, ruta, orden) VALUES (?, ?, ?)');
                foreach ($rutasNuevas as $j => $ruta) {
                    $sumar->execute([$id, $ruta, count($quedanIds) + $j]);
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                foreach ($rutasNuevas as $ruta) {
                    borrar_archivo_foto($ruta);
                }
                $quitadas = [];
                if (!$producto) {
                    $id = 0;
                }
                error_log('BEL INTIMMA, guardar producto: ' . $ex->getMessage());
                $errores[] = 'No se pudo guardar. Probá de nuevo en un rato.'
                    . (config('mostrar_errores') ? ' (' . $ex->getMessage() . ')' : '');
            }

            if (!$errores) {
                foreach ($quitadas as $ruta) {
                    borrar_archivo_foto($ruta);
                }
                if ($producto) {
                    avisar('ok', 'Se guardaron los cambios de "' . $v['nombre'] . '".');
                } else {
                    avisar('ok', $v['visible'] ? '"' . $v['nombre'] . '" ya está en la tienda.' : '"' . $v['nombre'] . '" se guardó oculto.');
                }
                foreach ($problemas as $problema) {
                    avisar('error', $problema);
                }
                redirigir($problemas ? 'producto.php?id=' . $id : 'index.php#p-' . $id);
            }
        }
    }
}

$tallesOtros = implode(', ', array_diff($v['talles'], TALLES_COMUNES));

cabecera_admin($producto ? 'Editar ' . $producto['nombre'] : 'Nuevo producto', 'productos');
?>
<div class="titulo">
  <h1><?= $producto ? 'Editar producto' : 'Nuevo producto' ?></h1>
  <a class="link" href="index.php">Volver a la lista</a>
</div>

<?php if ($errores): ?>
  <div class="aviso aviso--error" role="alert">
    <p><strong>No se guardó. Revisá esto:</strong></p>
    <ul>
      <?php foreach ($errores as $campo => $mensaje): ?>
        <li><?= is_string($campo) ? '<a href="#' . e($campo) . '">' . e($mensaje) . '</a>' : e($mensaje) ?></li>
      <?php endforeach; ?>
      <?php if ($habiaFotosNuevas): ?>
        <li>Las fotos nuevas que elegiste no se subieron: volvé a elegirlas.</li>
      <?php endif; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="formulario" data-cambios novalidate>
  <?= campo_csrf() ?>

  <section class="tarjeta">
    <h2>Datos</h2>
    <div class="campo">
      <label for="nombre">Nombre</label>
      <input id="nombre" name="nombre" maxlength="160" required value="<?= e($v['nombre']) ?>" placeholder="Ej.: Conjunto de encaje con aro"<?= atributos_error($errores, 'nombre') ?>>
      <?= mensaje_error($errores, 'nombre') ?>
    </div>
    <div class="campos-2">
      <div class="campo">
        <label for="categoria">Categoría</label>
        <select id="categoria" name="categoria" required<?= atributos_error($errores, 'categoria') ?>>
          <option value="">Elegí una</option>
          <?php foreach ($cats as $c): ?>
            <option value="<?= e($c['id']) ?>"<?= $c['id'] === $v['categoria'] ? ' selected' : '' ?>><?= e($c['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
        <?= mensaje_error($errores, 'categoria') ?>
      </div>
      <div class="campo">
        <label for="precio">Precio</label>
        <div class="con-prefijo">
          <span aria-hidden="true">$</span>
          <input id="precio" name="precio" inputmode="numeric" autocomplete="off" required value="<?= e($v['precio']) ?>" placeholder="18500"<?= atributos_error($errores, 'precio') ?>>
        </div>
        <?= mensaje_error($errores, 'precio') ?>
      </div>
    </div>
  </section>

  <section class="tarjeta">
    <h2>Talles y colores</h2>
    <fieldset class="campo">
      <legend>Talles</legend>
      <div class="opciones">
        <?php foreach (TALLES_COMUNES as $t): ?>
          <label class="opcion"><input type="checkbox" name="talles[]" value="<?= e($t) ?>"<?= in_array($t, $v['talles'], true) ? ' checked' : '' ?>><span><?= e($t) ?></span></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <div class="campo">
      <label for="talles_otros">Otros talles <span class="opcional">(opcional, separados por coma)</span></label>
      <input id="talles_otros" name="talles_otros" value="<?= e($tallesOtros) ?>" placeholder="Ej.: Único, 115">
    </div>
    <div class="campo">
      <label for="colores">Colores <span class="opcional">(separados por coma)</span></label>
      <input id="colores" name="colores" value="<?= e($v['colores']) ?>" placeholder="Ej.: Negro, Rosa, Blanco" aria-describedby="ayuda-colores">
      <p class="ayuda" id="ayuda-colores">Si hay un solo color, en la tienda ya aparece elegido.</p>
    </div>
  </section>

  <section class="tarjeta">
    <h2 id="fotos">Fotos</h2>
    <?php if ($fotos): ?>
      <ul class="fotos">
        <?php foreach ($fotos as $n => $f): ?>
          <li class="foto">
            <img src="../<?= e($f['ruta']) ?>" alt="Foto <?= $n + 1 ?>" loading="lazy">
            <label class="foto__opcion"><input type="radio" name="principal" value="<?= $f['id'] ?>"<?= $f['id'] === $principal ? ' checked' : '' ?>> Principal</label>
            <label class="foto__opcion foto__opcion--quitar"><input type="checkbox" name="quitar[]" value="<?= $f['id'] ?>"<?= in_array($f['id'], $quitar, true) ? ' checked' : '' ?>> Quitar</label>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="ayuda">La principal es la que se ve en el catálogo; las demás aparecen al tocarla. Las fotos marcadas para quitar se borran al guardar.</p>
    <?php endif; ?>
    <div class="campo">
      <label for="campo-fotos"><?= $fotos ? 'Agregar más fotos' : 'Elegir fotos' ?></label>
      <input id="campo-fotos" type="file" name="fotos[]" accept="image/*" multiple data-fotos aria-describedby="ayuda-fotos"<?= atributos_error($errores, 'fotos') ?>>
      <p class="ayuda" id="ayuda-fotos">Podés elegir varias a la vez, hasta <?= MAX_FOTOS ?> por producto. Quedan mejor las verticales. Se achican solas antes de subir.</p>
      <?= mensaje_error($errores, 'fotos') ?>
      <div class="previas" data-previas aria-live="polite"></div>
    </div>
    <div class="campo">
      <label for="alt">Descripción de la foto <span class="opcional">(opcional)</span></label>
      <input id="alt" name="alt" maxlength="255" value="<?= e($v['alt']) ?>" placeholder="Ej.: Conjunto lila de encaje sin aro sobre fondo claro" aria-describedby="ayuda-alt"<?= atributos_error($errores, 'alt') ?>>
      <p class="ayuda" id="ayuda-alt">La leen los lectores de pantalla y Google. Si la dejás vacía se usa el nombre.</p>
      <?= mensaje_error($errores, 'alt') ?>
    </div>
  </section>

  <section class="tarjeta">
    <h2>En la tienda</h2>
    <fieldset class="campo">
      <legend>Etiqueta sobre la foto</legend>
      <div class="opciones">
        <?php foreach (ETIQUETAS as $et): ?>
          <label class="opcion"><input type="radio" name="etiqueta" value="<?= e($et) ?>"<?= $et === $v['etiqueta'] ? ' checked' : '' ?>><span><?= $et === '' ? 'Ninguna' : e($et) ?></span></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <label class="interruptor">
      <input type="checkbox" name="sin_stock" value="1"<?= $v['sin_stock'] ? ' checked' : '' ?>>
      <span><strong>Sin stock</strong><small>Se ve en gris y no se puede agregar al pedido.</small></span>
    </label>
    <label class="interruptor">
      <input type="checkbox" name="visible" value="1"<?= $v['visible'] ? ' checked' : '' ?>>
      <span><strong>Mostrar en la tienda</strong><small>Destildalo para esconderlo sin borrarlo.</small></span>
    </label>
  </section>

  <div class="acciones-form">
    <button class="btn btn--primario" type="submit" data-guardar>Guardar</button>
    <a class="btn" href="index.php">Cancelar</a>
  </div>
</form>

<?php if ($producto): ?>
  <form method="post" class="zona-peligro" data-confirmar="¿Borrar &quot;<?= e($producto['nombre']) ?>&quot;? Se borran también sus fotos y no se puede deshacer.">
    <?= campo_csrf() ?>
    <input type="hidden" name="accion" value="borrar">
    <button class="btn btn--peligro" type="submit">Borrar este producto</button>
    <p class="ayuda">Si solo no lo tenés por ahora, mejor marcalo sin stock o escondelo.</p>
  </form>
<?php endif; ?>
<?php pie_admin();
