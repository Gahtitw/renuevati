<?php
// -- Calculadora de puntos y lista de recompensas para canjear.
/**
 * Recompensas: cuántos puntos da un equipo (calculadora) y en qué se canjean. Todo sale de la base de datos.
 */
require __DIR__ . '/app/nucleo/arranque.php';

$recompensas = recompensas_activas(30);
$puntos_cat  = puntos_por_categoria(6);
$calculadora = $puntos_cat ? puntos_calculadora() : null;
$eco = eco_parametros();

vista_cabecera([
    'titulo' => 'Recompensas',
    'descripcion' => 'Calcula cuántos puntos recibes por tu equipo y mira en qué puedes canjearlos. Cada punto vale siempre $' . numero_cl($eco['valor_punto']) . '.',
    'activa' => 'recompensas',
]);
?>

<div class="contenedor">
  <header class="pagina-titulo">
    <h1>Tu equipo vale puntos</h1>
    <p class="bajada">Si se puede reutilizar, recibes el <strong><?= (int) $eco['parte'] ?>&nbsp;%</strong> de lo que vale. Cada punto vale siempre <strong>$<?= numero_cl($eco['valor_punto']) ?></strong>, lo canjees o <a href="<?= e(url('comunidad.php')) ?>">lo dones</a>.</p>
  </header>

  <?php if ($calculadora): ?>
  <div class="calcula" data-calculadora="<?= e(json_encode($calculadora, JSON_UNESCAPED_UNICODE)) ?>" hidden>
    <div class="calcula__datos">
      <div class="calcula__campos">
        <div class="campo">
          <label for="calc-categoria">Tu equipo</label>
          <select id="calc-categoria" data-calc-categoria>
            <?php foreach ($calculadora['categorias'] as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['nombre']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="campo">
          <label for="calc-estado">Cómo está</label>
          <select id="calc-estado" data-calc-estado>
            <option value="funciona">Funciona</option><option value="se_puede_reparar">Tiene una falla que se puede reparar</option><option value="solo_reciclaje">Ya no sirve</option>
          </select>
        </div>
      </div>
      <div class="calcula__valor" data-calc-caja-valor>
        <label for="calc-valor">¿Cuánto crees que vale así como está? <output for="calc-valor" data-calc-valor-texto></output></label>
        <input type="range" id="calc-valor" min="0" max="400000" step="5000" value="100000" data-calc-valor>
      </div>
    </div>
    <div class="calcula__resultado">
      <p class="calcula__total" aria-live="polite"><strong data-calc-puntos>0</strong> <span data-calc-pesos></span></p>
      <p class="calcula__porque" data-calc-porque></p>
      <p class="calcula__alcanza" data-calc-alcanza></p>
    </div>
  </div>
  <?php endif; ?>

  <h2 class="titulo-bloque">En qué puedes canjearlos</h2>
  <?php if (!$recompensas): ?>
  <p class="estado-vacio">Por ahora no hay recompensas publicadas.</p>
  <?php else: ?>
  <?= vista_recompensas($recompensas, true) ?>
  <?php endif; ?>

  <div class="fila-botones recompensas-cierre">
    <a class="boton boton--grande" href="<?= e(url('cuenta/crear.php')) ?>">Crear cuenta y sumar puntos</a>
  </div>

  <?php if ($puntos_cat): ?>
  <details class="plegable">
    <summary><h2>Cómo se calculan</h2> <small>El mínimo garantizado de cada equipo y las reglas</small></summary>
    <div class="plegable__cuerpo">
      <dl class="canje__tabla">
        <?php foreach ($puntos_cat as $pc): ?>
        <div><dt><?= e($pc['nombre']) ?></dt><dd>desde <strong><?= numero_cl($pc['maximo']) ?></strong> si funciona, <?= numero_cl($pc['minimo']) ?> si solo se recicla</dd></div>
        <?php endforeach; ?>
      </dl>
      <ul class="lista-simple">
        <li>El técnico confirma el estado y el valor al revisarlo, y ves cómo se calculó.</li>
        <?php if ($eco['bono'] > 0): ?><li>Con tu primer equipo recibes <?= numero_cl($eco['bono']) ?> puntos de bienvenida, además de los suyos.</li><?php endif; ?>
        <li>Si eliges donar, el equipo no suma puntos y nunca se vende.</li>
        <li>Las empresas y las entregas sin cuenta siempre son donación.</li>
      </ul>
    </div>
  </details>
  <?php endif; ?>
</div>

<?php vista_pie(['scripts' => $calculadora ? ['calculadora.js'] : []]);
