<?php
require __DIR__ . '/../includes/admin.php';
exigir_login();

$definicion = json_decode((string) file_get_contents(RAIZ . '/includes/textos-campos.json'), true);
$secciones = is_array($definicion) ? $definicion['secciones'] : [];
$idSeccion = (string) ($_GET['seccion'] ?? '');
$seccion = null;
foreach ($secciones as $s) {
    if ($s['id'] === $idSeccion) {
        $seccion = $s;
    }
}
if ($idSeccion !== '' && !$seccion) {
    redirigir('textos.php');
}

/** Las {variables} de un texto: "{n} productos" -> ["{n}"] */
function variables_de(string $texto): array
{
    preg_match_all('/\{[a-zñ]+\}/iu', $texto, $m);
    return array_values(array_unique($m[0]));
}

$errores = [];
if ($seccion) {
    $originales = datos_iniciales()['textos'][$seccion['id']] ?? [];
    $valores = textos()[$seccion['id']] ?? [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verificar_csrf();
        if (($_POST['accion'] ?? '') === 'restaurar') {
            db()->prepare('DELETE FROM ajustes WHERE clave = ?')->execute(['textos.' . $seccion['id']]);
            avisar('ok', 'Volvieron los textos originales de «' . $seccion['titulo'] . '».');
            redirigir('textos.php?seccion=' . rawurlencode($seccion['id']));
        }

        $faltanVariables = [];
        $enviados = is_array($_POST['t'] ?? null) ? $_POST['t'] : [];
        foreach ($seccion['campos'] as $c) {
            $clave = $c['clave'];
            if ($c['tipo'] === 'list') {
                // la lista de pasos de «Cómo comprar»
                $lista = [];
                foreach (lista_post('lista_' . $clave) as $fila) {
                    $paso = ['titulo' => dato_fila($fila, 'titulo'), 'texto' => dato_fila($fila, 'texto')];
                    if ($paso['titulo'] === '' && $paso['texto'] === '') {
                        continue;
                    }
                    if ($paso['titulo'] === '') {
                        $errores[$clave] = 'Cada paso necesita un título.';
                    }
                    revisar_largo($errores, $clave, $paso['titulo'], 60, 'el título «' . $paso['titulo'] . '»');
                    revisar_largo($errores, $clave, $paso['texto'], 300, 'el texto de «' . $paso['titulo'] . '»');
                    $lista[] = $paso;
                }
                if (!$lista) {
                    $errores[$clave] = 'Tiene que haber al menos un paso.';
                } elseif (count($lista) > (int) ($c['maxItems'] ?? 8)) {
                    $errores[$clave] = 'Hasta ' . (int) ($c['maxItems'] ?? 8) . ' pasos.';
                }
                $valores[$clave] = $lista;
                continue;
            }
            $texto = is_scalar($enviados[$clave] ?? null) ? limpiar_texto($enviados[$clave]) : '';
            revisar_largo($errores, $clave, $texto, (int) ($c['max'] ?? 160), 'el texto «' . $c['etiqueta'] . '»');
            $valores[$clave] = $texto;
            $faltan = array_diff(variables_de((string) ($originales[$clave] ?? '')), variables_de($texto));
            if ($faltan) {
                $faltanVariables[] = '«' . $c['etiqueta'] . '» (' . implode(' ', $faltan) . ')';
            }
        }

        if (!$errores) {
            guardar_ajuste('textos.' . $seccion['id'], $valores);
            avisar('ok', 'Se guardaron los textos de «' . $seccion['titulo'] . '».');
            if ($faltanVariables) {
                avisar('info', 'Ojo: a estos textos les sacaste palabras entre llaves, que se reemplazan solas por un dato: '
                    . implode(', ', $faltanVariables) . '. Si fue sin querer, volvé a ponerlas.');
            }
            redirigir('textos.php?seccion=' . rawurlencode($seccion['id']));
        }
    }
}

function fila_paso(string $clave, string $i, array $p, bool $extra = false): string
{
    $campo = 'lista_' . $clave;
    ob_start(); ?>
      <li class="item" data-item<?= $extra ? ' data-extra' : '' ?>>
        <div class="item__campos">
          <div class="campo">
            <label for="paso-<?= $i ?>-titulo">Título</label>
            <input id="paso-<?= $i ?>-titulo" name="<?= $campo ?>[<?= $i ?>][titulo]" value="<?= e($p['titulo'] ?? '') ?>" maxlength="60">
          </div>
          <div class="campo">
            <label for="paso-<?= $i ?>-texto">Texto</label>
            <textarea id="paso-<?= $i ?>-texto" name="<?= $campo ?>[<?= $i ?>][texto]" maxlength="300" rows="2"><?= e($p['texto'] ?? '') ?></textarea>
          </div>
        </div>
        <?= botones_fila('paso') ?>
      </li>
    <?php
    return (string) ob_get_clean();
}

