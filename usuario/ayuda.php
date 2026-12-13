<?php
// -- Ayuda de la persona: qué significa cada estado y cómo funcionan los puntos.
/**
 * Ayuda de la zona de usuario: cómo entregar y, plegado, los estados, los puntos, el certificado y la comunidad.
 * Se adapta a persona o empresa. Las demás dudas las responde RecyclenBot.
 */
require __DIR__ . '/../app/nucleo/arranque.php';

$actor = exigir_sesion('usuario');
$cuenta = cuenta_por_id($actor['id']);
$es_persona = $cuenta['tipo'] === 'persona';
$umbral = umbral_retiro();

// Estado que ve el usuario => [qué está pasando, qué tiene que hacer] (lo mismo que responde RecyclenBot)
$estados = estados_para_dueno($es_persona, $umbral);

vista_app_abrir(['titulo' => 'Ayuda', 'activa' => 'ayuda']);
?>

<div class="titulo-pagina">
  <h1>Ayuda</h1>
</div>

<section class="tarjeta" aria-labelledby="entregar-titulo">
  <h2 id="entregar-titulo">Cómo entregar <?= $es_persona ? 'un equipo' : 'equipos' ?></h2>
  <?php if ($es_persona): ?>
  <ol class="pasos-ayuda">
    <li><strong>Declara tu equipo</strong> en <a href="<?= e(url('usuario/nueva-entrega.php?nueva=1')) ?>">Nueva entrega</a> y elige si lo donas o quieres puntos.</li>
    <li><strong>Ve a un <a href="<?= e(url('puntos-acopio.php')) ?>">punto de acopio</a>,</strong> pega en el equipo un sticker de la cinta y escanéalo con «Vincular sticker».</li>
    <li><strong>Déjalo en el tacho.</strong> Nosotros hacemos el resto y te avisamos cada avance por correo.</li>
  </ol>
  <p class="nota-chica">Antes de entregar un celular o un Mac, quita tu cuenta de iCloud o Google: con la cuenta puesta queda bloqueado y solo puede reciclarse.</p>
  <?php else: ?>
  <ol class="pasos-ayuda">
    <li><strong>Declara los equipos</strong> en <a href="<?= e(url('usuario/entrega-empresa.php')) ?>">Nueva entrega</a>, uno a uno o con una planilla.</li>
    <li><strong>Con <?= $umbral ?> o más,</strong> propones una fecha y pasamos a buscarlos. <strong>Con menos,</strong> llévalos a un <a href="<?= e(url('puntos-acopio.php')) ?>">punto de acopio</a> y vincula un sticker a cada uno.</li>
    <li><strong>Nosotros hacemos el resto</strong> y recibes un certificado por cada equipo.</li>
  </ol>
  <p class="nota-chica">Si son celulares o Mac, quita antes las cuentas de iCloud o Google: con la cuenta puesta quedan bloqueados y solo pueden reciclarse.</p>
  <?php endif; ?>
</section>

<div class="plegables">
  <details class="plegable">
    <summary><h2>Qué significa cada estado</h2></summary>
    <div class="plegable__cuerpo" id="estados">
      <div class="tabla-caja">
        <table class="tabla tabla--fichas">
          <thead><tr><th scope="col">Estado</th><th scope="col">Qué está pasando</th><th scope="col">Qué tienes que hacer</th></tr></thead>
          <tbody>
            <?php foreach ($estados as $estado => [$pasa, $hacer]): ?>
            <tr>
              <td><span class="estado estado--<?= e(estado_tipo($estado)) ?>"><?= e(estado_texto($estado)) ?></span></td>
              <td data-etiqueta="Qué está pasando"><?= e($pasa) ?></td>
              <td data-etiqueta="Qué hacer"><?= e($hacer) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </details>
  <?php if ($es_persona): ?>
  <details class="plegable">
    <summary><h2>Puntos y canje</h2></summary>
    <div class="plegable__cuerpo">
      <p>Con «Ganar puntos» recibes el <strong><?= (int) eco_parametros()['parte'] ?> % de lo que vale tu equipo</strong>, con un mínimo garantizado. Se suman cuando el técnico define el destino, y en el detalle del equipo ves cómo se calcularon.</p>
      <p><strong>1 punto vale $<?= numero_cl(eco_parametros()['valor_punto']) ?></strong> en cualquier recompensa. Los canjeas o los donas en <a href="<?= e(url('usuario/puntos.php')) ?>">Mis puntos</a>. Si eliges «Donar», el equipo no suma puntos y nunca se vende.</p>
    </div>
  </details>
  <?php else: ?>
  <details class="plegable">
    <summary><h2>Sello de empresa donante</h2></summary>
    <div class="plegable__cuerpo">
      <p>Se activa cuando recibimos tu primer equipo. Lo descargas desde tu panel. En Mi cuenta eliges si apareces en la lista pública de empresas que donan.</p>
    </div>
  </details>
  <?php endif; ?>
  <details class="plegable">
    <summary><h2>Certificado de borrado y pasaporte</h2></summary>
    <div class="plegable__cuerpo">
      <p>Cuando un técnico borra los datos, te llega un certificado con un código único (RTI-C-…). Cualquiera puede comprobarlo en <a href="<?= e(url('verificar.php')) ?>">Verificar certificado</a>, sin ver tus datos.</p>
      <p>Si el equipo se dona o se vende, sale con un <a href="<?= e(url('pasaporte.php')) ?>">pasaporte digital</a>: quien lo recibe escanea un QR y ve su historia, sin ningún dato tuyo.</p>
    </div>
  </details>
  <details class="plegable">
    <summary><h2>Ayudar a una escuela o comunidad</h2></summary>
    <div class="plegable__cuerpo">
      <p>Al <?= $es_persona ? 'elegir «Donar»' : 'guardar una entrega' ?> puedes indicar a qué <a href="<?= e(url('comunidad.php')) ?>">organización</a> va; si no eliges, va a la que más lo necesite. Te avisamos cuando sale y cuando llega. La organización nunca sabe quién eres.</p>
    </div>
  </details>
</div>

<p class="otra-duda"><?= icono('chat-dots') ?> ¿Otra duda? Pregúntale a <strong>RecyclenBot</strong>, abajo a la derecha, o <a href="<?= e(url('contacto.php')) ?>">escríbenos</a>.</p>

<?php vista_app_cerrar(['activa' => 'ayuda']);
