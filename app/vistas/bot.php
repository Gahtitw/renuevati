<?php
// -- Cómo se ve el bot en la página.
/**
 * RecyclenBot (RF-14) con inteligencia artificial propia: la persona escribe su
 * pregunta con sus palabras y el asistente (app/servicios/asistente.php) la
 * entiende y responde con información del sitio y datos reales. Lo maneja
 * assets/js/asistente.js, que habla con api/asistente.php.
 * Responde también las preguntas frecuentes (app/config/preguntas.php). Sin JavaScript no aparece: queda «Contacto».
 */
$bot_gato = '<svg viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path d="M9 20 7 6l11 6a17 17 0 0 1 12 0l11-6-2 14a15 15 0 0 1-15 21A15 15 0 0 1 9 20Z" fill="currentColor"/><circle cx="18" cy="24" r="2.6" fill="#fff"/><circle cx="30" cy="24" r="2.6" fill="#fff"/><path d="m22 30 2 2 2-2" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
$bot_sugerencias = ['¿Cómo funciona?', '¿Dónde dejo mi equipo?', '¿Cuántos puntos me dan por un notebook?', 'Verificar un certificado'];
?>
<div class="bot" data-bot data-bot-url="<?= e(url('api/asistente.php')) ?>"<?= voz_disponible() ? ' data-bot-voz-natural="' . e(url('api/voz.php')) . '"' : '' ?>>
  <button class="bot__abrir" type="button" aria-expanded="false" aria-controls="bot-panel" data-bot-abrir>
    <span class="bot__avatar"><?= $bot_gato ?></span>
    <span class="bot__texto">¿Tienes dudas?</span>
  </button>

  <section class="bot__panel" id="bot-panel" aria-label="RecyclenBot, asistente de RenuevaTI" hidden data-bot-panel>
    <header class="bot__cabeza">
      <span class="bot__avatar"><?= $bot_gato ?></span>
      <div>
        <strong>RecyclenBot <span class="bot__ia">IA</span></strong>
        <p>Entiende tus preguntas y responde con datos reales.</p>
      </div>
      <?php // Aparece si hay voz natural (Piper, app/servicios/voz.php) o el navegador tiene voces en español (lo decide asistente.js). ?>
      <button class="bot__cerrar bot__boton-voz" type="button" aria-expanded="false" aria-controls="bot-voz" hidden data-bot-voz-abrir>
        <?= icono('soundwave') ?><span class="solo-lectores">Elegir la voz del bot</span>
      </button>
      <button class="bot__cerrar" type="button" data-bot-cerrar>
        <?= icono('x-lg') ?><span class="solo-lectores">Cerrar RecyclenBot</span>
      </button>
    </header>

    <div class="bot__voz" id="bot-voz" hidden data-bot-voz>
      <label for="bot-voz-lista">Voz</label>
      <select id="bot-voz-lista" data-bot-voz-lista></select>
      <label for="bot-voz-velocidad">Velocidad</label>
      <select id="bot-voz-velocidad" data-bot-voz-velocidad>
        <option value="0.85">Más lenta</option>
        <option value="1" selected>Normal</option>
        <option value="1.2">Más rápida</option>
      </select>
      <button class="bot__voz-probar" type="button" data-bot-voz-probar><?= icono('play-fill') ?> Probar la voz</button>
    </div>

    <div class="bot__charla" role="log" aria-live="polite" data-bot-charla>
      <div class="bot__mensaje">
        <div class="bot__globo"><p>Hola, soy RecyclenBot. Pregúntame lo que quieras sobre RenuevaTI con tus palabras: cómo entregar tu equipo, dónde está el punto más cercano, cuántos puntos ganas o si un certificado es válido.</p></div>
      </div>
    </div>

    <div class="bot__sugerencias" data-bot-sugerencias>
      <?php foreach ($bot_sugerencias as $s): ?>
      <button type="button" data-bot-sugerencia><?= e($s) ?></button>
      <?php endforeach; ?>
    </div>

    <form class="bot__form" data-bot-form>
      <?= csrf_campo() ?>
      <label class="solo-lectores" for="bot-mensaje">Escribe tu pregunta</label>
      <input id="bot-mensaje" name="mensaje" type="text" maxlength="300" autocomplete="off" placeholder="Escribe tu pregunta…" required data-bot-mensaje>
      <?php // El micrófono aparece solo si el navegador sabe pasar la voz a texto (lo decide asistente.js). ?>
      <button class="bot__microfono" type="button" aria-pressed="false" hidden data-bot-microfono data-necesita-internet>
        <?= icono('mic-fill') ?><span class="solo-lectores" data-bot-microfono-texto>Dictar la pregunta</span>
      </button>
      <button class="bot__enviar" type="submit"><?= icono('send-fill') ?><span class="solo-lectores">Enviar pregunta</span></button>
    </form>
    <p class="bot__estado" role="status" hidden data-bot-estado></p>
    <p class="bot__pie">IA propia de RenuevaTI. No guardamos lo que escribes. ¿Prefieres una persona? <a href="<?= e(url('contacto.php')) ?>">Escríbenos</a>.</p>
  </section>
</div>
<script src="<?= e(asset('js/asistente.js')) ?>" defer></script>
