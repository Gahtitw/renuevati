<?php
// -- Piezas del sitio público que se repiten: noticias y recompensas.
/**
 * Piezas del sitio público que se repiten en más de una página: la tarjeta de una noticia y la vitrina de recompensas.
 */

/** Tarjeta de una noticia. $resumen: con su bajada (en la lista) o sin ella (en la portada). */
function vista_noticia_tarjeta(array $n, bool $resumen = false, string $titulo = 'h3'): string
{
    $h = $titulo === 'h2' ? 'h2' : 'h3';
    return '<article class="noticia-tarjeta">'
        . ($n['foto'] ? '<img class="noticia-tarjeta__foto" src="' . e(url($n['foto'])) . '" alt="" loading="lazy">' : '')
        . '<time datetime="' . e(date('Y-m-d', strtotime($n['publicada_en']))) . '">' . e(fecha_larga($n['publicada_en'])) . '</time>'
        . "<{$h}><a href=\"" . e(url('noticia.php?id=' . (int) $n['id'])) . '">' . e($n['titulo']) . "</a></{$h}>"
        . ($resumen ? '<p>' . e($n['resumen']) . '</p>' : '')
        . '</article>';
}

/** Recompensas del canje: foto, nombre y cuántos puntos cuesta cada una. */
function vista_recompensas(array $recompensas, bool $descripcion = false): string
{
    $html = '<ul class="vitrina">';
    foreach ($recompensas as $r) {
        $html .= '<li><span class="vitrina__foto">' . ($r['foto'] ? '<img src="' . e(url($r['foto'])) . '" alt="" loading="lazy">' : icono($r['icono'])) . '</span>'
            . '<strong>' . e($r['nombre']) . '</strong>'
            . ($descripcion ? '<span class="vitrina__detalle">' . e($r['descripcion']) . '</span>' : '')
            . '<span class="vitrina__precio">' . numero_cl($r['puntos']) . ' puntos</span></li>';
    }
    return $html . '</ul>';
}
