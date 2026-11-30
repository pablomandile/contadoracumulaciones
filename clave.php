<?php
declare(strict_types=1);

// Define la clave de la pantalla de Ajustes. Solo por consola (SSH), nunca desde la web:
//   echo 'la-clave-nueva' | php clave.php
// La clave se lee de la entrada estándar para que no quede en la lista de procesos.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require __DIR__ . '/config.php';
require __DIR__ . '/db.php';

$clave = trim((string) fgets(STDIN));
if (mb_strlen($clave) < 8) {
    fwrite(STDERR, "La clave tiene que tener al menos 8 caracteres.\nUso: echo 'clave-nueva' | php clave.php\n");
    exit(1);
}

guardarAjuste(conectar($config['db']), 'clave_hash', password_hash($clave, PASSWORD_DEFAULT));
echo "Clave de Ajustes actualizada.\n";
