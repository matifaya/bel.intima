<?php
require __DIR__ . '/../includes/admin.php';
exigir_login();

const MAX_TABLAS = 6;
const MAX_COLUMNAS = 6;
const MAX_FILAS = 20;

$guia = guia_talles();
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $nota = limpiar_texto($_POST['nota'] ?? '');
    revisar_largo($errores, 'nota', $nota, 300, 'el texto de ayuda');

    $tablas = [];
    foreach (lista_post('tablas') as $n => $t) {
        if (!is_array($t) || !empty($t['borrar'])) {
            continue;
        }
        $titulo = dato_fila($t, 'titulo');
        // columnas usadas: las que tienen título (en el orden de la pantalla)
        $cols = [];
        foreach (array_slice(array_values((array) ($t['columnas'] ?? [])), 0, MAX_COLUMNAS) as $j => $col) {
            $col = is_scalar($col) ? limpiar_texto($col) : '';
            if ($col !== '') {
                $cols[$j] = $col;
                revisar_largo($errores, 'tabla-' . $n, $col, 30, 'la columna «' . $col . '»');
            }
        }
        $filas = [];
        foreach (array_values((array) ($t['filas'] ?? [])) as $f) {
            $talle = dato_fila($f, 'talle');
            $medidas = array_values((array) ($f['medidas'] ?? []));
            $hayMedidas = false;
            $fila = [];
            foreach ($cols as $j => $col) {
                $m = isset($medidas[$j]) && is_scalar($medidas[$j]) ? limpiar_texto($medidas[$j]) : '';
                $hayMedidas = $hayMedidas || $m !== '';
                revisar_largo($errores, 'tabla-' . $n, $m, 30, 'la medida «' . $m . '»');
                // la página saltea los casilleros vacíos y correría las medidas: va un guion
                $fila[] = $m !== '' ? $m : '-';
            }
            if ($talle === '' && !$hayMedidas) {
                continue;
            }
            if ($talle === '') {
                $errores['tabla-' . $n] = 'En «' . ($titulo !== '' ? $titulo : 'la tabla ' . ($n + 1)) . '» hay una fila con medidas pero sin talle.';
            }
            revisar_largo($errores, 'tabla-' . $n, $talle, 12, 'el talle «' . $talle . '»');
            $filas[] = ['talle' => $talle, 'medidas' => $fila];
        }
        if ($titulo === '' && !$cols && !$filas) {
            continue; // tabla vacía
        }
        if ($titulo === '') {
            $errores['tabla-' . $n] = 'Ponele un título a cada tabla (ej: Corpiños con aro).';
        }
        revisar_largo($errores, 'tabla-' . $n, $titulo, 60, 'el título «' . $titulo . '»');
        if (!$filas) {
            $errores['tabla-' . $n] = 'La tabla «' . $titulo . '» no tiene talles: cargá al menos uno (o marcá «Borrar esta tabla»).';
        } elseif (count($filas) > MAX_FILAS) {
            $errores['tabla-' . $n] = 'Hasta ' . MAX_FILAS . ' talles por tabla.';
        }
        $tablas[] = ['titulo' => $titulo, 'columnas' => array_values($cols), 'filas' => $filas];
    }
    if (count($tablas) > MAX_TABLAS) {
        $errores['tablas'] = 'Hasta ' . MAX_TABLAS . ' tablas.';
    }
    $guia = ['nota' => $nota, 'tablas' => $tablas];

    if (!$errores) {
        guardar_ajuste('talles', $guia);
        avisar('ok', 'Se guardó la guía de talles.');
        redirigir('talles.php');
    }
}

/** Una fila de la tabla: talle + una medida por columna. */
function fila_medidas(string $t, string $i, array $f, bool $extra = false): string
{
    ob_start(); ?>
      <tr data-item<?= $extra ? ' data-extra' : '' ?>>
        <td class="col-talle"><input name="tablas[<?= $t ?>][filas][<?= $i ?>][talle]" value="<?= e($f['talle']) ?>" maxlength="12" aria-label="Talle" placeholder="Talle"></td>
        <?php for ($j = 0; $j < MAX_COLUMNAS; $j++): ?>
          <td><input name="tablas[<?= $t ?>][filas][<?= $i ?>][medidas][<?= $j ?>]" value="<?= e($f['medidas'][$j] ?? '') ?>" maxlength="30" aria-label="Medida <?= $j + 1 ?>"></td>
        <?php endfor; ?>
        <td><?= botones_fila('talle') ?></td>
      </tr>
    <?php
    return (string) ob_get_clean();
}