cabecera_admin($seccion ? $seccion['titulo'] : 'Textos de la página', 'textos');

if (!$seccion): ?>
<div class="titulo">
  <h1>Textos de la página</h1>
</div>
<p class="intro">Todos los textos de la página, por sección. Las palabras entre llaves, como {producto} o {n}, se reemplazan solas por el dato que corresponde: dejalas tal cual.</p>
<ul class="secciones">
  <?php foreach ($secciones as $s): ?>
    <li><a href="textos.php?seccion=<?= e(rawurlencode($s['id'])) ?>"><strong><?= e($s['titulo']) ?></strong><small><?= count($s['campos']) ?> textos</small></a></li>
  <?php endforeach; ?>
</ul>
<?php else: ?>
<div class="titulo">
  <h1><?= e($seccion['titulo']) ?></h1>
  <a class="link" href="textos.php">Todas las secciones</a>
</div>
<p class="intro">Las palabras entre llaves, como {producto} o {n}, se reemplazan solas por el dato que corresponde: dejalas tal cual.</p>

<?php if ($errores): ?>
  <div class="aviso aviso--error" role="alert">
    <p><strong>No se guardó. Revisá esto:</strong></p>
    <ul>
      <?php foreach ($errores as $campo => $mensaje): ?>
        <li><a href="#t-<?= e($campo) ?>"><?= e($mensaje) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" class="formulario" data-cambios novalidate>
  <?= campo_csrf() ?>
  <section class="tarjeta">
    <?php foreach ($seccion['campos'] as $c):
        $clave = $c['clave'];
        $id = 't-' . $clave;
        $valor = $valores[$clave] ?? '';
        $original = $originales[$clave] ?? '';
        $ayudas = trim(($c['ayuda'] ?? '') !== '' ? $id . '-ayuda' : '');
    ?>
      <?php if ($c['tipo'] === 'list'): ?>
        <fieldset class="campo lista-editable" id="<?= e($id) ?>" data-lista data-max="<?= (int) ($c['maxItems'] ?? 8) ?>" data-min="1">
          <legend><?= e($c['etiqueta']) ?></legend>
          <?php if (!empty($c['ayuda'])): ?><p class="ayuda"><?= e($c['ayuda']) ?></p><?php endif; ?>
          <?= mensaje_error($errores, $clave) ?>
          <ol class="items" data-items>
            <?php foreach ((array) $valor as $i => $p): ?>
              <?= fila_paso($clave, (string) $i, (array) $p) ?>
            <?php endforeach; ?>
            <?= fila_paso($clave, (string) count((array) $valor), [], true) ?>
          </ol>
          <template data-plantilla><?= fila_paso($clave, '__n__', []) ?></template>
          <?= boton_agregar('Agregar paso') ?>
        </fieldset>
      <?php else: ?>
        <div class="campo">
          <label for="<?= e($id) ?>"><?= e($c['etiqueta']) ?></label>
          <?php if ($c['tipo'] === 'text'): ?>
            <textarea id="<?= e($id) ?>" name="t[<?= e($clave) ?>]" maxlength="<?= (int) $c['max'] ?>" rows="3"<?= $ayudas ? ' aria-describedby="' . e($ayudas) . '"' : '' ?><?= isset($errores[$clave]) ? ' aria-invalid="true"' : '' ?>><?= e($valor) ?></textarea>
          <?php else: ?>
            <input id="<?= e($id) ?>" name="t[<?= e($clave) ?>]" value="<?= e($valor) ?>" maxlength="<?= (int) $c['max'] ?>"<?= $ayudas ? ' aria-describedby="' . e($ayudas) . '"' : '' ?><?= isset($errores[$clave]) ? ' aria-invalid="true"' : '' ?>>
          <?php endif; ?>
          <?php if (!empty($c['ayuda'])): ?><p class="ayuda" id="<?= e($id) ?>-ayuda"><?= e($c['ayuda']) ?></p><?php endif; ?>
          <?php if (is_string($original) && $original !== $valor): ?><p class="original">Original: <q><?= e($original) ?></q></p><?php endif; ?>
          <?= mensaje_error($errores, $clave) ?>
        </div>
      <?php endif; ?>
    <?php endforeach; ?>
  </section>
  <div class="acciones-form">
    <button class="btn btn--primario" type="submit" data-guardar>Guardar textos</button>
    <a class="btn" href="textos.php">Volver</a>
  </div>
</form>

<form method="post" class="zona-peligro" data-confirmar="¿Volver a los textos originales de «<?= e($seccion['titulo']) ?>»? Se pierden los cambios de esta sección.">
  <?= campo_csrf() ?>
  <input type="hidden" name="accion" value="restaurar">
  <button class="btn btn--chico" type="submit">Volver a los textos originales de esta sección</button>
</form>
<?php endif; ?>
<?php pie_admin();
