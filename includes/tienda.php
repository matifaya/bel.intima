<?php
/*
 * BEL INTIMMA: lectura y escritura de los datos de la tienda en la base.
 */

const TALLES_COMUNES = ['85', '90', '95', '100', '105', '110', 'XS', 'S', 'M', 'L', 'XL', 'XXL'];
const ETIQUETAS = ['', 'Nuevo', 'Oferta'];
const MAX_FOTOS = 10;

/** Datos de la tienda (nombre, WhatsApp, redes). */
function ajustes(): array
{
    $porDefecto = ['nombre' => 'BEL INTIMMA', 'whatsapp' => '', 'instagram' => '', 'tiktok' => ''];
    $filas = db()->query('SELECT clave, valor FROM ajustes')->fetchAll(PDO::FETCH_KEY_PAIR);
    return array_merge($porDefecto, $filas);
}

function guardar_ajuste(string $clave, string $valor): void
{
    db()->prepare('REPLACE INTO ajustes (clave, valor) VALUES (?, ?)')->execute([$clave, $valor]);
}

function categorias(): array
{
    return db()->query('SELECT id, nombre, orden FROM categorias ORDER BY orden, nombre')->fetchAll();
}

/** Cuántos productos tiene cada categoría: ['sin-aro' => 3, ...] */
function productos_por_categoria(): array
{
    $filas = db()->query('SELECT categoria_id, COUNT(*) AS n FROM productos GROUP BY categoria_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    return array_map('intval', $filas);
}

/** Las fotos de varios productos: [producto_id => [ ['id' => .., 'ruta' => ..], ... ]] */
function fotos_de(array $idsProductos): array
{
    $salida = [];
    $ids = array_values(array_filter(array_map('intval', $idsProductos)));
    if (!$ids) {
        return $salida;
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $consulta = db()->prepare("SELECT id, producto_id, ruta FROM producto_fotos WHERE producto_id IN ($marcas) ORDER BY orden, id");
    $consulta->execute($ids);
    foreach ($consulta as $f) {
        $salida[(int) $f['producto_id']][] = ['id' => (int) $f['id'], 'ruta' => $f['ruta']];
    }
    return $salida;
}

/** Prepara una fila de la tabla productos para usarla en PHP. */
function armar_producto(array $fila, array $fotos): array
{
    $fila['id'] = (int) $fila['id'];
    $fila['precio'] = (int) $fila['precio'];
    $fila['sin_stock'] = (bool) $fila['sin_stock'];
    $fila['visible'] = (bool) $fila['visible'];
    $fila['orden'] = (int) $fila['orden'];
    $fila['talles'] = lista_desde_json($fila['talles']);
    $fila['colores'] = lista_desde_json($fila['colores']);
    $fila['fotos'] = $fotos;
    return $fila;
}

/** Todos los productos, en el orden en que se muestran. */
function productos(bool $soloVisibles = false): array
{
    $sql = 'SELECT * FROM productos' . ($soloVisibles ? ' WHERE visible = 1' : '') . ' ORDER BY orden, id DESC';
    $filas = db()->query($sql)->fetchAll();
    $fotos = fotos_de(array_column($filas, 'id'));
    $salida = [];
    foreach ($filas as $f) {
        $salida[] = armar_producto($f, $fotos[(int) $f['id']] ?? []);
    }
    return $salida;
}

function producto_por_id(int $id): ?array
{
    $consulta = db()->prepare('SELECT * FROM productos WHERE id = ?');
    $consulta->execute([$id]);
    $fila = $consulta->fetch();
    if (!$fila) {
        return null;
    }
    $fotos = fotos_de([$id]);
    return armar_producto($fila, $fotos[$id] ?? []);
}

/** "$18.500", "18500" o "18.500,00" -> 18500. null si no es un precio válido (o es 0). */
function precio_desde_texto(string $texto): ?int
{
    $t = preg_replace('/[.,]\d{1,2}$/', '', trim($texto)); // saca los centavos
    $digitos = preg_replace('/\D/', '', (string) $t);
    if ($digitos === '' || strlen($digitos) > 9 || (int) $digitos === 0) {
        return null;
    }
    return (int) $digitos;
}

/** Un código único para el producto, usado por el carrito: "conjunto-lila", "conjunto-lila-2"... */
function codigo_libre(string $nombre): string
{
    $base = slug($nombre, 70);
    $codigo = $base;
    $consulta = db()->prepare('SELECT COUNT(*) FROM productos WHERE codigo = ?');
    for ($n = 2; ; $n++) {
        $consulta->execute([$codigo]);
        if ((int) $consulta->fetchColumn() === 0) {
            return $codigo;
        }
        $codigo = $base . '-' . $n;
    }
}

/** Un id único para una categoría nueva: "sin-aro", "sin-aro-2"... */
function id_categoria_libre(string $nombre): string
{
    $base = slug($nombre, 50);
    $id = $base;
    $consulta = db()->prepare('SELECT COUNT(*) FROM categorias WHERE id = ?');
    for ($n = 2; ; $n++) {
        $consulta->execute([$id]);
        if ((int) $consulta->fetchColumn() === 0) {
            return $id;
        }
        $id = $base . '-' . $n;
    }
}

/**
 * Sube o baja una fila un lugar ("subir" = más arriba en la lista).
 * Primero numera todas las filas 0, 1, 2... para que el cambio funcione aunque tengan el mismo orden.
 */
function mover_fila(string $tabla, string $orden, $id, string $direccion): void
{
    $pdo = db();
    $ids = $pdo->query("SELECT id FROM $tabla ORDER BY $orden")->fetchAll(PDO::FETCH_COLUMN);
    $pos = array_search((string) $id, array_map('strval', $ids), true);
    if ($pos === false) {
        return;
    }
    $otro = $direccion === 'subir' ? $pos - 1 : $pos + 1;
    if ($otro < 0 || $otro >= count($ids)) {
        return;
    }
    $tmp = $ids[$pos];
    $ids[$pos] = $ids[$otro];
    $ids[$otro] = $tmp;
    $pdo->beginTransaction();
    $actualizar = $pdo->prepare("UPDATE $tabla SET orden = ? WHERE id = ?");
    foreach ($ids as $i => $cadaId) {
        $actualizar->execute([$i, $cadaId]);
    }
    $pdo->commit();
}

/** "https://instagram.com/bel.intimma" -> "@bel.intimma" */
function usuario_red(string $url): string
{
    if (preg_match('~/@?([A-Za-z0-9._]+)/?(?:\?.*)?$~', $url, $m)) {
        return '@' . $m[1];
    }
    return $url;
}

/** Acepta "@usuario", "usuario" o el link completo, y devuelve el link ('' si está vacío, null si no es válido). */
function link_red(string $texto, string $red): ?string
{
    $t = trim($texto);
    if ($t === '') {
        return '';
    }
    if (preg_match('~^https?://~i', $t)) {
        return filter_var($t, FILTER_VALIDATE_URL) ? $t : null;
    }
    $usuario = ltrim($t, '@');
    if (!preg_match('/^[A-Za-z0-9._]{1,40}$/', $usuario)) {
        return null;
    }
    return $red === 'tiktok' ? 'https://www.tiktok.com/@' . $usuario : 'https://instagram.com/' . $usuario;
}

/** Para el formulario: "@usuario" si el link es el de siempre; si es otro link, el link entero. */
function red_para_mostrar(string $url, string $red): string
{
    if ($url === '') {
        return '';
    }
    $usuario = usuario_red($url);
    return link_red($usuario, $red) === $url ? $usuario : $url;
}

/**
 * Lo que necesita la página pública: el mismo formato que tenía productos.json,
 * así js/tienda.js lo usa sin cambios.
 */
function datos_publicos(): array
{
    $aj = ajustes();
    $productos = productos(true);

    $usadas = [];
    $lista = [];
    foreach ($productos as $p) {
        $usadas[$p['categoria_id']] = true;
        $lista[] = [
            'id'        => $p['codigo'],
            'nombre'    => $p['nombre'],
            'categoria' => $p['categoria_id'],
            'precio'    => $p['precio'],
            'talles'    => $p['talles'],
            'colores'   => $p['colores'],
            'etiqueta'  => $p['etiqueta'],
            'sinStock'  => $p['sin_stock'],
            'fotos'     => array_column($p['fotos'], 'ruta'),
            'alt'       => $p['alt'] !== '' ? $p['alt'] : $p['nombre'],
        ];
    }

    // solo las categorías que tienen algún producto a la vista
    $cats = [];
    foreach (categorias() as $c) {
        if (isset($usadas[$c['id']])) {
            $cats[] = ['id' => $c['id'], 'nombre' => $c['nombre']];
        }
    }

    return [
        'tienda' => [
            'nombre'    => $aj['nombre'],
            'whatsapp'  => $aj['whatsapp'],
            'instagram' => $aj['instagram'],
            'tiktok'    => $aj['tiktok'],
        ],
        'categorias' => $cats,
        'productos'  => $lista,
    ];
}

/** "desde $12.900" por categoría, con el precio más bajo de lo que tiene stock. */
function precios_desde(array $datos): array
{
    $salida = [];
    foreach ($datos['categorias'] as $c) {
        $precios = [];
        foreach ($datos['productos'] as $p) {
            if ($p['categoria'] === $c['id'] && !$p['sinStock']) {
                $precios[] = $p['precio'];
            }
        }
        $salida[$c['id']] = $precios ? 'desde ' . pesos(min($precios)) : 'Consultá';
    }
    return $salida;
}
