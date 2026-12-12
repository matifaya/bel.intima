# Bel Intimma: página web (PHP + MySQL)

Es **la misma página que estaba en Netlify** (mismo diseño, mismos textos, mismo carrito y pedido por WhatsApp), pero ahora corre en tu propio servidor. Los productos, las fotos, el stock, los datos de la tienda y todos los textos se guardan en una base de datos MySQL y se cambian desde el panel (`/admin`), con usuario y contraseña. Un cambio se ve en la página al instante: no hay que esperar a que se publique.

## Qué hay en la carpeta

| Archivo o carpeta | Para qué es |
|---|---|
| `index.php` | La página. Arma `includes/pagina.html` con los textos guardados en la base. |
| `datos.php` | Los productos y datos de la tienda que usa `js/app.js` (antes era `js/datos.js`). |
| `css/`, `js/`, `fonts/`, `img/` | El diseño y el funcionamiento de la página, igual que en Netlify. |
| `img/productos/` | Las fotos de los productos: las que ya tenía la página y las que subas desde el panel. |
| `admin/` | El panel: productos, categorías, datos de la tienda, guía de talles, preguntas y textos. |
| `instalar.php` | Crea las tablas, carga lo que tenía la página y crea tu usuario. Se usa una sola vez y se borra solo. |
| `includes/` | Configuración (`config.php`, que se arma a partir de `config.ejemplo.php`) y código compartido. No se puede abrir desde el navegador. |
| `includes/datos-iniciales.json` | Lo que tenía la página en Netlify (rama `main`, carpeta `datos/`): los 10 productos, categorías, datos de la tienda, talles, preguntas y textos. Lo carga el instalador. |
| `DESIGN.md` | El sistema de diseño de la página (colores, letras, componentes). |
| `.taste-skill/` | Archivos de trabajo. **No hace falta subirla.** |

## Qué necesita el servidor

- PHP 7.4 o más nuevo, con la extensión `pdo_mysql`. Con `gd` las fotos se achican solas en el servidor y se guardan en WebP; con `exif` se enderezan las que vienen giradas.
- MySQL 5.6 o más nuevo, o MariaDB 10 o más nuevo.
- Apache (lo normal en cPanel y la mayoría de los hostings). Si usás Nginx, mirá más abajo.
- Conviene que tenga HTTPS (certificado SSL; en cPanel suele ser gratis con AutoSSL).

## Subirla a tu servidor

1. **Creá la base de datos.** En cPanel: "Bases de datos MySQL". Creá una base, creá un usuario con contraseña y agregá el usuario a la base con *todos los privilegios*. Anotá los cuatro datos: servidor (casi siempre `localhost`), nombre de la base, usuario y contraseña. En cPanel el nombre de la base y del usuario llevan adelante tu usuario del hosting, por ejemplo `micuenta_belintimma`.
2. **Armá `includes/config.php`:** copiá `includes/config.ejemplo.php` con el nombre `config.php` y completalo con esos datos. (`config.php` no está en GitHub a propósito, porque tiene tus contraseñas.)
3. **Subí los archivos** a la carpeta del dominio (en cPanel, `public_html`) con el Administrador de archivos o por FTP. Subí todo menos `.taste-skill/`. Fijate de subir también los archivos `.htaccess` (hay en la raíz, en `img/`, en `img/productos/` y en `includes/`): algunos programas de FTP los esconden porque empiezan con punto.
4. **Permisos:** la carpeta `img/productos` tiene que poder escribirse. En la mayoría de los hostings ya está bien así (755). Si al subir una foto el panel dice que no puede guardarla, ponele 775.
5. **Abrí `https://tudominio.com.ar/instalar.php`.** Revisá que la lista de requisitos esté en verde. Poné la contraseña de la base de datos (la de `config.php`: así nadie más puede instalarla antes que vos), elegí usuario y contraseña para el panel (mínimo 8 caracteres) y revisá el número de WhatsApp (viene cargado el que tenía la página). Dejá tildado "Cargar los productos que tenía la página" y tocá Instalar. El instalador se borra solo; si te dice que no pudo, borrá `instalar.php` a mano.
6. **Entrá a `https://tudominio.com.ar/admin/`** con ese usuario. Es la misma dirección que tenía el panel en Netlify.

La dirección vieja `index.html` redirige sola a la página.

## Usar el panel

Es el mismo contenido que se editaba en el panel de Netlify, organizado igual:

