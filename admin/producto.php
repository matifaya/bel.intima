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
        'nombre'       => $producto['nombre'],
        'categoria'    => $producto['categoria_id'],
        'precio'       => (string) $producto['precio'],
        'precio_antes' => $producto['precio_antes'] === null ? '' : (string) $producto['precio_antes'],
        'talles'       => $producto['talles'],
        'colores'      => $producto['colores'],
        'descripcion'  => $producto['descripcion'],
        'etiqueta'     => $producto['etiqueta'],
        'agotado'      => $producto['agotado'],
        'disponible'   => $producto['disponible'],
    ];
} else {
    $v = [
        'nombre' => '', 'categoria' => '', 'precio' => '', 'precio_antes' => '',
        'talles' => array_map(function ($t) { return ['talle' => $t, 'agotado' => false]; }, TALLES_NUEVO),
        'colores' => [], 'descripcion' => '', 'etiqueta' => '', 'agotado' => false, 'disponible' => true,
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
        $v['precio_antes'] = trim((string) ($_POST['precio_antes'] ?? ''));
        $v['descripcion'] = limpiar_texto($_POST['descripcion'] ?? '');
        $v['etiqueta'] = limpiar_texto($_POST['etiqueta'] ?? '');
        $v['agotado'] = !empty($_POST['agotado']);
        $v['disponible'] = !empty($_POST['disponible']);

        // talles: [{talle, agotado}], sin vacíos ni repetidos
        $v['talles'] = [];
        foreach (lista_post('talles') as $fila) {
            $t = dato_fila($fila, 'talle');
            if ($t === '' || in_array($t, array_column($v['talles'], 'talle'), true)) {
                continue;
            }
            revisar_largo($errores, 'talles', $t, 12, 'el talle «' . $t . '»');
            $v['talles'][] = ['talle' => $t, 'agotado' => !empty($fila['agotado'])];
        }
        $nombresTalles = array_column($v['talles'], 'talle');

        // colores: [{color, agotado, tallesAgotados}]; los talles sin stock tienen que ser del producto
        $v['colores'] = [];
        foreach (lista_post('colores') as $fila) {
            $c = dato_fila($fila, 'color');
            if ($c === '' || in_array($c, array_column($v['colores'], 'color'), true)) {
                continue;
            }
            revisar_largo($errores, 'colores', $c, 30, 'el color «' . $c . '»');
            $marcados = is_array($fila['tallesAgotados'] ?? null) ? array_map('strval', array_filter($fila['tallesAgotados'], 'is_scalar')) : [];
            $v['colores'][] = [
                'color'          => $c,
                'agotado'        => !empty($fila['agotado']),
                'tallesAgotados' => array_values(array_intersect($nombresTalles, $marcados)),
            ];
        }

        $quitar = array_map('intval', (array) ($_POST['quitar'] ?? []));
        $principal = (int) ($_POST['principal'] ?? 0);
        $precio = precio_desde_texto($v['precio']);
        $precioAntes = $v['precio_antes'] === '' ? null : precio_desde_texto($v['precio_antes']);
        $nuevas = fotos_subidas('fotos');
        $habiaFotosNuevas = count($nuevas) > 0;

        // revisar
        if ($v['nombre'] === '') {
            $errores['nombre'] = 'Poné el nombre del producto.';
        } else {
            revisar_largo($errores, 'nombre', $v['nombre'], 80, 'el nombre');
        }
        if (!in_array($v['categoria'], $idsCat, true)) {
            $errores['categoria'] = 'Elegí una categoría.';
        }
        if ($precio === null) {
            $errores['precio'] = 'Poné el precio en números, por ejemplo 18900.';
        }
        if ($v['precio_antes'] !== '' && $precioAntes === null) {
            $errores['precio_antes'] = 'Poné el precio anterior en números, o dejalo vacío.';
        } elseif ($precioAntes !== null && $precio !== null && $precioAntes <= $precio) {
            $errores['precio_antes'] = 'El precio anterior tiene que ser más alto que el precio (es el que se ve tachado). Si no está en oferta, dejalo vacío.';
        }
        if (count($v['talles']) > MAX_TALLES) {
            $errores['talles'] = 'Hasta ' . MAX_TALLES . ' talles por producto.';
        }
        if (count($v['colores']) > MAX_COLORES) {
            $errores['colores'] = 'Hasta ' . MAX_COLORES . ' colores por producto.';
        }
        revisar_largo($errores, 'descripcion', $v['descripcion'], 400, 'la descripción');
        revisar_largo($errores, 'etiqueta', $v['etiqueta'], 20, 'la etiqueta');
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
                    $v['nombre'], $v['categoria'], $precio, $precioAntes, json_texto($v['talles']), json_texto($v['colores']),
                    $v['descripcion'], $v['etiqueta'], (int) $v['agotado'], (int) $v['disponible'],
                ];
                if ($producto) {
                    $pdo->prepare('UPDATE productos SET nombre = ?, categoria_id = ?, precio = ?, precio_antes = ?, talles = ?, colores = ?,
                        descripcion = ?, etiqueta = ?, agotado = ?, disponible = ? WHERE id = ?')
                        ->execute(array_merge($campos, [$id]));
                } else {
                    // los nuevos van primeros en la lista
                    $orden = (int) $pdo->query('SELECT COALESCE(MIN(orden), 0) - 1 FROM productos')->fetchColumn();
                    $pdo->prepare('INSERT INTO productos (codigo, nombre, categoria_id, precio, precio_antes, talles, colores,
                        descripcion, etiqueta, agotado, disponible, orden) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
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
                    avisar('ok', $v['disponible'] ? '"' . $v['nombre'] . '" ya está en la página.' : '"' . $v['nombre'] . '" se guardó oculto.');
                }
                foreach ($problemas as $problema) {
                    avisar('error', $problema);
                }
                redirigir($problemas ? 'producto.php?id=' . $id : 'index.php#p-' . $id);
            }
        }
    }
}

