<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
date_default_timezone_set($config['zona_horaria']);

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex');

const INACTIVIDAD_MAX = 7200;  // la sesión vence tras 2 h sin uso
const INTENTOS_MAX    = 8;     // intentos fallidos permitidos por IP…
const INTENTOS_VENTANA = 900;  // …cada 15 minutos

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('refugio_ajustes');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict',
]);
session_start();

$e = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$n = fn (int $x): string => number_format($x, 0, ',', '.');

function fecha(?int $ts, bool $hora = true): string
{
    if ($ts === null) {
        return '—';
    }
    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto',
        'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $texto = date('j', $ts) . ' de ' . $meses[(int) date('n', $ts) - 1] . ' de ' . date('Y', $ts);
    return $hora ? $texto . ', ' . date('H:i', $ts) : $texto;
}

function volver(string $mensaje = '', string $tipo = 'ok'): never
{
    if ($mensaje !== '') {
        $_SESSION['flash'] = [$mensaje, $tipo];
    }
    header('Location: ajustes.php', true, 303);
    exit;
}

$pdo = conectar($config['db']);
$sal = sal($config['db']);
$ip = hash('sha256', $sal . 'acceso:' . ($_SERVER['REMOTE_ADDR'] ?? ''));

if (!empty($_SESSION['ok']) && time() - (int) ($_SESSION['actividad'] ?? 0) > INACTIVIDAD_MAX) {
    $_SESSION = ['flash' => ['La sesión venció por inactividad. Ingresá de nuevo.', 'error']];
    session_regenerate_id(true);
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
$autenticado = !empty($_SESSION['ok']);
if ($autenticado) {
    $_SESSION['actividad'] = time();
}

// ---------- Acciones ----------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        volver('El formulario venció. Probá de nuevo.', 'error');
    }
    $accion = (string) ($_POST['accion'] ?? '');

    if ($accion === 'ingresar') {
        $pdo->prepare('DELETE FROM intentos_acceso WHERE creado < ?')->execute([time() - INTENTOS_VENTANA]);
        $intentos = $pdo->prepare('SELECT COUNT(*) FROM intentos_acceso WHERE ip = ?');
        $intentos->execute([$ip]);
        if ((int) $intentos->fetchColumn() >= INTENTOS_MAX) {
            volver('Demasiados intentos fallidos. Esperá 15 minutos y volvé a probar.', 'error');
        }
        $hash = ajuste($pdo, 'clave_hash');
        if ($hash === null || !password_verify((string) ($_POST['clave'] ?? ''), $hash)) {
            $pdo->prepare('INSERT INTO intentos_acceso (ip, creado) VALUES (?, ?)')->execute([$ip, time()]);
            usleep(random_int(400000, 900000));
            volver('Clave incorrecta.', 'error');
        }
        $pdo->prepare('DELETE FROM intentos_acceso WHERE ip = ?')->execute([$ip]);
        session_regenerate_id(true);
        $_SESSION['ok'] = true;
        $_SESSION['actividad'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        volver();
    }

    if (!$autenticado) {
        volver('Ingresá la clave para continuar.', 'error');
    }

    switch ($accion) {
        case 'personal':
            $activar = ($_POST['valor'] ?? '') === '1';
            guardarAjuste($pdo, 'estadistica_personal', $activar ? '1' : '0');
            volver($activar
                ? 'Estadística personal activada: el campo de nombre vuelve a aparecer en el contador.'
                : 'Estadística personal desactivada: todo aporte es anónimo.');

        case 'meta':
            $meta = filter_var($_POST['meta'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 1000000000],
            ]);
            if ($meta === false) {
                volver('La meta tiene que ser un número entero mayor que cero.', 'error');
            }
            guardarAjuste($pdo, 'meta', (string) $meta);
            volver('Meta actualizada a ' . $n($meta) . ' recitaciones.');

        case 'reiniciar':
            if (($_POST['confirmar'] ?? '') !== '1') {
                volver('Marcá la casilla de confirmación para reiniciar el contador.', 'error');
            }
            $nombre = (string) ($_POST['nombre'] ?? '');
            $nombre = preg_replace('/\p{C}+/u', '', $nombre) ?? '';
            $nombre = mb_substr(trim(preg_replace('/\s+/u', ' ', $nombre) ?? ''), 0, 80);

            // BEGIN IMMEDIATE bloquea escrituras mientras se cierra el ciclo:
            // ninguna ofrenda puede colarse entre el resumen y el cambio de ciclo.
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                $app = ajustesApp($pdo, $config);
                $resumen = resumenCiclo($pdo, $app['ciclo']);
                $inicio = ajuste($pdo, 'ciclo_inicio');
                $pdo->prepare('INSERT INTO historial (ciclo, nombre, inicio, fin, total, ofrendas, practicantes, meta)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([
                    $app['ciclo'], $nombre, $inicio !== null ? (int) $inicio : $resumen['primera'], time(),
                    $resumen['total'], $resumen['ofrendas'], $resumen['practicantes'], $app['meta'],
                ]);
                guardarAjuste($pdo, 'ciclo_actual', (string) ($app['ciclo'] + 1));
                guardarAjuste($pdo, 'ciclo_inicio', (string) time());
                $pdo->exec('COMMIT');
            } catch (Throwable $err) {
                $pdo->exec('ROLLBACK');
                error_log('[contador-mantras] reinicio: ' . $err->getMessage());
                volver('No se pudo reiniciar el contador. No se cambió nada.', 'error');
            }
            volver('Contador reiniciado. Se guardaron ' . $n($resumen['total']) . ' recitaciones en el historial.');

        case 'clave':
            $hash = (string) ajuste($pdo, 'clave_hash', '');
            $nueva = (string) ($_POST['nueva'] ?? '');
            if (!password_verify((string) ($_POST['actual'] ?? ''), $hash)) {
                volver('La clave actual no es correcta.', 'error');
            }
            if (mb_strlen($nueva) < 8) {
                volver('La clave nueva tiene que tener al menos 8 caracteres.', 'error');
            }
            if ($nueva !== (string) ($_POST['repetir'] ?? '')) {
                volver('Las dos claves nuevas no coinciden.', 'error');
            }
            guardarAjuste($pdo, 'clave_hash', password_hash($nueva, PASSWORD_DEFAULT));
            session_regenerate_id(true);
            volver('Clave cambiada.');

        case 'salir':
            $_SESSION = ['csrf' => bin2hex(random_bytes(16))];
            session_regenerate_id(true);
            volver('Sesión cerrada.');
    }
    volver('Acción desconocida.', 'error');
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$csrf = $_SESSION['csrf'];
$claveConfigurada = ajuste($pdo, 'clave_hash') !== null;

