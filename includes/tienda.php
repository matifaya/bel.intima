<?php
/*
 * BEL INTIMMA: los datos de la tienda (base de datos) y cómo se arma la página.
 *
 * La página es la misma que estaba en Netlify: includes/pagina.html + css/ + js/.
 * Lo que antes armaba scripts/preparar_publicacion.py a partir de la carpeta datos/,
 * ahora lo arma PHP a partir de la base:
 *   - renderizar_pagina(): includes/pagina.html con los textos ({{seccion.clave}}) puestos.
 *   - datos_publicos(): window.TIENDA y window.PRODUCTOS, que lee js/app.js (ver datos.php).
 */

const MAX_FOTOS = 8;                                   // js/app.js muestra hasta 8
const MAX_TALLES = 15;
const MAX_COLORES = 12;
const TALLES_NUEVO = ['S', 'M', 'L', 'XL', 'XXL'];     // con estos empieza un producto nuevo
const ETIQUETAS_SUGERIDAS = ['Nuevo', 'Oferta', 'Últimos'];
const DIBUJOS = [
    'con-aro' => 'Corpiño con aro',
    'sin-aro' => 'Bralette sin aro',
    'pijama'  => 'Pijama',
];

/* ---------------------------------------------------------------------------
 * Ajustes: datos de la tienda, guía de talles, preguntas y textos
 * ------------------------------------------------------------------------- */

/** Lo que tenía la página en Netlify. Sirve de valor por defecto si a la base le falta algo. */
function datos_iniciales(): array
{
    static $datos = null;
    if ($datos === null) {
        $datos = json_decode((string) @file_get_contents(__DIR__ . '/datos-iniciales.json'), true);
        if (!is_array($datos)) {
            throw new RuntimeException('No se pudo leer includes/datos-iniciales.json.');
        }
    }
    return $datos;
}

