# BEL INTIMMA: página web (PHP + MySQL)

La tienda ahora corre en tu propio servidor. Los productos, las fotos, las categorías y los datos de contacto se guardan en una base de datos MySQL y se cargan desde un panel con usuario y contraseña (`/admin`). Ya no hace falta editar archivos ni usar Netlify.

## Qué hay en la carpeta

| Archivo o carpeta | Para qué es |
|---|---|
| `index.php` | La tienda. Los textos fijos (portada, pagos, guía de talles) se editan acá. |
| `admin/` | El panel: productos, fotos, categorías, WhatsApp, redes y contraseña. |
| `instalar.php` | Crea las tablas y tu usuario. Se usa una sola vez y se borra solo. |
| `includes/` | Configuración (`config.php`, que se arma a partir de `config.ejemplo.php`) y código compartido. No se puede abrir desde el navegador. |
| `includes/datos-iniciales.json` | Los 8 productos de muestra que carga el instalador (era `productos.json`). |
| `img/productos/` | Donde se guardan las fotos que subís desde el panel. |
| `.taste-skill/` | Archivos de trabajo del diseño. **No hace falta subirla.** |

## Qué necesita el servidor

- PHP 7.4 o más nuevo, con la extensión `pdo_mysql`. Con `gd` las fotos se achican solas en el servidor; con `exif` se enderezan las que vienen giradas.
- MySQL 5.6 o más nuevo, o MariaDB 10 o más nuevo.
- Apache (lo normal en cPanel y la mayoría de los hostings). Si usás Nginx, mirá más abajo.

## Subirla a tu servidor

1. **Creá la base de datos.** En cPanel: "Bases de datos MySQL". Creá una base, creá un usuario con contraseña y agregá el usuario a la base con *todos los privilegios*. Anotá los cuatro datos: servidor (casi siempre `localhost`), nombre de la base, usuario y contraseña. En cPanel el nombre de la base y del usuario llevan adelante tu usuario del hosting, por ejemplo `micuenta_belintimma`.
2. **Armá `includes/config.php`:** copiá `includes/config.ejemplo.php` con el nombre `config.php` y completalo con esos datos. (`config.php` no está en GitHub a propósito, porque tiene tus contraseñas.)
3. **Subí los archivos** a la carpeta del dominio (en cPanel, `public_html`) con el Administrador de archivos o por FTP. Subí todo menos `.taste-skill/`. Fijate de subir también los archivos `.htaccess`: algunos programas de FTP los esconden porque empiezan con punto.
4. **Permisos:** la carpeta `img/productos` tiene que poder escribirse. En la mayoría de los hostings ya está bien así (755). Si al subir una foto el panel dice que no puede guardarla, ponele 775.
5. **Abrí `https://tudominio.com.ar/instalar.php`.** Revisá que la lista de requisitos esté en verde. Poné la contraseña de la base de datos (la de `config.php`: así nadie más puede instalarla antes que vos), elegí usuario y contraseña para el panel (mínimo 8 caracteres), poné el número de WhatsApp y tocá Instalar. El instalador se borra solo; si te dice que no pudo, borrá `instalar.php` a mano.
6. **Entrá a `https://tudominio.com.ar/admin/`** con ese usuario.
7. Opcional: en `includes/config.php` poné en `url_sitio` la dirección final (ej. `https://belintimma.com.ar`) para que la vista previa al compartir el link en WhatsApp salga siempre con foto.

Las direcciones viejas (`index.html`, `creditos.html`) redirigen solas a las nuevas.

## Usar el panel

- **Agregar un producto:** Productos → Agregar producto. Nombre, categoría, precio, talles (tocás los que hay), colores separados por coma y fotos. Las fotos se pueden sacar o elegir desde el celular: se achican antes de subir, así que no importa que pesen mucho.
- **Fotos:** la *Principal* es la que se ve en el catálogo; el resto aparece al tocarla. Para cambiar una foto, marcá *Quitar* en la vieja y subí la nueva.
- **Sin stock:** desde la lista, con el botón "Marcar sin stock". El producto se ve en gris y no se puede agregar al pedido. "Volvió el stock" lo deshace.
- **Esconder sin borrar:** en la ficha del producto, destildá "Mostrar en la tienda".
- **Orden:** con las flechas ↑ ↓ de la lista. Los productos nuevos aparecen primero.
- **Categorías:** se crean, se renombran y se ordenan en Categorías. Una categoría solo se puede borrar si no tiene productos. Las que no tienen productos a la vista no aparecen en la tienda.
- **Ajustes:** nombre de la tienda, WhatsApp (ahí llegan los pedidos), Instagram, TikTok y tu contraseña. El botón "Probar el número guardado" abre WhatsApp para confirmar que es el tuyo.

## Copias de seguridad

Hacé una de vez en cuando, y siempre antes de cambios grandes:

- **Base de datos:** phpMyAdmin → elegí la base → Exportar → Rápido → SQL.
- **Fotos:** descargá la carpeta `img/productos`.

## Si te olvidás la contraseña

1. En phpMyAdmin abrí la tabla `usuarios` y vaciala (Operaciones → Vaciar la tabla, o borrá la fila).
2. Subí de nuevo `instalar.php` y abrilo: como no hay usuarios, te deja crear uno nuevo.
3. Destildá "Cargar los productos de muestra". Tus productos no se tocan.

Después de 5 contraseñas mal puestas seguidas, el panel no deja entrar desde esa conexión por 15 minutos.

## Actualizar la página más adelante

Cuando subas archivos nuevos, **no pises `includes/config.php`** (tiene la contraseña de la base) ni la carpeta `img/productos` (tiene las fotos). No hace falta volver a instalar nada.

## Si tu servidor usa Nginx

Nginx no lee los `.htaccess`. Agregá esto dentro del bloque `server` (además de la configuración de PHP-FPM que ya tengas):

```nginx
index index.php;
location ^~ /includes/ { deny all; }
location ~ /\.(?!well-known) { deny all; }
location = /LEEME.md { deny all; }
location ^~ /img/productos/ { location ~ \.php$ { deny all; } }
location = /index.html { return 301 /; }
location = /creditos.html { return 301 /creditos.php; }
```

## Probarla en tu compu

Instalá [XAMPP](https://www.apachefriends.org/es/) o [Laragon](https://laragon.org/), copiá la carpeta dentro de `htdocs` (o `www`), creá una base en phpMyAdmin (`http://localhost/phpmyadmin`), completá `includes/config.php` (en XAMPP el usuario es `root` sin contraseña) y abrí `http://localhost/CamillaPagina/instalar.php`. Para ver los errores de PHP en pantalla mientras probás, poné `'mostrar_errores' => true` en `config.php`, y acordate de volverlo a `false` antes de subirla.

## Antes de publicar

- Reemplazá `img/logo.png` por tu logo original en buena calidad (cuadrado, mínimo 200×200).
- Cambiá los productos de muestra por los tuyos desde el panel. Las fotos de muestra (`img/fotos/`) se usan también en la portada, en pagos y en la guía de talles: para cambiar esas, reemplazá los archivos o editá `index.php`.
- Borrá las capturas de pantalla de `img/`.
- Cuando ya no uses fotos de muestra, sacá el link "Fotos de muestra vía Wikimedia Commons" del pie de `index.php`.
