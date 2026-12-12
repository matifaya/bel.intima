<?php
/*
 * BEL INTIMMA: configuración del servidor (ejemplo).
 *
 * Copiá este archivo con el nombre config.php (en esta misma carpeta) y completalo.
 * config.php no se sube a GitHub porque tiene tus contraseñas.
 *
 * Completá los datos de la base de datos MySQL o MariaDB. Te los da tu hosting
 * (en cPanel: "Bases de datos MySQL") o los creaste vos en tu servidor.
 *
 * Cuando actualices la página subiendo archivos nuevos, no pises este archivo
 * en el servidor: tiene tus contraseñas.
 */
return [
    // Base de datos
    'db_host'    => 'localhost',
    'db_puerto'  => 3306,
    'db_nombre'  => 'belintimma',
    'db_usuario' => 'belintimma',
    'db_clave'   => 'CAMBIAR-ESTA-CLAVE',

    // Dirección pública de la página, sin barra final. Ej.: 'https://belintimma.com.ar'
    // Se usa para la foto de vista previa en WhatsApp. Si la dejás vacía se detecta sola.
    'url_sitio'  => '',

    // Zona horaria
    'zona_horaria' => 'America/Argentina/Buenos_Aires',

    // Poné true solo mientras estás probando: muestra los errores de PHP en pantalla.
    'mostrar_errores' => false,
];
