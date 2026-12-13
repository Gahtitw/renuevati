<?php
// -- La prueba en vivo de una firma: cambias una letra y se pone en rojo.
/**
 * Prueba en vivo de una firma digital: se puede cambiar cualquier letra del texto firmado y el propio
 * navegador (no el servidor) dice si la firma todavía calza. Lo hace assets/js/firma.js con Web Crypto.
 */
function vista_firma_probar(string $contenido, string $firma, string $clave_publica): string
{
    $clave = preg_replace('/-----[A-Z ]+-----|\s+/', '', $clave_publica) ?? '';
    return '<div class="firma-prueba" data-firma-prueba data-firma="' . e(base64_encode($firma)) . '" data-clave="' . e($clave) . '" hidden>'
        . '<p class="firma-prueba__titulo">' . icono('pencil-square') . ' Cambia un dato y mira qué pasa</p>'
        . '<label for="firma-texto">Este es el texto firmado. Cambia una letra o un número: tu navegador lo comprueba al instante con la clave pública, sin preguntarle al servidor.</label>'
        . '<textarea id="firma-texto" rows="8" spellcheck="false" autocomplete="off">' . e($contenido) . '</textarea>'
        . '<p class="firma-prueba__estado" role="status" data-firma-estado></p>'
        . '<button class="boton boton--secundario boton--chico" type="button" data-firma-original>' . icono('arrow-counterclockwise') . ' Volver al original</button></div>';
}
