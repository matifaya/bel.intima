<?php
require __DIR__ . '/../includes/admin.php';

if (usuario_actual()) {
    redirigir('index.php');
}

$error = '';
$usuario = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $usuario = limpiar_texto($_POST['usuario'] ?? '');
    $clave = (string) ($_POST['clave'] ?? '');

    if (login_bloqueado()) {
        $error = 'Hubo muchos intentos fallidos. Esperá ' . MINUTOS_BLOQUEO . ' minutos y probá de nuevo.';
    } else {
        $c = db()->prepare('SELECT id, clave_hash FROM usuarios WHERE usuario = ?');
        $c->execute([$usuario]);
        $fila = $c->fetch();

        if ($fila && password_verify($clave, $fila['clave_hash'])) {
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = (int) $fila['id'];
            unset($_SESSION['csrf']);
            borrar_intentos();
            if (password_needs_rehash($fila['clave_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE usuarios SET clave_hash = ? WHERE id = ?')
                    ->execute([password_hash($clave, PASSWORD_DEFAULT), $fila['id']]);
            }
            redirigir('index.php');
        }
        if (!$fila) {
            // compara igual contra una clave falsa, para que no se note si el usuario existe
            password_verify($clave, '$2y$10$' . str_repeat('a', 53));
        }
        anotar_intento_fallido();
        $error = 'El usuario o la contraseña no coinciden.';
    }
}

cabecera_admin('Entrar');
?>
<section class="entrar">
  <h1>Entrar al panel</h1>
  <?php if ($error): ?>
    <p class="aviso aviso--error" role="alert"><?= e($error) ?></p>
  <?php endif; ?>
  <form method="post" class="tarjeta formulario">
    <?= campo_csrf() ?>
    <div class="campo">
      <label for="usuario">Usuario</label>
      <input id="usuario" name="usuario" autocomplete="username" autocapitalize="none" spellcheck="false" required value="<?= e($usuario) ?>"<?= $usuario === '' ? ' autofocus' : '' ?>>
    </div>
    <div class="campo">
      <label for="clave">Contraseña</label>
      <input id="clave" type="password" name="clave" autocomplete="current-password" required<?= $usuario !== '' ? ' autofocus' : '' ?>>
    </div>
    <button class="btn btn--primario btn--ancho" type="submit">Entrar</button>
  </form>
  <p class="nota"><a href="../">Volver a la tienda</a></p>
</section>
<?php pie_admin();
