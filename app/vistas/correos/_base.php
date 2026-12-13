<?php
/**
 * Marco común de todos los correos. Recibe $asunto y $cuerpo (HTML ya armado
 * por la plantilla de cada correo). Los correos usan estilos en línea porque
 * los programas de correo no leen hojas de estilo externas.
 */
?>
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($asunto) ?></title></head>
<body style="margin:0;padding:0;background:#f1f5f2;font-family:Arial,Helvetica,sans-serif;color:#1d262b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f2;padding:32px 12px;">
<tr><td align="center">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #d5ddd8;border-radius:10px;">
    <tr><td style="padding:22px 32px;border-bottom:3px solid #2f7252;font-size:20px;font-weight:bold;color:#2f7252;">Renueva<span style="color:#2f3a42;">TI</span></td></tr>
    <tr><td style="padding:28px 32px;font-size:16px;line-height:1.55;"><?= $cuerpo ?></td></tr>
    <tr><td style="padding:18px 32px;border-top:1px solid #e3e9e5;font-size:13px;line-height:1.5;color:#5b6770;">
      Este es un correo automático de RenuevaTI; no respondas a esta dirección.
      Si necesitas ayuda, escríbenos a <?= e(config('correo.contacto')) ?>.
    </td></tr>
  </table>
</td></tr>
</table>
</body>
</html>
