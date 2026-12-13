<?php
// -- La configuración general: aquí se cambian los valores del sistema.
/**
 * Configuración por defecto de RenuevaTI.
 *
 * Aquí NO van claves ni contraseñas. Los valores propios de cada instalación
 * (base de datos, clave secreta, entorno) se escriben en config.local.php,
 * que no se sube a git y reemplaza lo que haga falta de este archivo.
 */
return [
    'app' => [
        'nombre'        => 'RenuevaTI',
        // 'desarrollo' muestra los errores y habilita la bandeja de correos simulados.
        'entorno'       => 'produccion',
        // null = se detecta sola a partir de la carpeta (por ejemplo /renuevati).
        'url_base'      => null,
        // Dirección completa del sitio para los enlaces de los correos,
        // por ejemplo https://www.renuevati.cl. null = se usa la de la petición.
        'url_publica'   => null,
        // Cadena aleatoria larga. Firma los códigos de ingreso y las huellas de IP.
        'clave_secreta' => '',
        'zona_horaria'  => 'America/Santiago',
        // En producción: true redirige todo a HTTPS (RNF-02).
        'forzar_https'  => false,
    ],

    'bd' => [
        'host'       => '127.0.0.1',
        'puerto'     => 3306,
        'nombre'     => 'renuevati',
        'usuario'    => 'root',
        'contrasena' => '',
    ],

    'correo' => [
        // 'archivo' guarda cada correo en storage/correos (para desarrollo con XAMPP).
        // 'mail' usa la función mail() de PHP con el servidor configurado en php.ini.
        'modo'             => 'archivo',
        'remitente'        => 'no-responder@renuevati.cl',
        'remitente_nombre' => 'RenuevaTI',
        'contacto'         => 'contacto@renuevati.cl',
    ],

    // Reglas de seguridad de las cuentas (RF-03, RF-05, RF-06, RF-07, RNF-04).
    'seguridad' => [
        'contrasena_minimo'    => 10,   // caracteres
        'intentos_maximos'     => 5,    // ingresos fallidos seguidos
        'bloqueo_minutos'      => 15,
        'sesion_usuario_min'   => 120,  // inactividad en páginas de persona o empresa
        'sesion_interna_min'   => 30,   // inactividad en páginas de trabajadores
        'confirmar_horas'      => 24,   // vigencia del enlace de confirmación
        'recuperar_minutos'    => 30,   // vigencia del enlace de recuperación
        'codigo_minutos'       => 10,   // vigencia del código de 6 dígitos
        'codigo_intentos'      => 5,
        'codigo_reenvio_seg'   => 30,
        // Entrar con huella, rostro o PIN (llaves de acceso, WebAuthn). Apagado: no se pudo probar en el PC de desarrollo
        // (no tiene lector de huella ni Windows Hello). El código sigue en app/servicios/webauthn.php; con true vuelve todo.
        'llaves_acceso'        => false,
    ],

    // Planta de RenuevaTI: desde aquí sale y aquí vuelve el camión en la ruta sugerida.
    // Son valores de ejemplo; la dirección real se escribe en config.local.php.
    'planta' => [
        'nombre'   => 'Planta RenuevaTI (Pudahuel)',
        'latitud'  => -33.4425,
        'longitud' => -70.7460,
    ],

    // Firma digital de los certificados. Si OpenSSL no encuentra su archivo de
    // configuración al crear la clave, se indica aquí la ruta de openssl.cnf.
    'firma' => [
        'openssl_cnf' => null,
    ],

    // Respaldo diario de la base (RNF-13). Lo hace tareas/respaldo.php.
    'respaldo' => [
        // Programa mysqldump. En XAMPP está en esta ruta; en Linux basta 'mysqldump'.
        'mysqldump' => 'C:/xampp/mysql/bin/mysqldump.exe',
        'dias'      => 30,   // los respaldos más antiguos se borran solos
    ],
];