/** Una fila de la lista de talles. $i es el número de fila ('__n__' en la plantilla). */
function fila_talle(string $i, array $t, bool $extra = false): string
{
    ob_start(); ?>
      <li class="item" data-item<?= $extra ? ' data-extra' : '' ?>>
        <div class="item__fila">
          <label class="sr" for="talle-<?= $i ?>">Talle</label>
          <input id="talle-<?= $i ?>" name="talles[<?= $i ?>][talle]" value="<?= e($t['talle']) ?>" maxlength="12" placeholder="Ej: M" autocomplete="off" data-talle-nombre>
          <label class="casilla casilla--agotado"><input type="checkbox" name="talles[<?= $i ?>][agotado]" value="1"<?= $t['agotado'] ? ' checked' : '' ?>> Sin stock</label>
        </div>
        <?= botones_fila('talle') ?>
      </li>
    <?php
    return (string) ob_get_clean();
}

/** Una fila de la lista de colores, con sus talles sin stock. */
function fila_color(string $i, array $c, array $talles, bool $extra = false): string
{
    ob_start(); ?>
      <li class="item" data-item<?= $extra ? ' data-extra' : '' ?>>
        <div class="item__campos">
          <div class="item__fila">
            <label class="sr" for="color-<?= $i ?>">Color</label>
            <input id="color-<?= $i ?>" name="colores[<?= $i ?>][color]" value="<?= e($c['color']) ?>" maxlength="30" placeholder="Ej: Negro" autocomplete="off">
            <label class="casilla casilla--agotado"><input type="checkbox" name="colores[<?= $i ?>][agotado]" value="1"<?= $c['agotado'] ? ' checked' : '' ?>> Sin stock (todo este color)</label>
          </div>
          <fieldset class="campo">
            <legend class="ayuda">Talles que no hay en este color</legend>
            <div class="chips" data-chips-talles data-nombre="colores[<?= $i ?>][tallesAgotados][]" data-vacio="Primero cargá los talles del producto.">
              <?php foreach ($talles as $t): ?>
                <label class="opcion"><input type="checkbox" name="colores[<?= $i ?>][tallesAgotados][]" value="<?= e($t) ?>"<?= in_array($t, $c['tallesAgotados'], true) ? ' checked' : '' ?>><span><?= e($t) ?></span></label>
              <?php endforeach; ?>
            </div>
          </fieldset>
        </div>
        <?= botones_fila('color') ?>
      </li>
    <?php
    return (string) ob_get_clean();
}

