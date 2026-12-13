<?php
// -- Página «no encontrada»: aquí llega todo lo que no existe.
/**
 * Página "no encontrada". Apache envía aquí todo lo que no existe (.htaccess).
 */
require __DIR__ . '/app/nucleo/arranque.php';

error_pagina(404, 'No encontramos esa página',
    'Puede que la dirección esté mal escrita o que la página ya no exista.');
