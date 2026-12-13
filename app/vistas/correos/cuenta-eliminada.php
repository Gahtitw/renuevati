<p style="margin:0 0 14px;">Hola<?= $nombre !== '' ? ', ' . e($nombre) : '' ?>:</p>
<p style="margin:0 0 14px;">Eliminamos tu cuenta de RenuevaTI y tus datos personales, tal como lo pediste.</p>
<p style="margin:0 0 14px;">Los equipos que ya habías entregado siguen su camino como donaciones anónimas. Sus certificados de borrado siguen siendo válidos.</p>
<p style="margin:0;">Si no pediste esto, escríbenos de inmediato a <?= e(config('correo.contacto')) ?>.</p>
