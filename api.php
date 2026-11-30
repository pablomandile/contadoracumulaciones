<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';
require __DIR__ . '/db.php';

date_default_timezone_set($config['zona_horaria']);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function responder(array $datos, int $estado = 200): never
{
    http_response_code($estado);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Huella del nombre/usuario elegido. Se normaliza (mayúsculas, tildes, espacios)
 * para que "María  Pérez" y "maria perez" sean la misma persona, y se guarda
 * solo el hash con la sal de la instalación: el nombre nunca queda en la base.
 */
function huellaUsuario(mixed $nombre, string $sal): string
{
    if (!is_string($nombre)) {
        return '';
    }
    $nombre = preg_replace('/\p{C}+/u', '', $nombre) ?? '';
    $nombre = preg_replace('/\s+/u', ' ', $nombre) ?? '';
    $nombre = mb_strtolower(trim(mb_substr($nombre, 0, 60)), 'UTF-8');
    $nombre = strtr($nombre, [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c',
    ]);
    return $nombre === '' ? '' : hash('sha256', $sal . 'usuario:' . $nombre);
}

function estado(PDO $pdo, array $config, array $app, string $dispositivo, string $usuario): array
{
    $ahora = time();
    $inicioHoy = strtotime('today');
    $ciclo = $app['ciclo'];

    $resumen = resumenCiclo($pdo, $ciclo);

    $hoy = $pdo->prepare('SELECT COALESCE(SUM(cantidad), 0) FROM ofrendas WHERE ciclo = ? AND creado >= ?');
    $hoy->execute([$ciclo, $inicioHoy]);

    // Estadística personal: solo si está activada en Ajustes y la persona eligió un nombre.
    $personal = null;
    if ($app['personal'] && $usuario !== '') {
        $p = $pdo->prepare('SELECT COALESCE(SUM(cantidad), 0) AS total, COUNT(*) AS ofrendas,
            COALESCE(SUM(CASE WHEN creado >= :hoy THEN cantidad ELSE 0 END), 0) AS hoy,
            MIN(creado) AS desde
            FROM ofrendas WHERE usuario = :u AND ciclo = :c');
        $p->execute([':hoy' => $inicioHoy, ':u' => $usuario, ':c' => $ciclo]);
        $fila = $p->fetch();
        $personal = [
            'total'    => (int) $fila['total'],
            'ofrendas' => (int) $fila['ofrendas'],
            'hoy'      => (int) $fila['hoy'],
            'desde'    => $fila['desde'] === null ? null : (int) $fila['desde'],
        ];
    }

    $limiteDeshacer = $ahora - $config['minutos_para_deshacer'] * 60;
    $recientes = $pdo->prepare('SELECT id, cantidad, creado,
        (dispositivo = :d) AS propia,
        (dispositivo = :d AND creado > :limite) AS deshacible
        FROM ofrendas WHERE ciclo = :c ORDER BY id DESC LIMIT 6');
    $recientes->execute([':d' => $dispositivo, ':limite' => $limiteDeshacer, ':c' => $ciclo]);

    // Acumulado de los últimos 7 días (hora de Argentina), el más reciente primero.
    // Los días sin ofrendas van igual, en cero, para que la serie no tenga huecos.
    $desfase = (new DateTimeImmutable('now'))->getOffset();
    $pd = $pdo->prepare("SELECT date(creado + :o, 'unixepoch') AS dia, SUM(cantidad) AS total
        FROM ofrendas WHERE ciclo = :c AND creado >= :desde GROUP BY dia");
    $pd->execute([':o' => $desfase, ':c' => $ciclo, ':desde' => strtotime('today -6 days')]);
    $totalesDia = array_column($pd->fetchAll(), 'total', 'dia');
    $porDia = [];
    for ($i = 0; $i < 7; $i++) {
        $fecha = date('Y-m-d', strtotime("today -$i days"));
        $porDia[] = ['fecha' => $fecha, 'total' => (int) ($totalesDia[$fecha] ?? 0)];
    }

    return [
        'total'          => $resumen['total'],
        'ofrendas'       => $resumen['ofrendas'],
        'practicantes'   => $resumen['practicantes'],
        'hoy'            => (int) $hoy->fetchColumn(),
        'personalActiva' => $app['personal'],
        'personal'       => $personal,
        'meta'           => $app['meta'],
        'ahora'        => $ahora,
        'recientes'    => array_map(fn (array $f) => [
            'id'         => (int) $f['id'],
            'cantidad'   => (int) $f['cantidad'],
            'creado'     => (int) $f['creado'],
            'propia'     => (bool) $f['propia'],
            'deshacible' => (bool) $f['deshacible'],
        ], $recientes->fetchAll()),
        'porDia'       => $porDia,
    ];
}

try {
    $pdo = conectar($config['db']);
    $sal = sal($config['db']);

    $token = $_SERVER['HTTP_X_DISPOSITIVO'] ?? '';
    $tokenValido = is_string($token) && preg_match('/^[a-f0-9]{32,64}$/', $token) === 1;
    $dispositivo = $tokenValido ? hash('sha256', $sal . $token) : '';

    // El nombre viaja en una cabecera (codificado con encodeURIComponent) y no en la URL,
    // para que no quede en los registros de acceso del servidor.
    // Con la estadística personal apagada, el nombre se ignora y no se guarda ni su huella.
    $app = ajustesApp($pdo, $config);
    $usuario = $app['personal']
        ? huellaUsuario(rawurldecode((string) ($_SERVER['HTTP_X_USUARIO'] ?? '')), $sal)
        : '';

    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($metodo === 'GET') {
        responder(estado($pdo, $config, $app, $dispositivo, $usuario));
    }
    if ($metodo !== 'POST') {
        responder(['error' => 'Método no permitido.'], 405);
    }
    if (!$tokenValido) {
        responder(['error' => 'No se pudo identificar este dispositivo. Recargá la página.'], 400);
    }

    $entrada = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($entrada)) {
        responder(['error' => 'El pedido llegó incompleto. Probá de nuevo.'], 400);
    }

    $accion = $entrada['accion'] ?? '';

    if ($accion === 'sumar') {
        $max = (int) $config['max_por_ofrenda'];
        $cantidad = filter_var($entrada['cantidad'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => $max],
        ]);
        if ($cantidad === false) {
            responder(['error' => 'La cantidad tiene que ser un número entero entre 1 y ' . number_format($max, 0, ',', '.') . '.'], 422);
        }

        $ip = hash('sha256', $sal . ($_SERVER['REMOTE_ADDR'] ?? ''));
        $recientes = $pdo->prepare('SELECT COUNT(*) FROM ofrendas WHERE (dispositivo = ? OR ip = ?) AND creado > ?');
        $recientes->execute([$dispositivo, $ip, time() - 600]);
        if ((int) $recientes->fetchColumn() >= (int) $config['limite_cada_10_min']) {
            responder(['error' => 'Hiciste muchas ofrendas seguidas. Esperá unos minutos y volvé a intentar.'], 429);
        }

        $alta = $pdo->prepare('INSERT INTO ofrendas (nombre, usuario, cantidad, dispositivo, ip, creado, ciclo) VALUES (\'\', ?, ?, ?, ?, ?, ?)');
        $alta->execute([$usuario, $cantidad, $dispositivo, $ip, time(), $app['ciclo']]);

        responder(estado($pdo, $config, $app, $dispositivo, $usuario) + ['nueva' => (int) $pdo->lastInsertId()], 201);
    }

    if ($accion === 'deshacer') {
        $id = filter_var($entrada['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            responder(['error' => 'No encontramos esa ofrenda.'], 422);
        }
        // Solo del ciclo actual: lo que ya pasó al historial no se toca.
        $baja = $pdo->prepare('DELETE FROM ofrendas WHERE id = ? AND dispositivo = ? AND creado > ? AND ciclo = ?');
        $baja->execute([$id, $dispositivo, time() - $config['minutos_para_deshacer'] * 60, $app['ciclo']]);
        if ($baja->rowCount() === 0) {
            responder(['error' => 'Esa ofrenda ya no se puede deshacer.'], 404);
        }
        responder(estado($pdo, $config, $app, $dispositivo, $usuario));
    }

    responder(['error' => 'Acción desconocida.'], 400);
} catch (Throwable $e) {
    error_log('[contador-mantras] ' . $e->getMessage());
    responder(['error' => 'Hubo un problema en el servidor. Probá de nuevo en un momento.'], 500);
}
