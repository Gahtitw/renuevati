<?php
// -- Términos y condiciones del servicio.
/**
 * Términos y condiciones del servicio.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$umbral = (int) parametro('umbral_empresa', '20');
$plazo = (int) parametro('plazo_empresas_h', '72');

vista_cabecera([
    'titulo' => 'Términos y condiciones',
    'descripcion' => 'Condiciones para entregar equipos y usar las cuentas de RenuevaTI.',
]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Términos y condiciones</h1>
    <p class="bajada">Las reglas para usar RenuevaTI, escritas para que se entiendan.</p>
  </header>

  <div class="prosa">
    <p class="prosa__fecha">Última actualización: 24 de noviembre de 2026.</p>

    <h2>1. Qué es RenuevaTI</h2>
    <p>RenuevaTI recibe computadores, celulares y otros equipos tecnológicos en desuso en la Región Metropolitana. Borra sus datos con un certificado verificable y les da un destino: donación, venta como equipo reacondicionado o reciclaje con un gestor autorizado, que recupera sus piezas y materiales.</p>
    <p>Al crear una cuenta o entregar un equipo aceptas estos términos y la <a href="<?= e(url('privacidad.php')) ?>">política de privacidad</a>.</p>

    <h2>2. Tu cuenta</h2>
    <ul>
      <li>Debes ser mayor de 18 años y entregar datos verdaderos.</li>
      <li>La cuenta se activa cuando confirmas tu correo. El enlace vence en 24 horas.</li>
      <li>Eres responsable de cuidar tu contraseña. Si crees que alguien más entró a tu cuenta, cámbiala y avísanos.</li>
      <li>Las cuentas de empresa se revisan antes de quedar activas. Respondemos en un plazo de <?= $plazo ?> horas desde que confirmas el correo.</li>
    </ul>

    <h2>3. Entrega de equipos</h2>
    <ul>
      <li>Solo puedes entregar equipos que sean tuyos o que estés autorizado a entregar. Al dejar un equipo, cedes su propiedad a RenuevaTI para que le dé el destino que corresponda.</li>
      <li>La entrega es definitiva: una vez que el equipo sale del punto de acopio no es posible devolverlo.</li>
      <li>Un equipo dejado sin cuenta o sin sticker se considera una donación anónima: no suma puntos y no tiene seguimiento.</li>
      <li>Antes de entregar un celular, tablet o Mac, cierra tu cuenta de Google o iCloud. Un equipo con la cuenta bloqueada solo puede ir a reciclaje.</li>
      <li>No recibimos equipos con baterías hinchadas, dañadas o con fugas. Si tienes uno, <a href="<?= e(url('contacto.php')) ?>">escríbenos</a> antes de llevarlo.</li>
    </ul>

    <h2>4. Tus datos y el certificado de borrado</h2>
    <p>Borramos los datos de todo equipo que los guarde antes de decidir su destino, usando uno de los métodos del estándar NIST SP 800-88. El certificado indica el método y la técnica aplicados y puede verificarse en <a href="<?= e(url('verificar.php')) ?>">Verificar certificado</a>.</p>
    <p>Respalda antes de la entrega lo que quieras conservar: después del borrado la información no se puede recuperar.</p>

    <h2>5. Donación y puntos</h2>
    <ul>
      <li>Las personas eligen, en cada equipo, entre <strong>donar</strong> o <strong>ganar puntos</strong>. Las empresas y las entregas anónimas siempre son donación.</li>
      <li>Lo que se entrega como donación nunca se vende: se dona o, si no sirve, se recicla.</li>
      <li>Los puntos se calculan cuando el técnico revisa el equipo: el <?= (int) eco_parametros()['parte'] ?> % de lo que vale tal como se entregó (su precio de venta menos lo que cuesta repararlo), con un mínimo según su categoría y su estado. Si solo se puede reciclar, o si quedó bloqueado con la cuenta de su dueño, se pagan los puntos de reciclaje.</li>
      <li>Los mínimos vigentes el día que declaras el equipo se respetan aunque cambien después.</li>
      <li>Cada punto vale $<?= numero_cl(eco_parametros()['valor_punto']) ?> al canjearlo, en cualquier recompensa. Las recompensas pueden cambiar y algunas dependen de los comercios aliados; si una no se puede entregar, te devolvemos los puntos.</li>
      <li>Los puntos no son dinero: no se pueden transferir a otra persona ni cambiar por efectivo. Sí puedes donarlos a un pedido de la comunidad; esa donación no se deshace.</li>
    </ul>

    <h2>6. Ayuda a la comunidad</h2>
    <ul>
      <li>Pueden pedir equipos las escuelas, juntas de vecinos, fundaciones y otras organizaciones sin fines de lucro de la Región Metropolitana. Revisamos cada pedido y podemos ajustar las cantidades o no publicarlo.</li>
      <li>Los equipos son para la comunidad de la organización: no se pueden vender. Llegan revisados y con sus datos borrados, sin garantía comercial.</li>
      <li>Al donar puedes elegir un pedido. Si el equipo no sirve para reutilizar, se recicla; si el pedido ya se completó, va al que más lo necesite según las reglas publicadas en <a href="<?= e(url('comunidad.php')) ?>">Ayuda a la comunidad</a>.</li>
      <li>Los puntos donados pagan la reparación de los equipos de ese pedido. Si sobran cuando termina, ayudan a otros pedidos.</li>
    </ul>

    <h2>7. Retiro en empresas</h2>
    <p>Cuando una empresa aprobada declara <?= $umbral ?> equipos o más, puede pedir que los retiremos en la dirección que registró. Coordinamos la fecha según las alternativas que la empresa propone.</p>

    <h2>8. Equipos reportados</h2>
    <p>Al recibir un equipo comparamos su número de serie o IMEI con una lista de equipos denunciados como robados. Si coincide, el equipo se retiene y el caso se revisa; puede terminar entregado a Carabineros o a la PDI. Durante esa revisión el equipo aparece “En revisión” en la cuenta de quien lo entregó.</p>

    <h2>9. Uso correcto del sitio</h2>
    <p>No está permitido usar el sitio para entregar información falsa, intentar entrar a cuentas ajenas, probar códigos de certificados de forma masiva o afectar el funcionamiento del servicio. Podemos suspender las cuentas que lo hagan.</p>

    <h2>10. Límites de nuestra responsabilidad</h2>
    <p>Nos comprometemos a tratar cada equipo según estos términos y a borrar sus datos con certificado. No respondemos por la información que no respaldaste antes de entregar el equipo, ni por equipos dejados fuera de un tacho de RenuevaTI.</p>

    <h2>11. Cambios y ley aplicable</h2>
    <p>Podemos actualizar estos términos. Si el cambio es importante te avisaremos por correo. Estos términos se rigen por las leyes de la República de Chile.</p>
  </div>
</div>

<?php vista_pie();
