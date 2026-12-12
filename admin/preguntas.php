<?php
require __DIR__ . '/../includes/admin.php';
exigir_login();

const MAX_PREGUNTAS = 20;

$preguntas = array_map(function ($p) {
    return ['pregunta' => (string) ($p['pregunta'] ?? ''), 'respuesta' => (string) ($p['respuesta'] ?? '')];
}, preguntas());
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $preguntas = [];
    foreach (lista_post('preguntas') as $fila) {
        $p = ['pregunta' => dato_fila($fila, 'pregunta'), 'respuesta' => dato_fila($fila, 'respuesta')];
        if ($p['pregunta'] === '' && $p['respuesta'] === '') {
            continue;
        }
        if ($p['pregunta'] === '' || $p['respuesta'] === '') {
            $errores['preguntas'] = 'Cada pregunta necesita su respuesta (y al revés).';
        }
        revisar_largo($errores, 'preguntas', $p['pregunta'], 120, 'la pregunta «' . $p['pregunta'] . '»');
        revisar_largo($errores, 'preguntas', $p['respuesta'], 600, 'la respuesta a «' . $p['pregunta'] . '»');
        $preguntas[] = $p;
    }
    if (count($preguntas) > MAX_PREGUNTAS) {
        $errores['preguntas'] = 'Hasta ' . MAX_PREGUNTAS . ' preguntas.';
    }
    if (!$errores) {
        guardar_ajuste('preguntas', $preguntas);
        avisar('ok', 'Se guardaron las preguntas frecuentes.');
        redirigir('preguntas.php');
    }
}

function fila_pregunta(string $i, array $p, bool $extra = false): string
{
    ob_start(); ?>
      <li class="item" data-item<?= $extra ? ' data-extra' : '' ?>>
        <div class="item__campos">
          <div class="campo">
            <label for="pregunta-<?= $i ?>">Pregunta</label>
            <input id="pregunta-<?= $i ?>" name="preguntas[<?= $i ?>][pregunta]" value="<?= e($p['pregunta']) ?>" maxlength="120" placeholder="Ej: ¿Hacen envíos?">
          </div>
          <div class="campo">
            <label for="respuesta-<?= $i ?>">Respuesta</label>
            <textarea id="respuesta-<?= $i ?>" name="preguntas[<?= $i ?>][respuesta]" maxlength="600" rows="3"><?= e($p['respuesta']) ?></textarea>
          </div>
        </div>
        <?= botones_fila('pregunta') ?>
      </li>
    <?php
    return (string) ob_get_clean();
}

cabecera_admin('Preguntas frecuentes', 'preguntas');
?>
<div class="titulo">
  <h1>Preguntas frecuentes</h1>
  <a class="link" href="../#preguntas" target="_blank" rel="noopener">Verlas en la página<span class="sr"> (se abre en otra pestaña)</span> ↗</a>
</div>

<?php if ($errores): ?>
  <div class="aviso aviso--error" role="alert">
    <p><strong>No se guardó. Revisá esto:</strong></p>
    <ul><?php foreach ($errores as $mensaje): ?><li><?= e($mensaje) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<form method="post" class="formulario" data-cambios novalidate>
  <?= campo_csrf() ?>
  <section class="tarjeta lista-editable" id="preguntas" data-lista data-max="<?= MAX_PREGUNTAS ?>">
    <p class="ayuda">Se ven en este orden, como un acordeón: la clienta toca la pregunta y se abre la respuesta.</p>
    <ol class="items" data-items>
      <?php foreach ($preguntas as $i => $p): ?>
        <?= fila_pregunta((string) $i, $p) ?>
      <?php endforeach; ?>
      <?php for ($x = 0; $x < 2; $x++): ?>
        <?= fila_pregunta((string) (count($preguntas) + $x), ['pregunta' => '', 'respuesta' => ''], true) ?>
      <?php endfor; ?>
    </ol>
    <template data-plantilla><?= fila_pregunta('__n__', ['pregunta' => '', 'respuesta' => '']) ?></template>
    <?= boton_agregar('Agregar pregunta') ?>
  </section>

  <div class="acciones-form">
    <button class="btn btn--primario" type="submit" data-guardar>Guardar preguntas</button>
  </div>
</form>
<?php pie_admin();
