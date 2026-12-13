<p style="margin:0 0 14px;">Hola, <?= e($nombre) ?>:</p>
<p style="margin:0 0 14px;">Borramos los datos de tu equipo y emitimos su certificado.</p>
<p style="margin:0 0 14px;padding:14px;background:#f1f5f2;border-radius:6px;">
  <strong><?= e($equipo) ?></strong><br>
  Certificado: <span style="font-family:'Courier New',monospace;font-weight:bold;"><?= e($codigo) ?></span><br>
  Método (NIST SP 800-88): <?= e($metodo) ?>
</p>
<?php $boton_texto = 'Ver y descargar mi certificado'; $boton_enlace = $enlace; require __DIR__ . '/_boton.php'; ?>
<p style="margin:0;font-size:14px;color:#5b6770;">Cualquier persona puede comprobar que el certificado es auténtico, sin ver tus datos, en<br><span style="word-break:break-all;"><?= e($verificar) ?></span></p>
