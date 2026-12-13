<?php
// -- Crea el primer administrador desde la consola.
/**
 * RenuevaTI · Crea un administrador desde la consola. Sirve para la primera
 * instalación, cuando todavía no existe nadie que pueda entrar a crear trabajadores:
 *
 *     C:\xampp\php\php.exe tareas\crear-administrador.php "Nombre Apellido" correo@empresa.cl
 *
 * No pide ni guarda una contraseña: la persona recibe un enlace (válido 24 horas)
 * para fijarla ella misma. En desarrollo ese correo queda en storage/correos.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

if (!es_cli()) {
    exit('Esta tarea se ejecuta desde la consola.');
}
if ($argc < 3) {
    exit("Uso: php tareas/crear-administrador.php \"Nombre Apellido\" correo@empresa.cl\n");
}

$errores = trabajador_guardar(null, ['nombre' => $argv[1], 'correo' => $argv[2], 'rol' => 'administrador'], []);
if ($errores) {
    exit("No se creó el administrador:\n - " . implode("\n - ", $errores) . "\n");
}

echo 'Administrador creado: ' . correo_normalizar($argv[2]) . ".\n";
echo correo_simulado()
    ? "El enlace para fijar la contraseña quedó en storage/correos (se ve en herramientas/correos.php).\n"
    : "Se le envió un correo con el enlace para fijar la contraseña (vence en 24 horas).\n";
