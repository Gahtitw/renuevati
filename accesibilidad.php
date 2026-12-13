<?php
// -- Aquí explico cómo hice el sitio accesible (letra grande, teclado, contraste), como pide la norma WCAG.
/**
 * Declaración de accesibilidad (RNF-15: WCAG 2.1 nivel AA).
 */
require __DIR__ . '/app/nucleo/arranque.php';

vista_cabecera([
    'titulo' => 'Accesibilidad',
    'descripcion' => 'Cómo está pensado RenuevaTI para que cualquier persona pueda usarlo y cómo avisarnos si encuentras una barrera.',
]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Accesibilidad</h1>
    <p class="bajada">Queremos que cualquier persona pueda entregar un equipo y seguir su recorrido, use el dispositivo que use.</p>
  </header>

  <div class="prosa">
    <p>Este sitio se construye siguiendo las Pautas de Accesibilidad para el Contenido Web (WCAG) 2.1 en su nivel AA.</p>

    <h2>Qué hicimos para que sea accesible</h2>
    <ul>
      <li><strong>Letra ajustable.</strong> El botón con las letras “Aa” del menú agranda el texto de todo el sitio en dos niveles. Tu elección se recuerda en ese navegador. También puedes usar el zoom de tu navegador hasta 200 % sin perder contenido.</li>
      <li><strong>Contraste.</strong> Los textos cumplen una relación de contraste de al menos 4,5:1 con su fondo.</li>
      <li><strong>Teclado.</strong> Todo se puede usar sin mouse. El elemento activo siempre se marca con un borde visible y el enlace “Saltar al contenido” evita recorrer el menú en cada página.</li>
      <li><strong>Lectores de pantalla.</strong> Los campos tienen etiqueta, los errores de los formularios se anuncian y explican cómo corregirlos, y los íconos decorativos se ocultan a los lectores.</li>
      <li><strong>Sin depender del color.</strong> Los estados y avisos usan también texto e íconos, no solo un color.</li>
      <li><strong>Celulares.</strong> Las páginas se adaptan desde 360 píxeles de ancho y los botones tienen un tamaño cómodo para tocar.</li>
      <li><strong>Movimiento reducido.</strong> Si tu sistema tiene activada la opción de reducir animaciones, el sitio no las muestra.</li>
    </ul>

    <h2>Limitaciones que conocemos</h2>
    <ul>
      <li>El mapa de puntos de acopio es un contenido visual. Como alternativa, la lista junto al mapa tiene los mismos puntos con su dirección y horario, y se puede filtrar por comuna.</li>
      <li>El mapa del disco del Laboratorio forense es visual. Cada paso también se explica con texto, los archivos recuperados se listan con su nombre y el mapa se puede recorrer con las flechas del teclado.</li>
      <li>Los certificados se entregan en PDF. Sus datos principales también se pueden consultar en la página <a href="<?= e(url('verificar.php')) ?>">Verificar certificado</a>.</li>
    </ul>

    <h2>Cuéntanos si algo no funciona</h2>
    <p>Si encuentras una barrera o algo que no puedes usar, <a href="<?= e(url('contacto.php')) ?>">escríbenos</a>. Indica la página y qué intentabas hacer; respondemos en un plazo de dos días hábiles.</p>
  </div>
</div>

<?php vista_pie();
