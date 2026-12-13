<p style="margin:0 0 14px;">Se agregó un reporte y <?= (int) $cantidad === 1 ? 'un equipo que está en la planta coincide' : (int) $cantidad . ' equipos que están en la planta coinciden' ?> con él.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">
  Serie o IMEI: <strong><?= e($serie) ?></strong><br>
  N° de denuncia: <?= e($denuncia) ?>
</p>
<p style="margin:0;">Quedó retenido y no se procesará hasta que un supervisor resuelva el caso. Al dueño solo le aparece “En revisión”.</p>
