<?php
/** Botón de los correos. Recibe $boton_texto y $boton_enlace. */
?>
<p style="margin:26px 0;"><a href="<?= e($boton_enlace) ?>" style="display:inline-block;background:#2f7252;color:#ffffff;text-decoration:none;font-weight:bold;padding:13px 24px;border-radius:6px;"><?= e($boton_texto) ?></a></p>
<p style="font-size:13px;color:#5b6770;margin:0 0 18px;">Si el botón no funciona, copia esta dirección en tu navegador:<br><span style="word-break:break-all;"><?= e($boton_enlace) ?></span></p>