/** Todas las filas de la tabla ajustes: ['nombre' => 'Bel Intimma', 'avisos' => '[...]', ...] */
function ajustes(bool $recargar = false): array
{
    static $filas = null;
    if ($filas === null || $recargar) {
        $filas = db()->query('SELECT clave, valor FROM ajustes')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $filas;
}

/** Guarda un ajuste. Las listas y los objetos se guardan como JSON. */
function guardar_ajuste(string $clave, $valor): void
{
    $texto = is_string($valor) ? $valor : json_texto($valor);
    db()->prepare('REPLACE INTO ajustes (clave, valor) VALUES (?, ?)')->execute([$clave, $texto]);
    ajustes(true);
}

/** Un ajuste guardado como JSON. Si no está o está roto, el valor por defecto. */
function ajuste_json(string $clave, array $porDefecto): array
{
    $aj = ajustes();
    if (!isset($aj[$clave])) {
        return $porDefecto;
    }
    $valor = json_decode($aj[$clave], true);
    return is_array($valor) ? $valor : $porDefecto;
}

/** Contacto, pagos y entregas, con el mismo formato que tenía datos/tienda.json. */
function tienda(): array
{
    $base = datos_iniciales()['tienda'];
    $aj = ajustes();
    $texto = function (string $clave) use ($aj, $base): string {
        return (string) ($aj[$clave] ?? ($base[$clave] ?? ''));
    };
    return [
        'nombre'                 => $texto('nombre'),
        'whatsapp'               => $texto('whatsapp'),
        'instagram'              => $texto('instagram'),
        'tiktok'                 => $texto('tiktok'),
        'zona'                   => $texto('zona'),
        'avisos'                 => array_values(ajuste_json('avisos', $base['avisos'])),
        'descuentoTransferencia' => (int) ($aj['descuentoTransferencia'] ?? $base['descuentoTransferencia']),
        'mediosDePago'           => array_values(ajuste_json('mediosDePago', $base['mediosDePago'])),
        'entregas'               => array_values(ajuste_json('entregas', $base['entregas'])),
    ];
}

/** Guía de talles: ['nota' => '...', 'tablas' => [['titulo', 'columnas', 'filas' => [['talle', 'medidas']]]]] */
function guia_talles(): array
{
    $g = ajuste_json('talles', datos_iniciales()['talles']);
    return ['nota' => (string) ($g['nota'] ?? ''), 'tablas' => array_values((array) ($g['tablas'] ?? []))];
}

/** Preguntas frecuentes: [['pregunta' => '...', 'respuesta' => '...'], ...] */
function preguntas(): array
{
    return array_values(ajuste_json('preguntas', datos_iniciales()['preguntas']));
}

/**
 * Los textos de la página por sección: ['inicio' => ['titulo' => '...', ...], ...].
 * Lo guardado en la base pisa a los textos originales, clave por clave: si en el futuro
 * la página usa un texto nuevo, aparece con su valor original hasta que lo cambien.
 */
function textos(): array
{
    $salida = [];
    foreach (datos_iniciales()['textos'] as $seccion => $originales) {
        $guardados = ajuste_json('textos.' . $seccion, []);
        foreach ($originales as $clave => $original) {
            $g = $guardados[$clave] ?? null;
            $mismoTipo = is_string($original) ? is_string($g) : is_array($g);
            $salida[$seccion][$clave] = $mismoTipo ? $g : $original;
        }
    }
    return $salida;
}

/* ---------------------------------------------------------------------------
 * Categorías y productos
 * ------------------------------------------------------------------------- */

function categorias(): array
{
    return db()->query('SELECT id, nombre, corto, dibujo, orden FROM categorias ORDER BY orden, nombre')->fetchAll();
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

/** [{"talle": "M", "agotado": false}, ...] guardado en la base -> lista prolija */
function talles_desde_json($texto): array
{
    $salida = [];
    foreach ((array) json_decode((string) $texto, true) as $t) {
        if (is_array($t) && isset($t['talle']) && is_scalar($t['talle'])) {
            $salida[] = ['talle' => (string) $t['talle'], 'agotado' => !empty($t['agotado'])];
        }
    }
    return $salida;
}

/** [{"color": "Negro", "agotado": false, "tallesAgotados": ["M"]}, ...] guardado en la base -> lista prolija */
function colores_desde_json($texto): array
{
    $salida = [];
    foreach ((array) json_decode((string) $texto, true) as $c) {
        if (is_array($c) && isset($c['color']) && is_scalar($c['color'])) {
            $salida[] = [
                'color'          => (string) $c['color'],
                'agotado'        => !empty($c['agotado']),
                'tallesAgotados' => array_values(array_map('strval', array_filter((array) ($c['tallesAgotados'] ?? []), 'is_scalar'))),
            ];
        }
    }
    return $salida;
}

/** Prepara una fila de la tabla productos para usarla en PHP. */
function armar_producto(array $fila, array $fotos): array
{
    $fila['id'] = (int) $fila['id'];
    $fila['precio'] = (int) $fila['precio'];
    $fila['precio_antes'] = $fila['precio_antes'] === null ? null : (int) $fila['precio_antes'];
    $fila['agotado'] = (bool) $fila['agotado'];
    $fila['disponible'] = (bool) $fila['disponible'];
    $fila['orden'] = (int) $fila['orden'];
    $fila['talles'] = talles_desde_json($fila['talles']);
    $fila['colores'] = colores_desde_json($fila['colores']);
    $fila['fotos'] = $fotos;
    return $fila;
}

/** Todos los productos, en el orden en que se muestran. */
function productos(bool $soloDisponibles = false): array
{
    $sql = 'SELECT * FROM productos' . ($soloDisponibles ? ' WHERE disponible = 1' : '') . ' ORDER BY orden, id';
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

/**
 * El código del producto: es su id en la página (el link para compartirlo y el pedido
 * guardado en el celular de la clienta). "Conjunto Ámbar" -> "conjunto-ambar", "conjunto-ambar-2"...
 */
function codigo_libre(string $nombre): string
{
    $base = slug($nombre, 50);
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

/** WhatsApp de Argentina como lo pide wa.me: 549 + código de área sin 0 + número sin 15 (igual que el panel anterior). */
function whatsapp_valido(string $numero): bool
{
    return (bool) preg_match('/^549\d{8,12}$/', $numero);
}

/**
 * Acepta "@usuario", "usuario" o el link del perfil y devuelve el usuario solo
 * (como lo usa la página). null si no es válido.
 */
function usuario_de_red(string $texto): ?string
{
    $t = trim($texto);
    if (preg_match('~^(?:https?://)?(?:www\.|m\.)?(?:instagram\.com|tiktok\.com)/@?([A-Za-z0-9._]+)/?(?:[?#].*)?$~i', $t, $m)) {
        $t = $m[1];
    }
    $t = ltrim($t, '@');
    return preg_match('/^[A-Za-z0-9._]{1,30}$/', $t) ? $t : null;
}

/* ---------------------------------------------------------------------------
 * La página pública
 * ------------------------------------------------------------------------- */

/**
 * window.TIENDA y window.PRODUCTOS, con el mismo formato que armaba
 * scripts/preparar_publicacion.py en js/datos.js. js/app.js vuelve a revisar todo.
 */
function datos_publicos(): array
{
    $tienda = tienda();
    $tienda['categorias'] = array_map(function ($c) {
        return ['id' => $c['id'], 'nombre' => $c['nombre'], 'corto' => $c['corto'], 'dibujo' => $c['dibujo']];
    }, categorias());
    $tienda['talles'] = guia_talles();
    $tienda['preguntas'] = preguntas();
    $tienda['textos'] = textos();

    $lista = [];
    foreach (productos(true) as $p) {
        $sinStockPorColor = [];
        foreach ($p['colores'] as $c) {
            if ($c['tallesAgotados']) {
                $sinStockPorColor[$c['color']] = $c['tallesAgotados'];
            }
        }
        $lista[] = [
            'id'               => $p['codigo'],
            'nombre'           => $p['nombre'],
            'categoria'        => $p['categoria_id'],
            'precio'           => $p['precio'],
            'precioAntes'      => $p['precio_antes'],
            'talles'           => array_column($p['talles'], 'talle'),
            'tallesAgotados'   => array_column(array_filter($p['talles'], function ($t) { return $t['agotado']; }), 'talle'),
            'colores'          => array_column($p['colores'], 'color'),
            'coloresAgotados'  => array_column(array_filter($p['colores'], function ($c) { return $c['agotado']; }), 'color'),
            'sinStockPorColor' => (object) $sinStockPorColor,
            'fotos'            => array_column($p['fotos'], 'ruta'),
            'descripcion'      => $p['descripcion'],
            'etiqueta'         => $p['etiqueta'],
            'agotado'          => $p['agotado'],
            'disponible'       => true,
        ];
    }
    return ['tienda' => $tienda, 'productos' => $lista];
}

/** Igual que limpiar_texto() de preparar_publicacion.py: sin caracteres de control, espacios colapsados, hasta 400 letras. */
function texto_plano($valor, int $max = 400): string
{
    $t = preg_replace('/[\x{0}-\x{1f}\x{7f}-\x{9f}\x{2028}\x{2029}]/u', ' ', (string) $valor);
    $t = $t === null ? '' : preg_replace('/\s+/u', ' ', $t);
    $t = trim((string) $t);
    return preg_match('/^.{0,' . $max . '}/us', $t, $m) ? $m[0] : '';
}

/** Escapa para HTML igual que html.escape() de Python (así la página queda idéntica a la de Netlify). */
function escapar_html(string $texto): string
{
    return str_replace('&#039;', '&#x27;', htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8'));
}

/**
 * La página: includes/pagina.html con los textos del panel en lugar de cada {{seccion.clave}},
 * el primer aviso en {{@aviso}} y los pasos de «Cómo comprar» en {{@pasos}}.
 */
function renderizar_pagina(): string
{
    $tienda = tienda();
    $textos = textos();
    $variables = [
        'tienda' => $tienda['nombre'] !== '' ? $tienda['nombre'] : 'Bel Intimma',
        'zona'   => $tienda['zona'],
        'año'    => date('Y'),
    ];
    $escapar = function ($valor) use ($variables): string {
        // las {variables} se reemplazan después de escapar, con su valor también escapado
        return (string) preg_replace_callback('/\{(tienda|zona|año)\}/u', function ($m) use ($variables) {
            return escapar_html($variables[$m[1]]);
        }, escapar_html(texto_plano($valor)));
    };

    $avisos = array_values(array_filter($tienda['avisos'], function ($a) {
        return is_string($a) && trim($a) !== '';
    }));
    $pasos = array_values(array_filter((array) ($textos['pasos']['lista'] ?? []), function ($x) {
        return is_array($x) && trim((string) ($x['titulo'] ?? '')) !== '';
    }));
    $htmlPasos = implode("\n", array_map(function ($x) use ($escapar) {
        return "            <li>\n              <h3>" . $escapar($x['titulo'] ?? '') . "</h3>\n"
            . '              <p>' . $escapar($x['texto'] ?? '') . "</p>\n            </li>";
    }, array_slice($pasos, 0, 8)));

    $plantilla = (string) file_get_contents(__DIR__ . '/pagina.html');
    return (string) preg_replace_callback('/\{\{(?:([a-z]+)\.([A-Za-z]+)|@(aviso|pasos))\}\}/', function ($m) use ($textos, $escapar, $avisos, $htmlPasos) {
        if (($m[3] ?? '') === 'aviso') {
            return $avisos ? $escapar($avisos[0]) : '';
        }
        if (($m[3] ?? '') === 'pasos') {
            return $htmlPasos;
        }
        $valor = $textos[$m[1]][$m[2]] ?? '';
        return is_string($valor) ? $escapar($valor) : '';
    }, $plantilla);
}

/** Headers de seguridad de la página (los mismos que tenía en Netlify, archivo _headers). */
function headers_pagina(): void
{
    $csp = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; "
        . "connect-src 'self'; media-src 'none'; object-src 'none'; frame-src 'none'; worker-src 'none'; "
        . "manifest-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'";
    if (es_https()) {
        $csp .= '; upgrade-insecure-requests';
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header('Content-Security-Policy: ' . $csp);
    header('Cross-Origin-Opener-Policy: same-origin');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}