$nombresTalles = array_column($v['talles'], 'talle');
$tituloPagina = $producto ? 'Editar ' . $producto['nombre'] : 'Nuevo producto';
cabecera_admin($tituloPagina, 'productos');
?>
<div class="titulo">
  <h1><?= $producto ? 'Editar producto' : 'Nuevo producto' ?></h1>
  <p>
    <?php if ($producto && $producto['disponible']): ?>
      <a class="link" href="../#producto=<?= e(rawurlencode($producto['codigo'])) ?>" target="_blank" rel="noopener">Verlo en la página<span class="sr"> (se abre en otra pestaña)</span> ↗</a> ·
    <?php endif; ?>
    <a class="link" href="index.php">Volver a la lista</a>
  </p>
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
      <input id="nombre" name="nombre" maxlength="80" required value="<?= e($v['nombre']) ?>" placeholder="Ej: Conjunto Ámbar" aria-describedby="ayuda-nombre"<?= atributos_error($errores, 'nombre') ?>>
      <p class="ayuda" id="ayuda-nombre">Como se ve en la página.</p>
      <?= mensaje_error($errores, 'nombre') ?>
    </div>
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
    <div class="campos-2">
      <div class="campo">
        <label for="precio">Precio</label>
        <div class="con-prefijo">
          <span aria-hidden="true">$</span>
          <input id="precio" name="precio" inputmode="numeric" autocomplete="off" required value="<?= e($v['precio']) ?>" placeholder="18900"<?= atributos_error($errores, 'precio') ?>>
        </div>
        <?= mensaje_error($errores, 'precio') ?>
      </div>
      <div class="campo">
        <label for="precio_antes">Precio anterior <span class="opcional">(opcional)</span></label>
        <div class="con-prefijo">
          <span aria-hidden="true">$</span>
          <input id="precio_antes" name="precio_antes" inputmode="numeric" autocomplete="off" value="<?= e($v['precio_antes']) ?>" placeholder="Vacío si no está en oferta" aria-describedby="ayuda-antes<?= isset($errores['precio_antes']) ? ' error-precio_antes' : '' ?>"<?= isset($errores['precio_antes']) ? ' aria-invalid="true"' : '' ?>>
        </div>
        <p class="ayuda" id="ayuda-antes">Si está en oferta, el precio de antes: se ve tachado.</p>
        <?= mensaje_error($errores, 'precio_antes') ?>
      </div>
    </div>
    <div class="campo">
      <label for="descripcion">Descripción <span class="opcional">(opcional)</span></label>
      <textarea id="descripcion" name="descripcion" maxlength="400" rows="3" placeholder="Tela, detalles, cómo calza."<?= atributos_error($errores, 'descripcion') ?>><?= e($v['descripcion']) ?></textarea>
      <?= mensaje_error($errores, 'descripcion') ?>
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
      <p class="ayuda">La principal es la que se ve en el catálogo; las demás aparecen al abrir el producto. Las fotos marcadas para quitar se borran al guardar.</p>
    <?php endif; ?>
    <div class="campo">
      <label for="campo-fotos"><?= $fotos ? 'Agregar más fotos' : 'Elegir fotos' ?></label>
      <input id="campo-fotos" type="file" name="fotos[]" accept="image/jpeg,image/png,image/webp" multiple data-fotos aria-describedby="ayuda-fotos"<?= atributos_error($errores, 'fotos') ?>>
      <p class="ayuda" id="ayuda-fotos">Hasta <?= MAX_FOTOS ?> por producto. Quedan mejor las verticales. Se achican solas y se les borra la ubicación. Si no subís ninguna, se muestra un dibujo.</p>
      <?= mensaje_error($errores, 'fotos') ?>
      <div class="previas" data-previas aria-live="polite"></div>
    </div>
  </section>

  <section class="tarjeta">
    <h2>Talles y colores</h2>
    <fieldset class="campo lista-editable" id="talles" data-lista data-max="<?= MAX_TALLES ?>">
      <legend>Talles</legend>
      <p class="ayuda">Uno por talle, en orden (Ej: S, M, L o 85, 90, 95). Si se termina uno, marcá «Sin stock»: en la página se ve tachado y no se puede elegir.</p>
      <?= mensaje_error($errores, 'talles') ?>
      <ol class="items" data-items>
        <?php foreach ($v['talles'] as $i => $t): ?>
          <?= fila_talle((string) $i, $t) ?>
        <?php endforeach; ?>
        <?php for ($x = 0; $x < 3; $x++): ?>
          <?= fila_talle((string) (count($v['talles']) + $x), ['talle' => '', 'agotado' => false], true) ?>
        <?php endfor; ?>
      </ol>
      <template data-plantilla><?= fila_talle('__n__', ['talle' => '', 'agotado' => false]) ?></template>
      <?= boton_agregar('Agregar talle') ?>
    </fieldset>

    <fieldset class="campo lista-editable" id="colores" data-lista data-max="<?= MAX_COLORES ?>">
      <legend>Colores</legend>
      <p class="ayuda">Uno por color. Si el nombre es un color conocido (rosa, negro, nude, lila…) se ve la muestrita del color. Cada color tiene su propio stock: marcá los talles que no hay en ese color y en la página se ven tachados.</p>
      <?= mensaje_error($errores, 'colores') ?>
      <ol class="items" data-items>
        <?php foreach ($v['colores'] as $i => $c): ?>
          <?= fila_color((string) $i, $c, $nombresTalles) ?>
        <?php endforeach; ?>
        <?php for ($x = 0; $x < 2; $x++): ?>
          <?= fila_color((string) (count($v['colores']) + $x), ['color' => '', 'agotado' => false, 'tallesAgotados' => []], $nombresTalles, true) ?>
        <?php endfor; ?>
      </ol>
      <template data-plantilla><?= fila_color('__n__', ['color' => '', 'agotado' => false, 'tallesAgotados' => []], []) ?></template>
      <?= boton_agregar('Agregar color') ?>
    </fieldset>
  </section>

  <section class="tarjeta">
    <h2>En la página</h2>
    <div class="campo">
      <label for="etiqueta">Etiqueta sobre la foto <span class="opcional">(opcional)</span></label>
      <input id="etiqueta" name="etiqueta" maxlength="20" list="etiquetas" value="<?= e($v['etiqueta']) ?>" placeholder="Ej: Nuevo" aria-describedby="ayuda-etiqueta"<?= isset($errores['etiqueta']) ? ' aria-invalid="true"' : '' ?>>
      <datalist id="etiquetas">
        <?php foreach (ETIQUETAS_SUGERIDAS as $et): ?><option value="<?= e($et) ?>"><?php endforeach; ?>
      </datalist>
      <p class="ayuda" id="ayuda-etiqueta">Ej: Nuevo, Oferta, Últimos. Si dice «Oferta», se ve en fucsia.</p>
      <?= mensaje_error($errores, 'etiqueta') ?>
    </div>
    <label class="interruptor">
      <input type="checkbox" name="agotado" value="1"<?= $v['agotado'] ? ' checked' : '' ?>>
      <span><strong>Sin stock (todo el producto)</strong><small>Se sigue viendo en la página, con la etiqueta «Sin stock», pero no se puede pedir.</small></span>
    </label>
    <label class="interruptor">
      <input type="checkbox" name="disponible" value="1"<?= $v['disponible'] ? ' checked' : '' ?>>
      <span><strong>Mostrar en la página</strong><small>Destildalo para que no se vea: el producto queda guardado.</small></span>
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
    <p class="ayuda">Si solo no lo tenés por ahora, mejor marcalo sin stock o destildá «Mostrar en la página».</p>
  </form>
<?php endif; ?>
<?php pie_admin();