/** Una tabla de talles completa. */
function tabla_talles(int $n, array $tabla, array $errores): string
{
    $nuevo = $tabla['titulo'] === '' && !$tabla['filas'];
    $t = (string) $n;
    ob_start(); ?>
    <fieldset class="tabla-talles" id="tabla-<?= $n ?>">
      <legend><?= $nuevo ? 'Tabla nueva' : e($tabla['titulo']) ?></legend>
      <?= mensaje_error($errores, 'tabla-' . $n) ?>
      <div class="campo">
        <label for="tabla-<?= $n ?>-titulo">Título de la tabla</label>
        <input id="tabla-<?= $n ?>-titulo" name="tablas[<?= $t ?>][titulo]" value="<?= e($tabla['titulo']) ?>" maxlength="60" placeholder="Ej: Corpiños con aro">
      </div>
      <p class="ayuda">Arriba van los títulos de las columnas, sin contar «Talle» (va siempre primero). Ej: Busto, Cintura, Cadera. Después, un renglón por talle con sus medidas en el mismo orden (Ej: 82–88 cm).</p>
      <div class="lista-editable" data-lista data-max="<?= MAX_FILAS ?>">
        <div class="grilla-wrap">
          <table class="grilla">
            <thead>
              <tr>
                <th scope="col">Talle</th>
                <?php for ($j = 0; $j < MAX_COLUMNAS; $j++): ?>
                  <th scope="col"><input name="tablas[<?= $t ?>][columnas][<?= $j ?>]" value="<?= e($tabla['columnas'][$j] ?? '') ?>" maxlength="30" aria-label="Título de la columna <?= $j + 1 ?>" placeholder="Columna <?= $j + 1 ?>"></th>
                <?php endfor; ?>
                <th><span class="sr">Mover o quitar</span></th>
              </tr>
            </thead>
            <tbody data-items>
              <?php foreach ($tabla['filas'] as $i => $f): ?>
                <?= fila_medidas($t, (string) $i, $f) ?>
              <?php endforeach; ?>
              <?php for ($x = 0; $x < ($nuevo ? 5 : 2); $x++): ?>
                <?= fila_medidas($t, (string) (count($tabla['filas']) + $x), ['talle' => '', 'medidas' => []], true) ?>
              <?php endfor; ?>
            </tbody>
          </table>
        </div>
        <template data-plantilla><?= fila_medidas($t, '__n__', ['talle' => '', 'medidas' => []]) ?></template>
        <?= boton_agregar('Agregar talle') ?>
      </div>
      <?php if (!$nuevo): ?>
        <label class="casilla"><input type="checkbox" name="tablas[<?= $t ?>][borrar]" value="1"> Borrar esta tabla al guardar</label>
      <?php endif; ?>
    </fieldset>
    <?php
    return (string) ob_get_clean();
}

cabecera_admin('Guía de talles', 'talles');
?>
<div class="titulo">
  <h1>Guía de talles</h1>
  <a class="link" href="../#talles" target="_blank" rel="noopener">Verla en la página<span class="sr"> (se abre en otra pestaña)</span> ↗</a>
</div>

<?php if ($errores): ?>
  <div class="aviso aviso--error" role="alert">
    <p><strong>No se guardó. Revisá esto:</strong></p>
    <ul>
      <?php foreach ($errores as $campo => $mensaje): ?>
        <li><a href="#<?= e($campo) ?>"><?= e($mensaje) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" class="formulario" data-cambios novalidate>
  <?= campo_csrf() ?>
  <section class="tarjeta">
    <div class="campo">
      <label for="nota">Texto de ayuda <span class="opcional">(opcional)</span></label>
      <textarea id="nota" name="nota" maxlength="300" rows="3"<?= atributos_error($errores, 'nota') ?>><?= e($guia['nota']) ?></textarea>
      <?= mensaje_error($errores, 'nota') ?>
    </div>
  </section>

  <section class="tarjeta" id="tablas">
    <h2>Tablas</h2>
    <?= mensaje_error($errores, 'tablas') ?>
    <?php foreach ($guia['tablas'] as $n => $tabla): ?>
      <?= tabla_talles($n, [
          'titulo'   => (string) ($tabla['titulo'] ?? ''),
          'columnas' => array_values((array) ($tabla['columnas'] ?? [])),
          'filas'    => array_values((array) ($tabla['filas'] ?? [])),
      ], $errores) ?>
    <?php endforeach; ?>
    <?php if (count($guia['tablas']) < MAX_TABLAS): ?>
      <details<?= $guia['tablas'] ? '' : ' open' ?>>
        <summary class="link">Agregar otra tabla</summary>
        <?= tabla_talles(count($guia['tablas']), ['titulo' => '', 'columnas' => [], 'filas' => []], $errores) ?>
      </details>
    <?php endif; ?>
  </section>

  <div class="acciones-form">
    <button class="btn btn--primario" type="submit" data-guardar>Guardar la guía</button>
  </div>
</form>
<?php pie_admin();
