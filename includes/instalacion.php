<?php
/*
 * BEL INTIMMA: lo que usa instalar.php (crear las tablas y cargar los datos iniciales).
 */

function explicar_error_conexion(PDOException $ex): string
{
    $codigo = preg_match('/\[(\d{4})\]/', $ex->getMessage(), $m) ? (int) $m[1] : (int) $ex->getCode();
    switch ($codigo) {
        case 1045:
            return 'El usuario o la contraseña de la base de datos no son correctos. Revisá db_usuario y db_clave en includes/config.php.';
        case 1044:
            return 'El usuario de la base de datos no tiene permiso sobre esa base. En el hosting (cPanel > Bases de datos MySQL) agregá el usuario a la base con todos los privilegios.';
        case 1049:
            return 'La base de datos "' . config('db_nombre') . '" no existe. Creala en tu hosting o revisá db_nombre en includes/config.php.';
        case 2002:
        case 2003:
        case 2005:
            return 'No se encuentra el servidor de la base de datos. Revisá db_host (casi siempre es "localhost") y db_puerto en includes/config.php.';
    }
    return 'No se pudo conectar a la base de datos (error ' . $codigo . '). Revisá los datos en includes/config.php.';
}

function ya_instalada(PDO $pdo): bool
{
    if (!$pdo->query("SHOW TABLES LIKE 'usuarios'")->fetchColumn()) {
        return false;
    }
    return (int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0;
}

function crear_tablas(PDO $pdo): void
{
    $sql = (string) file_get_contents(__DIR__ . '/esquema.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (explode(';', (string) $sql) as $sentencia) {
        if (trim($sentencia) !== '') {
            $pdo->exec($sentencia);
        }
    }
}

/**
 * Carga includes/datos-iniciales.json (lo que tenía la página en Netlify). No pisa nada:
 * los ajustes y categorías que ya existen quedan como están, y los productos se cargan
 * solo si $conProductos y la tabla está vacía. Devuelve cuántos productos cargó.
 */
function cargar_datos(PDO $pdo, bool $conProductos, string $whatsapp): int
{
    $datos = datos_iniciales();
    $tienda = $datos['tienda'];
    $pdo->beginTransaction();

    $existe = $pdo->prepare('SELECT COUNT(*) FROM ajustes WHERE clave = ?');
    $ajuste = $pdo->prepare('INSERT INTO ajustes (clave, valor) VALUES (?, ?)');
    $valores = [
        'nombre'                 => (string) $tienda['nombre'],
        'whatsapp'               => $whatsapp !== '' ? $whatsapp : (string) $tienda['whatsapp'],
        'instagram'              => (string) $tienda['instagram'],
        'tiktok'                 => (string) $tienda['tiktok'],
        'zona'                   => (string) $tienda['zona'],
        'avisos'                 => json_texto($tienda['avisos']),
        'descuentoTransferencia' => (string) (int) $tienda['descuentoTransferencia'],
        'mediosDePago'           => json_texto($tienda['mediosDePago']),
        'entregas'               => json_texto($tienda['entregas']),
        'talles'                 => json_texto($datos['talles']),
        'preguntas'              => json_texto($datos['preguntas']),
        // los textos de la página no se copian: mientras no los cambien, se usan los de datos-iniciales.json
    ];
    foreach ($valores as $clave => $valor) {
        $existe->execute([$clave]);
        if ((int) $existe->fetchColumn() === 0) {
            $ajuste->execute([$clave, $valor]);
        }
    }

    $hayCategoria = $pdo->prepare('SELECT COUNT(*) FROM categorias WHERE id = ?');
    $categoria = $pdo->prepare('INSERT INTO categorias (id, nombre, corto, dibujo, orden) VALUES (?, ?, ?, ?, ?)');
    foreach ($datos['categorias'] as $i => $c) {
        $hayCategoria->execute([(string) $c['id']]);
        if ((int) $hayCategoria->fetchColumn() === 0) {
            $categoria->execute([(string) $c['id'], (string) $c['nombre'], (string) ($c['corto'] ?? ''), (string) ($c['dibujo'] ?? 'sin-aro'), $i]);
        }
    }

    $cargados = 0;
    $hayProductos = (int) $pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn() > 0;
    if ($conProductos && !$hayProductos) {
        $producto = $pdo->prepare('INSERT INTO productos (codigo, nombre, categoria_id, precio, precio_antes, talles, colores,
            descripcion, etiqueta, agotado, disponible, orden) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $foto = $pdo->prepare('INSERT INTO producto_fotos (producto_id, ruta, orden) VALUES (?, ?, ?)');
        foreach ($datos['productos'] as $i => $p) {
            $producto->execute([
                (string) $p['id'],
                (string) $p['nombre'],
                (string) $p['categoria'],
                (int) $p['precio'],
                $p['precioAntes'] === null ? null : (int) $p['precioAntes'],
                json_texto($p['talles']),
                json_texto($p['colores']),
                (string) $p['descripcion'],
                (string) $p['etiqueta'],
                !empty($p['agotado']) ? 1 : 0,
                !empty($p['disponible']) ? 1 : 0,
                $i,
            ]);
            $productoId = (int) $pdo->lastInsertId();
            foreach ($p['fotos'] as $j => $ruta) {
                $foto->execute([$productoId, (string) $ruta, $j]);
            }
            $cargados++;
        }
    }
    $pdo->commit();
    return $cargados;
}
