<p style="margin:0 0 14px;">La revisión diaria encontró una alteración en el registro de actividad.</p>
<p style="margin:0 0 14px;">El movimiento N° <?= e(numero_cl($roto['secuencia'])) ?> <?= $roto['motivo'] === 'falta'
    ? 'ya no está: fue borrado directamente en la base de datos.'
    : '(' . e(fecha_hora_cl($roto['creado_en'])) . ', ' . e(accion_nombre($roto['accion'])) . ') no coincide con su sello: fue modificado directamente en la base de datos.' ?></p>
<p style="margin:0;">Revisa quién tuvo acceso a la base y compáralo con el último respaldo. El detalle está en el panel, sección Registro de actividad.</p>
