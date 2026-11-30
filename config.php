<?php
// Ajustes del contador. Cambiá estos valores y recargá la página.
// Si existe config.local.php (no se versiona), sus valores pisan a estos: sirve
// para que en el servidor la base viva fuera de la carpeta pública.
$config = [
    'titulo'   => 'Acumulación de Refugio',
    'mantra'   => 'Yo y todos los seres sintientes nos refugiamos en Buda, el Dharma y la Sangha hasta que alcancemos la iluminación.',
    'dedicatoria' => 'Que por este mérito todos los seres alcancen la felicidad y sus causas, y se liberen del sufrimiento y sus causas.',

    // Easter egg: se ve al tocar la tarjeta del total (no hay ningún botón que lo anuncie).
    'cita' => 'Temeroso del samsara, he comprendido que las Tres Joyas poseen el poder completo para protegernos. La verdadera naturaleza de la práctica de refugio es, habiendo generado temor y fe, ampararnos con sinceridad en las Tres Joyas. Tú, Omnisciente Yhe Tsongkhapa, bien lo sabes.',
    'cita_obra'  => 'El camino gozoso de buena fortuna',
    'cita_autor' => 'Gueshe Kelsang Gyatso',

    // Meta de la acumulación (se muestra el anillo de progreso hacia este número).
    'meta' => 100000,

    // Máximo que se puede sumar de una sola vez (evita errores de tipeo como 1080000).
    'max_por_ofrenda' => 50000,

    // Durante cuántos minutos alguien puede deshacer lo que sumó desde su dispositivo.
    'minutos_para_deshacer' => 30,

    // Cuántas ofrendas puede hacer un mismo dispositivo/IP cada 10 minutos.
    'limite_cada_10_min' => 20,

    'zona_horaria' => 'America/Argentina/Buenos_Aires',

    // Dónde se guarda la base SQLite. La carpeta data/ está bloqueada con .htaccess.
    'db' => __DIR__ . '/data/mantras.sqlite',
];

$local = __DIR__ . '/config.local.php';
return is_file($local) ? array_replace($config, require $local) : $config;
