<?php
// -- Esta es la portada del sitio: lo primero que ve cualquiera.
/**
 * P01 · Inicio (CU-01, CU-03, CU-04).
 * Dice qué es RenuevaTI, qué hay que hacer y por qué confiar, en pocas secciones. El detalle vive en su página:
 * puntos de acopio, recompensas, comunidad, empresas y noticias. Todo lo que se muestra sale de la base de datos.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$cifras      = impacto_cifras();
$noticias    = noticias_publicadas(3);
$empresas    = empresas_que_donan(5);
$categorias  = array_column(categorias(), 'nombre');
$umbral      = (int) parametro('umbral_empresa', '20');
$recompensas = recompensas_activas(4);
$pedidos     = array_slice(pedidos_lista(['publicado'], 60), 0, 3);   // los que más lo necesitan van primero
$eco         = eco_parametros();

// Fechas del ejemplo de la portada, relativas a hoy para que nunca se vean antiguas.
$dia = fn (int $hace): string => date('d-m-Y', strtotime("-{$hace} days"));

vista_cabecera();
?>

<section class="portada">
  <div class="contenedor portada__rejilla">
    <div class="portada__texto">
      <h1>Ese computador guardado todavía sirve</h1>
      <p class="bajada">Entrega gratis los computadores y celulares que ya no usas. Borramos tus datos con un certificado que cualquiera puede verificar y les damos una segunda vida.</p>
      <div class="fila-botones">
        <a class="boton boton--grande" href="<?= e(url('cuenta/crear.php')) ?>">Crear cuenta</a>
        <a class="boton boton--secundario boton--grande" href="<?= e(url('puntos-acopio.php')) ?>"><?= icono('geo-alt') ?> Buscar un punto de acopio</a>
      </div>
    </div>

    <div class="seguimiento" role="group" aria-label="Ejemplo del recorrido de un equipo">
      <div class="seguimiento__sticker">
        <?= icono('qr-code') ?>
        <div><span>Sticker</span><strong class="codigo">RTI-ST-7KQ4M2XP</strong></div>
      </div>
      <div class="seguimiento__equipo">
        <?= icono('laptop') ?>
        <div><strong>Notebook HP ProBook 440</strong><span>Ejemplo del seguimiento que verás en tu cuenta</span></div>
      </div>
      <ol class="recorrido">
        <li class="recorrido__paso"><span class="recorrido__marca"><?= icono('check-lg') ?></span><div><strong>Dejado en el punto de acopio</strong><span><?= $dia(11) ?>, Maipú</span></div></li>
        <li class="recorrido__paso"><span class="recorrido__marca"><?= icono('check-lg') ?></span><div><strong>Recibido en la planta</strong><span><?= $dia(6) ?></span></div></li>
        <li class="recorrido__paso"><span class="recorrido__marca"><?= icono('shield-check') ?></span><div><strong>Datos borrados</strong><span><?= $dia(4) ?>, con certificado verificable</span></div></li>
        <li class="recorrido__paso recorrido__paso--final"><span class="recorrido__marca"><?= icono('mortarboard-fill') ?></span><div><strong>Entregado a una escuela</strong><span><?= $dia(1) ?>, con un acta que lo confirma</span></div></li>
      </ol>
    </div>
  </div>
</section>

<section class="cifras" aria-labelledby="cifras-titulo">
  <div class="contenedor">
    <h2 class="solo-lectores" id="cifras-titulo">Lo que llevamos</h2>
    <dl class="cifras__lista">
      <div><dt>kilos recibidos</dt><dd><?= numero_cl($cifras['kilos']) ?></dd></div>
      <div><dt>equipos recibidos</dt><dd><?= numero_cl($cifras['recibidos']) ?></dd></div>
      <div><dt>equipos donados</dt><dd><?= numero_cl($cifras['donados']) ?></dd></div>
      <div><dt>certificados de borrado</dt><dd><?= numero_cl($cifras['certificados']) ?></dd></div>
    </dl>
    <p class="cifras__nota">En vivo, al <?= date('d-m-Y') ?> a las <?= date('H:i') ?>.</p>
  </div>
</section>

<section class="seccion seccion--suave" id="como-funciona">
  <div class="contenedor">
    <header class="seccion__cabeza">
      <h2>Cómo funciona</h2>
      <p>Es gratis. Tú haces cuatro pasos; desde el tacho en adelante nos encargamos nosotros.</p>
    </header>
    <ol class="pasos">
      <li><h3>Crea tu cuenta</h3><p>Con tu nombre y tu correo.</p></li>
      <li><h3>Declara tu equipo</h3><p>Y elige si lo donas o si quieres ganar puntos.</p></li>
      <li><h3>Pégale un sticker</h3><p>Está junto al tacho. Lo escaneas y queda a tu nombre.</p></li>
      <li><h3>Déjalo en el tacho</h3><p>En el <a href="<?= e(url('puntos-acopio.php')) ?>">punto de acopio</a> que te quede cerca.</p></li>
    </ol>
    <ul class="nosotros">
      <li><?= icono('truck') ?><span><strong>Lo retiramos</strong> y un técnico lo revisa.</span></li>
      <li><?= icono('shield-check') ?><span><strong>Borramos tus datos</strong> y te enviamos el certificado.</span></li>
      <li><?= icono('arrow-repeat') ?><span><strong>Le damos destino:</strong> se dona, se vende reacondicionado o se recicla.</span></li>
    </ul>
    <p class="como__recibimos">Recibimos <?= e(mb_strtolower(texto_enumerar(array_map(fn ($c) => CATEGORIA_CUENTA[$c][1] ?? $c, array_diff($categorias, ['Otro']))))) ?>. ¿Tienes otra cosa? <a href="<?= e(url('contacto.php')) ?>">Pregúntanos</a>.</p>
  </div>
</section>

<section class="seccion seccion--oscura datos" id="datos">
  <div class="contenedor datos__fila">
    <div class="datos__texto">
      <h2>Primero se borran tus datos. Después se decide el resto.</h2>
      <p>Ningún equipo avanza sin su certificado de borrado, según el estándar NIST SP 800-88. Con su código, cualquiera puede comprobar que es auténtico.</p>
    </div>
    <div class="datos__acciones">
      <a class="boton boton--claro" href="<?= e(url('verificar.php')) ?>"><?= icono('patch-check') ?> Verificar un certificado</a>
      <a class="enlace-lab" href="<?= e(url('laboratorio.php')) ?>">Míralo en vivo: formatear no es borrar</a>
    </div>
  </div>
</section>

<section class="seccion" id="comunidad" aria-labelledby="comunidad-titulo">
  <div class="contenedor">
    <header class="seccion__cabeza seccion__cabeza--fila">
      <div>
        <h2 id="comunidad-titulo">Escuelas y vecinos que necesitan equipos</h2>
        <p>Dona tu equipo o tus puntos a una organización y mira cuándo llega.</p>
      </div>
      <a href="<?= e(url('comunidad.php')) ?>">Ver todos los pedidos</a>
    </header>
    <?php if ($pedidos): ?>
    <div class="pedidos pedidos--tres">
      <?php foreach ($pedidos as $p): ?>
      <?= vista_pedido_tarjeta($p) ?>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <p class="comunidad-pide">¿Tu escuela, junta de vecinos o fundación necesita equipos? <a href="<?= e(url('pedir-ayuda.php')) ?>">Pídelos gratis</a>.</p>
  </div>
</section>

<?php if ($recompensas): ?>
<section class="seccion seccion--suave" id="canje">
  <div class="contenedor canje">
    <div class="canje__texto">
      <h2>Tu equipo vale puntos</h2>
      <p>Si eliges ganar puntos, recibes el <strong><?= (int) $eco['parte'] ?>&nbsp;%</strong> de lo que vale tu equipo. Cada punto vale siempre <strong>$<?= numero_cl($eco['valor_punto']) ?></strong>, lo canjees en lo que lo canjees.</p>
      <a class="boton" href="<?= e(url('recompensas.php')) ?>"><?= icono('calculator') ?> Calcular mis puntos</a>
    </div>
    <?= vista_recompensas($recompensas) ?>
  </div>
</section>
<?php endif; ?>

<section class="seccion empresa-banda" id="empresas">
  <div class="contenedor empresa-banda__fila">
    <div>
      <h2>¿Tu empresa renueva equipos?</h2>
      <p>Con <?= $umbral ?> o más los retiramos gratis en tu dirección, con un certificado de borrado por cada uno.<?php if ($empresas): ?> Ya donaron <?= e(rtrim(texto_enumerar(array_column($empresas, 'razon_social')), '.')) ?>.<?php endif; ?></p>
    </div>
    <a class="boton boton--secundario" href="<?= e(url('empresas.php')) ?>">Cómo funciona para empresas</a>
  </div>
</section>

<?php if ($noticias): ?>
<section class="seccion seccion--suave" id="noticias">
  <div class="contenedor">
    <header class="seccion__cabeza seccion__cabeza--fila">
      <h2>Noticias</h2>
      <a href="<?= e(url('noticias.php')) ?>">Ver todas las noticias</a>
    </header>
    <div class="noticias-rejilla">
      <?php foreach ($noticias as $n): ?>
      <?= vista_noticia_tarjeta($n) ?>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php vista_pie();
