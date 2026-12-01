<?php
declare(strict_types=1);
$config = require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
$e = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
try {
    $app = ajustesApp(conectar($config['db']), $config);
} catch (Throwable $err) {
    error_log('[contador-mantras] ' . $err->getMessage());
    $app = ['personal' => false, 'meta' => (int) $config['meta'], 'ciclo' => 1];
}
header('Cache-Control: no-cache');
$v = (string) max(filemtime(__DIR__ . '/estilos.css'), filemtime(__DIR__ . '/app.js'));
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($config['titulo']) ?></title>
    <meta name="description" content="Tablero colectivo para sumar las recitaciones de la oración de refugio.">
    <meta name="theme-color" content="#f7f1ec" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#1d1a27" media="(prefers-color-scheme: dark)">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Refugio">
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="icon" type="image/png" href="iconos/icono-192.png?v=1">
    <link rel="apple-touch-icon" href="iconos/apple-touch-icon.png?v=1">
    <script>
        // Chrome avisa que la app se puede instalar apenas carga la página,
        // antes que app.js: el aviso se guarda acá para que el botón lo use después.
        (function () {
            window.__pwaInstalar = { aviso: null, instalada: false };
            window.addEventListener('beforeinstallprompt', function (e) {
                e.preventDefault();
                window.__pwaInstalar.aviso = e;
                window.dispatchEvent(new CustomEvent('pwa:instalable'));
            });
            window.addEventListener('appinstalled', function () {
                window.__pwaInstalar.aviso = null;
                window.__pwaInstalar.instalada = true;
                window.dispatchEvent(new CustomEvent('pwa:instalada'));
            });
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="estilos.css?v=<?= $v ?>">
</head>
<body>
<div class="fondo" aria-hidden="true"><span></span><span></span><span></span><span></span></div>

<main class="contenedor">
    <button type="button" id="instalar" class="instalar" hidden>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0-4.5-4.5M12 15l4.5-4.5M5 19.5h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Instalar app
    </button>

    <header class="cabecera">
        <svg class="loto" viewBox="0 0 120 76" aria-hidden="true">
            <defs>
                <linearGradient id="petalo-a" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#f6c6d4"/><stop offset="1" stop-color="#b9a5e3"/>
                </linearGradient>
                <linearGradient id="petalo-b" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#fbd9c8"/><stop offset="1" stop-color="#f0a9b8"/>
                </linearGradient>
            </defs>
            <path d="M60 64 C40 67 20 57 9 41 C28 38 48 48 60 64Z" fill="url(#petalo-b)" opacity=".75"/>
            <path d="M60 64 C80 67 100 57 111 41 C92 38 72 48 60 64Z" fill="url(#petalo-b)" opacity=".75"/>
            <path d="M60 63 C43 57 33 41 35 21 C50 27 58 44 60 63Z" fill="url(#petalo-a)" opacity=".85"/>
            <path d="M60 63 C77 57 87 41 85 21 C70 27 62 44 60 63Z" fill="url(#petalo-a)" opacity=".85"/>
            <path d="M60 6 C73 22 73 47 60 63 C47 47 47 22 60 6Z" fill="url(#petalo-a)"/>
            <path d="M30 70 Q60 76 90 70" stroke="#c9b8ea" stroke-width="2" fill="none" stroke-linecap="round"/>
        </svg>
        <p class="sobretitulo">Práctica colectiva · siempre anónima</p>
        <h1><?= $e($config['titulo']) ?></h1>
        <blockquote class="oracion">
            <p><?= $e($config['mantra']) ?></p>
        </blockquote>
        <details class="plan">
            <summary>¿Qué haremos?</summary>
            <ul>
                <li>Haremos una ofrenda de la gran guía preliminar del refugio durante todo el 2027.</li>
                <li>Hasta el 19/03 ofreceremos la acumulación de la oración del refugio a nuestro Guía Espiritual que hayamos acumulado entre todos.</li>
                <li>La acumulación podés hacerla en el contexto de tu práctica formal, si tenés dudas podés conversar con tu maestro.</li>
                <li>Si no tenés una práctica formal podés acumular la recitación de la oración del refugio.</li>
                <li>Se puede sumar cualquier cantidad de recitaciones, no hace falta que sea un mala completo.</li>
            </ul>
        </details>
    </header>

    <section class="tarjeta tarjeta-total volteable" id="tarjeta-total" aria-labelledby="titulo-total">
        <div class="cara cara-frente">
        <h2 id="titulo-total" class="solo-lectores">Total acumulado</h2>
        <div class="anillo">
            <svg viewBox="0 0 220 220" aria-hidden="true">
                <defs>
                    <linearGradient id="grad-anillo" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#b6a2e6"/>
                        <stop offset=".55" stop-color="#f0a9c0"/>
                        <stop offset="1" stop-color="#f6c08f"/>
                    </linearGradient>
                </defs>
                <circle class="anillo-pista" cx="110" cy="110" r="96"/>
                <circle class="anillo-progreso" id="anillo-progreso" cx="110" cy="110" r="96"/>
            </svg>
            <div class="anillo-centro">
                <span class="etiqueta">recitaciones</span>
                <strong id="total" aria-live="polite">0</strong>
                <span id="meta-texto" class="meta-texto">&nbsp;</span>
            </div>
        </div>
        <dl class="estadisticas<?= $app['personal'] ? '' : ' tres' ?>">
            <div class="estadistica e-hoy"><dt>Hoy</dt><dd id="hoy">0</dd></div>
            <div class="estadistica e-practicantes"><dt>Practicantes</dt><dd id="practicantes">0</dd></div>
            <div class="estadistica e-ofrendas"><dt>Ofrendas</dt><dd id="ofrendas">0</dd></div>
            <?php if ($app['personal']): ?>
            <div class="estadistica e-mio"><dt>Tu aporte</dt><dd id="mio">—</dd><small id="mio-ayuda">Poné tu nombre para verlo</small></div>
            <?php endif ?>
        </dl>
        </div>
        <figure class="cara cara-dorso cita" hidden>
            <blockquote><p><?= $e($config['cita']) ?></p></blockquote>
            <figcaption><cite><?= $e($config['cita_obra']) ?></cite><span><?= $e($config['cita_autor']) ?></span></figcaption>
        </figure>
    </section>

    <div class="columnas">
        <section class="tarjeta tarjeta-sumar" aria-labelledby="titulo-sumar">
            <h2 id="titulo-sumar">Sumá tus recitaciones</h2>

            <?php if ($app['personal']): ?>
            <div class="campo campo-usuario">
                <label for="nombre">Tu nombre o usuario <em>(opcional y privado)</em></label>
                <input id="nombre" type="text" maxlength="60" placeholder="Dejalo vacío para sumar sin registro" autocomplete="nickname" aria-describedby="nombre-ayuda">
                <small id="nombre-ayuda">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 11V8a5 5 0 0 1 10 0v3M6 11h12v9H6z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                    Nunca se muestra: todas las ofrendas son anónimas. Solo sirve para ver tu aporte personal desde cualquier dispositivo. Elegí algo propio: quien escriba exactamente lo mismo verá las mismas cifras.
                </small>
            </div>

            <div id="personal" class="personal" hidden aria-live="polite">
                <p class="personal-titulo">Tu aporte personal</p>
                <dl>
                    <div><dt>Total</dt><dd id="personal-total">0</dd></div>
                    <div><dt>Hoy</dt><dd id="personal-hoy">0</dd></div>
                    <div><dt>Ofrendas</dt><dd id="personal-ofrendas">0</dd></div>
                </dl>
                <p id="personal-desde" class="personal-desde"></p>
            </div>
            <?php else: ?>
            <p class="nota-anonima">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 11V8a5 5 0 0 1 10 0v3M6 11h12v9H6z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                Tu aporte es anónimo: no se pide nombre ni se registra quién ofrece. Se registra cada recitación individual no el mala completo. Todo suma a la acumulación de la sangha.
            </p>
            <?php endif ?>

            <div class="pestanas" role="tablist" aria-label="Forma de sumar">
                <button type="button" role="tab" id="tab-cantidad" aria-controls="panel-cantidad" aria-selected="true">Ya las conté</button>
                <button type="button" role="tab" id="tab-mala" aria-controls="panel-mala" aria-selected="false" tabindex="-1">Contar ahora</button>
                <span class="pestanas-indicador" aria-hidden="true"></span>
            </div>

            <div id="panel-cantidad" role="tabpanel" aria-labelledby="tab-cantidad">
                <form id="form-cantidad" novalidate>
                    <label class="campo">
                        <span>¿Cuántas veces la recitaste?</span>
                        <input id="cantidad" type="number" inputmode="numeric" min="1" max="<?= (int) $config['max_por_ofrenda'] ?>" step="1" placeholder="Ej.: 108" required>
                    </label>
                    <div class="atajos" aria-label="Sumar rápido">
                        <button type="button" data-sumar="21">+21</button>
                        <button type="button" data-sumar="108">+108</button>
                        <button type="button" data-sumar="1080">+1.080</button>
                        <button type="button" data-limpiar>Borrar</button>
                    </div>
                    <button type="submit" class="boton-principal" id="ofrecer-cantidad">
                        <span>Ofrecer al total</span>
                    </button>
                </form>
            </div>

            <div id="panel-mala" role="tabpanel" aria-labelledby="tab-mala" hidden>
                <div class="mala">
                    <svg id="cuentas" viewBox="0 0 300 300" aria-hidden="true"></svg>
                    <button type="button" id="tocar" class="tocar" aria-label="Contar una recitación">
                        <strong id="mala-cuenta">0</strong>
                        <span id="mala-vuelta">vuelta 1 · 0/108</span>
                    </button>
                </div>
                <p class="ayuda">Tocá el círculo con cada recitación<span class="solo-escritorio"> (o usá la barra espaciadora)</span>. La cuenta se guarda en este dispositivo aunque cierres la página.</p>
                <div class="acciones">
                    <button type="button" id="mala-restar" class="boton-suave" aria-label="Restar una">−1</button>
                    <button type="button" id="mala-reiniciar" class="boton-suave">Reiniciar</button>
                    <button type="button" id="mala-ofrecer" class="boton-principal" disabled><span>Ofrecer al total</span></button>
                </div>
            </div>
        </section>

        <section class="tarjeta tarjeta-recientes volteable" id="tarjeta-recientes">
            <div class="cara cara-frente">
                <h2>Ofrendas recientes</h2>
                <ul id="recientes" class="recientes">
                    <li class="vacio">Cargando…</li>
                </ul>
            </div>
            <div class="cara cara-dorso" hidden>
                <h2>Acumulado por día</h2>
                <ol id="por-dia" class="por-dia">
                    <li class="vacio">Cargando…</li>
                </ol>
            </div>
        </section>
    </div>

    <footer class="pie">
        <span class="pie-adorno" aria-hidden="true">❀</span>
        <p><?= $e($config['dedicatoria']) ?></p>
        <a class="pie-ajustes" href="ajustes.php">Ajustes</a>
    </footer>
</main>

<div id="aviso" class="aviso" role="status" aria-live="polite"></div>

<dialog id="instructivo" class="instructivo" aria-labelledby="instructivo-titulo">
    <img src="iconos/icono-192.png?v=1" alt="" width="72" height="72">
    <h2 id="instructivo-titulo">Instalar en tu dispositivo</h2>
    <p id="instructivo-texto"></p>
    <form method="dialog"><button class="boton-principal"><span>Entendido</span></button></form>
</dialog>

<script>
    window.CONFIG = <?= json_encode([
        'meta' => $app['meta'],
        'maxPorOfrenda' => (int) $config['max_por_ofrenda'],
        'personal' => $app['personal'],
    ], JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="app.js?v=<?= $v ?>" defer></script>
</body>
</html>
