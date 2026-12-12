-- BEL INTIMMA: tablas de la base de datos (MySQL 5.6+ o MariaDB 10+).
-- instalar.php las crea solo. Si preferís hacerlo a mano, importá este archivo en phpMyAdmin.

-- Datos de la tienda, guía de talles, preguntas y textos de la página.
-- Las listas (avisos, entregas, preguntas, los textos de cada sección...) se guardan como JSON.
CREATE TABLE IF NOT EXISTS ajustes (
  clave VARCHAR(50) NOT NULL PRIMARY KEY,
  valor MEDIUMTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categorias (
  id VARCHAR(60) NOT NULL PRIMARY KEY,
  nombre VARCHAR(60) NOT NULL,
  corto VARCHAR(30) NOT NULL DEFAULT '',
  dibujo VARCHAR(20) NOT NULL DEFAULT 'sin-aro',
  orden INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- talles:  [{"talle": "M", "agotado": false}, ...]
-- colores: [{"color": "Negro", "agotado": false, "tallesAgotados": ["M"]}, ...]
CREATE TABLE IF NOT EXISTS productos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(60) NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  categoria_id VARCHAR(60) NOT NULL,
  precio INT UNSIGNED NOT NULL DEFAULT 0,
  precio_antes INT UNSIGNED NULL DEFAULT NULL,
  talles TEXT NOT NULL,
  colores TEXT NOT NULL,
  descripcion TEXT NOT NULL,
  etiqueta VARCHAR(40) NOT NULL DEFAULT '',
  agotado TINYINT(1) NOT NULL DEFAULT 0,
  disponible TINYINT(1) NOT NULL DEFAULT 1,
  orden INT NOT NULL DEFAULT 0,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY productos_codigo (codigo),
  KEY productos_categoria (categoria_id),
  CONSTRAINT productos_categoria_fk FOREIGN KEY (categoria_id) REFERENCES categorias (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS producto_fotos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  producto_id INT UNSIGNED NOT NULL,
  ruta VARCHAR(255) NOT NULL,
  orden INT NOT NULL DEFAULT 0,
  KEY fotos_producto (producto_id),
  CONSTRAINT fotos_producto_fk FOREIGN KEY (producto_id) REFERENCES productos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  usuario VARCHAR(60) NOT NULL,
  clave_hash VARCHAR(255) NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY usuarios_usuario (usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS intentos_login (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  momento DATETIME NOT NULL,
  KEY intentos_ip (ip, momento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
