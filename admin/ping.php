<?php
// admin.js llama a esta página cada unos minutos para que la sesión no se cierre
// mientras el panel está abierto (por ejemplo, mientras cargás un producto con calma).
require __DIR__ . '/../includes/admin.php';

http_response_code(usuario_actual() ? 204 : 401);
