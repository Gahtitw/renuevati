<?php
/**
 * Ejemplo de configuración local.
 *
 * 1. Copia este archivo como config.local.php (en esta misma carpeta).
 * 2. Completa los datos de tu base de datos.
 * 3. Genera una clave secreta con:  php -r "echo bin2hex(random_bytes(32));"
 *
 * config.local.php no se sube a git.
 */
return [
    'app' => [
        'entorno'       => 'desarrollo',
        'clave_secreta' => 'PEGA_AQUI_UNA_CLAVE_ALEATORIA_DE_64_CARACTERES',
    ],
    'bd' => [
        'host'       => '127.0.0.1',
        'puerto'     => 3306,
        'nombre'     => 'renuevati',
        'usuario'    => 'root',
        'contrasena' => '',
    ],
];
