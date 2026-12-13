<?php
// -- Botones del ingreso con huella (apagado por ahora).
/**
 * Llaves de acceso en pantalla: el botón de los ingresos y la lista de llaves de una cuenta.
 */

/** Botón «Ingresar con huella, rostro o PIN». Aparece solo si el navegador puede usarlo. */
function vista_llave_ingresar(): string
{
    if (!llaves_activas() || !webauthn_disponible()) {
        return '';
    }
    return '<div class="llave-ingreso" data-llave-caja hidden><p class="llave-ingreso__o"><span>o</span></p>'
        . '<button class="boton boton--secundario boton--ancho" type="button" data-llave-ingresar data-api="' . e(url('api/llave.php')) . '" data-csrf="' . e(csrf_token()) . '">'
        . icono('fingerprint') . ' Ingresar con huella, rostro o PIN</button>'
        . '<p class="llave-ingreso__aviso" role="status" data-llave-aviso></p></div>';
}

/** Las llaves de la cuenta y el formulario para agregar otra. $destino: página que recibe el "eliminar". */
function vista_llaves(array $actor, string $destino): string
{
    $llaves = llaves_de($actor);
    $html = '<p>Entra sin escribir tu contraseña: con la huella, el rostro o el PIN de tu celular o computador. Tu huella nunca sale del dispositivo; a RenuevaTI solo llega una clave pública.'
        . ($actor['tipo'] === 'trabajador' ? ' Con una llave no necesitas el código del correo.' : '') . '</p>';
    if ($llaves) {
        $html .= '<ul class="llaves">';
        foreach ($llaves as $l) {
            $html .= '<li>' . icono('key') . '<div><strong>' . e($l['nombre']) . '</strong><small>Creada el ' . e(fecha_cl($l['creado_en']))
                . ($l['usado_en'] ? ' · usada por última vez el ' . e(fecha_hora_cl($l['usado_en'])) : ' · sin usar todavía')
                . ($l['sincronizada'] ? ' · respaldada en la cuenta del dispositivo' : '') . '</small></div>'
                . '<form method="post" action="' . e(url($destino)) . '">' . csrf_campo() . '<input type="hidden" name="accion" value="eliminar_llave"><input type="hidden" name="llave" value="' . (int) $l['id'] . '">'
                . '<button class="boton boton--texto boton--chico" type="submit">Eliminar<span class="solo-lectores"> la llave ' . e($l['nombre']) . '</span></button></form></li>';
        }
        $html .= '</ul>';
    }
    if (!webauthn_disponible()) {
        return $html . vista_aviso('info', 'Las llaves de acceso solo funcionan con https o en localhost: abre el sitio con una de esas direcciones para agregar una.');
    }
    return $html . '<form class="llave-agregar" data-llave-agregar data-api="' . e(url('api/llave.php')) . '" data-csrf="' . e(csrf_token()) . '">'
        . vista_campo(['nombre' => 'nombre', 'etiqueta' => 'Nombre de la llave', 'valor' => '', 'opcional' => true, 'atributos' => ['id' => 'llave-nombre', 'maxlength' => 60, 'placeholder' => 'Mi notebook', 'autocomplete' => 'off']])
        . '<button class="boton boton--secundario" type="submit">' . icono('fingerprint') . ' Agregar una llave de acceso</button>'
        . '<p class="nota-chica" role="status" data-llave-aviso></p></form>';
}