- **Productos:** nombre, categoría, precio, precio anterior (si está en oferta: se ve tachado), descripción, fotos, talles, colores, etiqueta ("Nuevo", "Oferta"…), sin stock y mostrar en la página.
  - **Stock por talle:** en cada talle, "Sin stock": se ve tachado y no se puede elegir.
  - **Stock por color:** en cada color, "Sin stock (todo este color)" o los talles que no hay en ese color.
  - **Todo el producto sin stock:** desde la lista, con "Marcar sin stock" ("Volvió el stock" lo deshace). Se sigue viendo con la etiqueta "Sin stock", pero no se puede pedir.
  - **Fotos:** la *Principal* es la del catálogo; el resto aparece al abrir el producto (hasta 8). Para cambiar una, marcá *Quitar* en la vieja y subí la nueva. Se pueden sacar o elegir desde el celular: se achican y se les borra la ubicación antes de subir.
  - **Orden:** con las flechas ↑ ↓ de la lista. Los productos nuevos aparecen primero.
- **Categorías:** nombre, nombre corto (el de los círculos de arriba) y dibujo (también es el de los productos sin foto). Una categoría solo se puede borrar si no tiene productos.
- **Datos de la tienda:** nombre, WhatsApp (ahí llegan los pedidos), Instagram, TikTok, zona, avisos de la franja de arriba, descuento por transferencia, medios de pago y formas de entrega. Abajo de todo, tu contraseña.
- **Guía de talles:** el texto de ayuda y las tablas (columnas y un renglón por talle).
- **Preguntas:** las preguntas frecuentes, en orden.
- **Textos de la página:** todos los textos, por sección. Las palabras entre llaves, como `{producto}` o `{n}`, se reemplazan solas: dejalas tal cual. Cada sección tiene un botón para volver a los textos originales.

## Copias de seguridad

Hacé una de vez en cuando, y siempre antes de cambios grandes:

- **Base de datos:** phpMyAdmin → elegí la base → Exportar → Rápido → SQL.
- **Fotos:** descargá la carpeta `img/productos`.

## Si te olvidás la contraseña

1. En phpMyAdmin abrí la tabla `usuarios` y vaciala (Operaciones → Vaciar la tabla, o borrá la fila).
2. Subí de nuevo `instalar.php` y abrilo: como no hay usuarios, te deja crear uno nuevo.
3. Destildá "Cargar los productos que tenía la página". Tus productos y datos no se tocan.

Después de 5 contraseñas mal puestas seguidas, el panel no deja entrar desde esa conexión por 15 minutos.

## Actualizar la página más adelante

Cuando subas archivos nuevos, **no pises `includes/config.php`** (tiene la contraseña de la base) ni la carpeta `img/productos` (tiene las fotos). No hace falta volver a instalar nada.

## Netlify ya no se usa

La página dejó de estar en Netlify: Netlify no puede correr PHP ni MySQL.

1. En Netlify, dale de baja al sitio (Site configuration → Delete site) o desconectá el repositorio, así `belintimma.netlify.app` no queda publicada a medias.
2. Los links de productos compartidos con la dirección vieja (`belintimma.netlify.app/#producto=...`) dejan de andar: actualizá el link de la bio de Instagram y TikTok. En la página nueva los productos tienen el mismo link (`tudominio.com.ar/#producto=...`).
3. La versión de Netlify (con el panel Sveltia y la carpeta `datos/`) quedó en el historial de Git, en el commit `7289823`, por si alguna vez hace falta mirarla.

## Si tu servidor usa Nginx

Nginx no lee los `.htaccess`. Agregá esto dentro del bloque `server` (además de la configuración de PHP-FPM que ya tengas):

```nginx
index index.php;
location ^~ /includes/ { deny all; }
location ~ /\.(?!well-known) { deny all; }
location ~ \.(md|sql)$ { deny all; }
location ^~ /img/productos/ { location ~ \.php$ { deny all; } }
location = /index.html { return 301 /; }
location ^~ /fonts/ { add_header Cache-Control "public, max-age=31536000, immutable"; }
add_header X-Frame-Options "DENY" always;
add_header X-Content-Type-Options "nosniff" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
```

## Probarla en tu compu

Instalá [XAMPP](https://www.apachefriends.org/es/) o [Laragon](https://laragon.org/), copiá la carpeta dentro de `htdocs` (o `www`), creá una base en phpMyAdmin (`http://localhost/phpmyadmin`), completá `includes/config.php` (en XAMPP el usuario es `root` sin contraseña) y abrí `http://localhost/CamillaPagina/instalar.php`. Para ver los errores de PHP en pantalla mientras probás, poné `'mostrar_errores' => true` en `config.php`, y acordate de volverlo a `false` antes de subirla.
