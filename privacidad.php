<?php
// -- Política de privacidad: qué datos guardo y para qué.
/**
 * Política de privacidad (RNF-06).
 * Referencias: Ley N° 19.628 y Ley N° 21.719 de protección de datos personales.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$contacto = (string) config('correo.contacto');

vista_cabecera([
    'titulo' => 'Política de privacidad',
    'descripcion' => 'Qué datos personales trata RenuevaTI, para qué, por cuánto tiempo y cómo ejercer tus derechos.',
]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Política de privacidad</h1>
    <p class="bajada">Qué datos tuyos tratamos, para qué los usamos y cómo puedes revisarlos o eliminarlos.</p>
  </header>

  <div class="prosa">
    <p class="prosa__fecha">Última actualización: 24 de noviembre de 2026.</p>

    <h2>1. Quién es responsable de tus datos</h2>
    <p>RenuevaTI es responsable del tratamiento de los datos personales que entregas en este sitio. Para cualquier consulta sobre esta política o sobre tus datos, escríbenos a <a href="mailto:<?= e($contacto) ?>"><?= e($contacto) ?></a> o usa el <a href="<?= e(url('contacto.php')) ?>">formulario de contacto</a>.</p>

    <h2>2. Qué datos tratamos y para qué</h2>
    <p>Pedimos solo los datos necesarios para que el servicio funcione.</p>
    <div class="tabla-caja">
      <table>
        <thead><tr><th scope="col">Dato</th><th scope="col">Para qué lo usamos</th></tr></thead>
        <tbody>
          <tr><td>Nombres, apellidos y correo</td><td>Crear tu cuenta, identificarte al ingresar y enviarte avisos sobre tus equipos y tu certificado de borrado.</td></tr>
          <tr><td>Contraseña</td><td>Proteger tu cuenta. Se guarda cifrada con un algoritmo de hash (Argon2): nadie en RenuevaTI puede leerla.</td></tr>
          <tr><td>Empresas: razón social, RUT, nombre de contacto y dirección de retiro</td><td>Verificar que la empresa existe, coordinar los retiros y, solo si lo autorizas, mostrar su nombre en “Empresas que donan”.</td></tr>
          <?php if (llaves_activas()): ?><tr><td>Llaves de acceso (si agregas una)</td><td>Entrar sin contraseña. Guardamos solo una clave pública y el nombre que le pusiste: tu huella, tu rostro y tu PIN nunca salen de tu dispositivo.</td></tr><?php endif; ?>
          <tr><td>Equipos que declaras: tipo, marca, modelo, número de serie o IMEI y fotos</td><td>Identificar cada equipo, seguir su recorrido, emitir el certificado de borrado y compararlo con la lista de equipos reportados como robados.</td></tr>
          <tr><td>Dirección IP y registro de actividad</td><td>Seguridad: detectar ingresos indebidos, bloquear intentos repetidos y dejar constancia de las acciones sobre cada equipo.</td></tr>
          <tr><td>Peso, serie, fechas y declaraciones de los equipos</td><td>Detectar errores y posibles fraudes comparándolos con lo normal. El análisis es automático, pero <strong>ninguna decisión se toma sola</strong>: siempre la revisa una persona.</td></tr>
          <tr><td>Organizaciones que piden equipos: nombre, RUT, dirección, y nombre y correo de quien responde</td><td>Comprobar que la organización existe, coordinar la entrega y avisar cómo va el pedido. Si nadie confirma el correo, se borran a los 7 días de vencido el enlace.</td></tr>
          <tr><td>Puntos que donas a un pedido</td><td>Descontarlos de tu saldo y sumarlos al fondo de ese pedido.</td></tr>
          <tr><td>Mensajes de contacto</td><td>Responder tu consulta.</td></tr>
        </tbody>
      </table>
    </div>

    <h2>3. Los datos que están dentro de tus equipos</h2>
    <p>No revisamos, copiamos ni usamos la información guardada en los computadores, celulares o tablets que entregas. Antes de decidir el destino de un equipo, un técnico borra sus datos con uno de los métodos del estándar NIST SP 800-88 (limpiar, purgar o destruir) y el sistema emite un certificado. Ningún equipo avanza sin ese certificado.</p>
    <p>Aun así, te recomendamos respaldar lo que quieras conservar y cerrar tus cuentas (Google, iCloud u otras) antes de la entrega.</p>

    <h2>4. Qué mostramos públicamente</h2>
    <ul>
      <li>La verificación de certificados muestra el código, la fecha, el tipo de equipo, el método de borrado y el nombre abreviado del técnico. <strong>Nunca muestra datos del dueño</strong> y el número de serie aparece parcialmente oculto.</li>
      <li>El pasaporte digital de un equipo que se dona o se vende muestra su tipo, marca y modelo, peso y ficha técnica, las fechas de su paso por la planta, el método de borrado y su destino. <strong>Nunca muestra datos del dueño</strong> ni el número de serie: solo permite comprobarlo a quien ya tiene el equipo.</li>
      <li>El nombre de una empresa aparece en “Empresas que donan” solo si la empresa lo aceptó al registrarse. Puede retirar esa autorización cuando quiera.</li>
      <li>De un pedido de la comunidad se publican el nombre de la organización, su comuna, las cantidades, cuántas personas usarán los equipos y el texto que escribió. <strong>Nunca</strong> su RUT, su dirección ni sus datos de contacto.</li>
      <li>El acta de cada entrega muestra la organización, la fecha y los equipos. No muestra quién los donó ni quién los recibió.</li>
      <li>Las cifras de impacto del inicio son totales: no permiten identificar a nadie.</li>
    </ul>

    <h2>5. Con quién compartimos datos</h2>
    <p>No vendemos ni cedemos tus datos personales. Solo los compartimos en estos casos:</p>
    <ul>
      <li>Con Carabineros o la PDI, cuando un equipo recibido coincide con uno denunciado como robado, o cuando una autoridad lo exige conforme a la ley.</li>
      <li>Con proveedores que nos prestan servicios técnicos (alojamiento del sitio y envío de correos), que solo pueden usar los datos para prestarnos ese servicio.</li>
    </ul>
    <p>Quienes reciben un equipo donado o reacondicionado, incluidas las organizaciones de la comunidad, no reciben ningún dato de la persona que lo entregó.</p>

    <h2>6. Cuánto tiempo guardamos tus datos</h2>
    <ul>
      <li>Los datos de tu cuenta, mientras la mantengas activa.</li>
      <li>Las fotos de los equipos, hasta 6 meses después de que el equipo llega a su destino final. Luego se borran.</li>
      <li>Los enlaces de confirmación y recuperación vencen solos (24 horas y 30 minutos) y se guardan cifrados.</li>
      <li>Los certificados de borrado, los pasaportes digitales, las actas y el registro de actividad se conservan sin tus datos personales, porque son el respaldo de que el borrado se hizo.</li>
    </ul>

    <h2>7. Tus derechos</h2>
    <p>De acuerdo con la Ley N° 19.628 y la Ley N° 21.719 sobre protección de datos personales, puedes:</p>
    <ul>
      <li><strong>Acceder</strong> a los datos que tenemos sobre ti.</li>
      <li><strong>Rectificar</strong> los que estén incorrectos o desactualizados.</li>
      <li><strong>Suprimir</strong> tus datos y eliminar tu cuenta.</li>
      <li><strong>Oponerte</strong> a un tratamiento específico, o pedir su bloqueo temporal.</li>
      <li><strong>Pedir una copia</strong> de tus datos en un formato de uso común (portabilidad).</li>
    </ul>
    <p>Puedes ver y corregir tus datos desde la sección “Mi cuenta”, o pedirnos cualquiera de estas gestiones desde el <a href="<?= e(url('contacto.php')) ?>">formulario de contacto</a> eligiendo el motivo “Quiero ejercer mis derechos sobre mis datos personales”. Respondemos sin costo. Si consideras que no atendimos bien tu solicitud, puedes reclamar ante la Agencia de Protección de Datos Personales.</p>

    <h2>8. Cómo protegemos tus datos</h2>
    <ul>
      <li>Las contraseñas, los enlaces de un solo uso y los códigos de ingreso se guardan cifrados (hash), nunca en texto legible.</li>
      <li>Las cuentas se bloquean 15 minutos tras 5 intentos fallidos de ingreso, y las sesiones se cierran solas por inactividad.</li>
      <?php if (llaves_activas()): ?><li>Puedes entrar con una llave de acceso (huella, rostro o PIN), que no se puede adivinar ni usar en un sitio falso.</li><?php endif; ?>
      <li>Las cuentas del equipo de RenuevaTI usan verificación en dos pasos y cada persona ve solo lo que corresponde a su rol.</li>
      <li>Cada acción relevante queda en un registro de actividad que no se puede editar ni borrar.</li>
    </ul>

    <h2>9. Cookies y servicios de terceros</h2>
    <p>Este sitio usa una sola cookie, necesaria para mantener tu sesión iniciada. No usamos cookies de publicidad ni de seguimiento, y por eso no mostramos un aviso de cookies.</p>
    <p>En el <a href="<?= e(url('laboratorio.php')) ?>">Laboratorio forense</a>, los archivos que agregas y las imágenes de disco que abres se procesan solo en tu navegador: no se envían ni se guardan.</p>
    <p>La preferencia de tamaño de letra se guarda solo en tu navegador. Si usas “Usar mi ubicación” en el mapa, tu ubicación se procesa en tu navegador para ordenar los puntos de acopio y no se envía a nuestros servidores.</p>
    <p>Las tipografías, los íconos y los programas del sitio se cargan desde nuestro propio servidor. Solo para mostrar el mapa, tu navegador pide imágenes a OpenStreetMap, que recibe tu dirección IP como ocurre con cualquier sitio que visitas.</p>

    <h2>10. Menores de edad</h2>
    <p>Las cuentas son para personas mayores de 18 años. Si eres menor, pide a tu madre, padre o tutor que cree la cuenta y entregue el equipo.</p>

    <h2>11. Cambios a esta política</h2>
    <p>Si cambiamos esta política de forma importante, te avisaremos por correo y publicaremos aquí la nueva fecha de actualización.</p>
  </div>
</div>

<?php vista_pie();