if ($autenticado) {
    $app = ajustesApp($pdo, $config);
    $resumen = resumenCiclo($pdo, $app['ciclo']);
    $inicioCiclo = ajuste($pdo, 'ciclo_inicio');
    $inicioCiclo = $inicioCiclo !== null ? (int) $inicioCiclo : $resumen['primera'];
    $historial = $pdo->query('SELECT * FROM historial ORDER BY id DESC')->fetchAll();
}
$v = (string) filemtime(__DIR__ . '/estilos.css');
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Ajustes · <?= $e($config['titulo']) ?></title>
    <meta name="theme-color" content="#f7f1ec" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#1d1a27" media="(prefers-color-scheme: dark)">
    <link rel="icon" type="image/png" href="iconos/icono-192.png?v=1">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="estilos.css?v=<?= $v ?>">
</head>
<body class="pagina-ajustes">
<div class="fondo" aria-hidden="true"><span></span><span></span><span></span><span></span></div>

<main class="contenedor contenedor-angosto">
    <header class="ajustes-cabecera">
        <a href="./" class="volver">← Volver al contador</a>
        <h1>Ajustes</h1>
        <p class="ajustes-sub"><?= $e($config['titulo']) ?></p>
    </header>

    <?php if ($flash): ?>
    <div class="mensaje mensaje-<?= $flash[1] === 'error' ? 'error' : 'ok' ?>" role="<?= $flash[1] === 'error' ? 'alert' : 'status' ?>">
        <?= $e($flash[0]) ?>
    </div>
    <?php endif ?>

    <?php if (!$autenticado): ?>
    <section class="tarjeta">
        <h2>Ingresar</h2>
        <?php if (!$claveConfigurada): ?>
        <p class="texto-suave">La clave de Ajustes todavía no fue configurada. Se define desde el servidor con <code>clave.php</code>.</p>
        <?php else: ?>
        <form method="post" action="ajustes.php">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="accion" value="ingresar">
            <label class="campo">
                <span>Clave</span>
                <input type="password" name="clave" required autocomplete="current-password" autofocus>
            </label>
            <button class="boton-principal"><span>Ingresar</span></button>
        </form>
        <?php endif ?>
    </section>

    <?php else: ?>
    <section class="tarjeta">
        <h2>Ciclo actual</h2>
        <dl class="resumen-ciclo">
            <div><dt>Recitaciones</dt><dd><?= $n($resumen['total']) ?></dd></div>
            <div><dt>Ofrendas</dt><dd><?= $n($resumen['ofrendas']) ?></dd></div>
            <div><dt>Practicantes</dt><dd><?= $n($resumen['practicantes']) ?></dd></div>
            <div><dt>Meta</dt><dd><?= $n($app['meta']) ?></dd></div>
        </dl>
        <p class="texto-suave">Desde: <?= $e(fecha($inicioCiclo)) ?></p>
    </section>

    <section class="tarjeta">
        <h2>Estadística personal</h2>
        <form method="post" action="ajustes.php" class="interruptor-fila">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="accion" value="personal">
            <input type="hidden" name="valor" value="<?= $app['personal'] ? '0' : '1' ?>">
            <div>
                <p class="interruptor-estado"><?= $app['personal'] ? 'Activada' : 'Desactivada' ?></p>
                <p class="texto-suave"><?= $app['personal']
                    ? 'Cada practicante puede poner un nombre privado para ver su propio aporte. Las ofrendas siguen siendo anónimas en la lista.'
                    : 'Todo aporte es anónimo: no se pide nombre y nadie ve cifras personales, así se evitan las comparaciones.' ?></p>
            </div>
            <button type="submit" class="interruptor" role="switch" aria-checked="<?= $app['personal'] ? 'true' : 'false' ?>"
                    aria-label="<?= $app['personal'] ? 'Desactivar' : 'Activar' ?> la estadística personal">
                <span></span>
            </button>
        </form>
    </section>

    <section class="tarjeta">
        <h2>Meta</h2>
        <form method="post" action="ajustes.php" class="fila-form">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="accion" value="meta">
            <label class="campo">
                <span>Recitaciones a alcanzar</span>
                <input type="number" name="meta" min="1" step="1" inputmode="numeric" value="<?= (int) $app['meta'] ?>" required>
            </label>
            <button class="boton-suave">Guardar</button>
        </form>
    </section>

    <section class="tarjeta tarjeta-peligro">
        <h2>Reiniciar el contador</h2>
        <p class="texto-suave">El contador vuelve a cero y empieza un ciclo nuevo. Lo acumulado hasta ahora
            (<strong><?= $n($resumen['total']) ?></strong> recitaciones) queda guardado en el historial.</p>
        <form method="post" action="ajustes.php" id="form-reiniciar">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="accion" value="reiniciar">
            <label class="campo">
                <span>Nombre de este ciclo <em>(opcional)</em></span>
                <input type="text" name="nombre" maxlength="80" placeholder="Ej.: Acumulación de primavera 2026">
            </label>
            <label class="casilla">
                <input type="checkbox" name="confirmar" value="1" required>
                <span>Entiendo que el contador vuelve a cero.</span>
            </label>
            <button class="boton-peligro">Reiniciar y guardar en el historial</button>
        </form>
    </section>

    <section class="tarjeta">
        <h2>Historial</h2>
        <?php if (!$historial): ?>
        <p class="texto-suave">Todavía no se reinició el contador. Cada reinicio guarda acá lo acumulado.</p>
        <?php else: ?>
        <ol class="historial">
            <?php foreach ($historial as $h): ?>
            <li>
                <div class="historial-cabeza">
                    <strong><?= $e($h['nombre'] !== '' ? $h['nombre'] : 'Ciclo ' . $h['ciclo']) ?></strong>
                    <span class="historial-total"><?= $n((int) $h['total']) ?></span>
                </div>
                <p class="texto-suave">
                    <?= $e(fecha($h['inicio'] === null ? null : (int) $h['inicio'], false)) ?> → <?= $e(fecha((int) $h['fin'], false)) ?>
                    · <?= $n((int) $h['ofrendas']) ?> ofrendas · <?= $n((int) $h['practicantes']) ?> practicantes
                    · meta <?= $n((int) $h['meta']) ?> (<?= (int) floor((int) $h['total'] * 100 / max(1, (int) $h['meta'])) ?>%)
                </p>
            </li>
            <?php endforeach ?>
        </ol>
        <?php endif ?>
    </section>

    <section class="tarjeta">
        <h2>Cambiar la clave</h2>
        <form method="post" action="ajustes.php">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="accion" value="clave">
            <label class="campo"><span>Clave actual</span>
                <input type="password" name="actual" required autocomplete="current-password"></label>
            <label class="campo"><span>Clave nueva <em>(mínimo 8 caracteres)</em></span>
                <input type="password" name="nueva" required minlength="8" autocomplete="new-password"></label>
            <label class="campo"><span>Repetir la clave nueva</span>
                <input type="password" name="repetir" required minlength="8" autocomplete="new-password"></label>
            <button class="boton-suave">Cambiar la clave</button>
        </form>
    </section>

    <form method="post" action="ajustes.php" class="salir">
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="accion" value="salir">
        <button class="boton-suave">Cerrar sesión</button>
    </form>

    <script>
        document.getElementById('form-reiniciar').addEventListener('submit', function (e) {
            if (!confirm('¿Reiniciar el contador? Lo acumulado se guarda en el historial y el contador vuelve a cero.')) {
                e.preventDefault();
            }
        });
    </script>
    <?php endif ?>
</main>
</body>
</html>
