<?php
declare(strict_types=1);

function conectar(string $ruta): PDO
{
    $dir = dirname($ruta);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $pdo = new PDO('sqlite:' . $ruta, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('CREATE TABLE IF NOT EXISTS ofrendas (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        nombre      TEXT    NOT NULL DEFAULT \'\',
        cantidad    INTEGER NOT NULL,
        dispositivo TEXT    NOT NULL,
        ip          TEXT    NOT NULL DEFAULT \'\',
        creado      INTEGER NOT NULL
    )');

    // 'usuario' guarda la huella (hash con sal) del nombre que elige cada practicante,
    // nunca el nombre en claro. La columna 'nombre' quedó de la primera versión y ya no se usa.
    // 'ciclo' agrupa las ofrendas entre un reinicio del contador y el siguiente.
    $columnas = array_column($pdo->query('PRAGMA table_info(ofrendas)')->fetchAll(), 'name');
    if (!in_array('usuario', $columnas, true)) {
        $pdo->exec('ALTER TABLE ofrendas ADD COLUMN usuario TEXT NOT NULL DEFAULT \'\'');
    }
    if (!in_array('ciclo', $columnas, true)) {
        $pdo->exec('ALTER TABLE ofrendas ADD COLUMN ciclo INTEGER NOT NULL DEFAULT 1');
    }
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_ofrendas_creado ON ofrendas (creado)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_ofrendas_dispositivo ON ofrendas (dispositivo)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_ofrendas_usuario ON ofrendas (usuario)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_ofrendas_ciclo ON ofrendas (ciclo)');

    $pdo->exec('CREATE TABLE IF NOT EXISTS ajustes (
        clave TEXT PRIMARY KEY,
        valor TEXT NOT NULL
    )');

    // Un registro por cada reinicio: lo acumulado en ese ciclo.
    $pdo->exec('CREATE TABLE IF NOT EXISTS historial (
        id           INTEGER PRIMARY KEY AUTOINCREMENT,
        ciclo        INTEGER NOT NULL,
        nombre       TEXT    NOT NULL DEFAULT \'\',
        inicio       INTEGER,
        fin          INTEGER NOT NULL,
        total        INTEGER NOT NULL,
        ofrendas     INTEGER NOT NULL,
        practicantes INTEGER NOT NULL,
        meta         INTEGER NOT NULL
    )');

    $pdo->exec('CREATE TABLE IF NOT EXISTS intentos_acceso (
        ip     TEXT    NOT NULL,
        creado INTEGER NOT NULL
    )');

    return $pdo;
}

/** Sal propia de cada instalación, para no guardar IPs ni identificadores en claro. */
function sal(string $ruta): string
{
    $archivo = dirname($ruta) . '/.sal';
    if (!is_file($archivo)) {
        file_put_contents($archivo, bin2hex(random_bytes(16)));
    }
    return trim((string) file_get_contents($archivo));
}

function ajuste(PDO $pdo, string $clave, ?string $porDefecto = null): ?string
{
    $st = $pdo->prepare('SELECT valor FROM ajustes WHERE clave = ?');
    $st->execute([$clave]);
    $valor = $st->fetchColumn();
    return $valor === false ? $porDefecto : (string) $valor;
}

function guardarAjuste(PDO $pdo, string $clave, string $valor): void
{
    $pdo->prepare('INSERT OR REPLACE INTO ajustes (clave, valor) VALUES (?, ?)')->execute([$clave, $valor]);
}

/** Ajustes que cambian el comportamiento público de la app. */
function ajustesApp(PDO $pdo, array $config): array
{
    return [
        'personal' => ajuste($pdo, 'estadistica_personal', '0') === '1',
        'meta'     => (int) ajuste($pdo, 'meta', (string) $config['meta']),
        'ciclo'    => (int) ajuste($pdo, 'ciclo_actual', '1'),
    ];
}

/** Practicantes: se cuentan por dispositivo, haya o no nombre. */
function resumenCiclo(PDO $pdo, int $ciclo): array
{
    $st = $pdo->prepare('SELECT COALESCE(SUM(cantidad), 0) AS total, COUNT(*) AS ofrendas,
        COUNT(DISTINCT dispositivo) AS practicantes,
        MIN(creado) AS primera
        FROM ofrendas WHERE ciclo = ?');
    $st->execute([$ciclo]);
    $f = $st->fetch();
    return [
        'total'        => (int) $f['total'],
        'ofrendas'     => (int) $f['ofrendas'],
        'practicantes' => (int) $f['practicantes'],
        'primera'      => $f['primera'] === null ? null : (int) $f['primera'],
    ];
}
