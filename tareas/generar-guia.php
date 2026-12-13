<?php
// -- Arma las guías en HTML (de doble clic) desde los .md de documentacion/.
/**
 * RenuevaTI · Arma GUIA_DE_USO.html, la guía de uso que se abre con doble clic, desde GUIA_DE_USO.md y las
 * capturas de la carpeta guia-de-uso; todo está en documentacion/. Se ejecuta desde la consola:
 *
 *     C:\xampp\php\php.exe tareas\generar-guia.php
 *
 * Sirve igual para otra guía de la carpeta del proyecto, por ejemplo la de instalación:
 *
 *     C:\xampp\php\php.exe tareas\generar-guia.php COMO_INSTALAR.md COMO_INSTALAR.html
 *
 * El archivo queda listo para abrir sin servidor y sin internet: las capturas van dentro del mismo archivo.
 * Si se cambia GUIA_DE_USO.md o una captura, se vuelve a ejecutar.
 *
 * Entiende lo que usa la guía: títulos, párrafos, listas (también una dentro de otra), tablas, bloques de
 * código, imágenes solas en su línea, negrita, `código` y enlaces.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$raiz = dirname(__DIR__) . '/documentacion';   // las guías y sus capturas viven en documentacion/
$nombre_origen = basename($argv[1] ?? 'GUIA_DE_USO.md');
$nombre_destino = basename($argv[2] ?? (string) preg_replace('/\.md$/i', '.html', $nombre_origen));
$origen = $raiz . '/' . $nombre_origen;
$destino = $raiz . '/' . $nombre_destino;
$cinta = $nombre_origen === 'GUIA_DE_USO.md' ? 'Guía para cualquiera que use RenuevaTI' : 'RenuevaTI';
$volver = $nombre_origen === 'GUIA_DE_USO.md' ? '' : ' ' . $nombre_origen . ' ' . $nombre_destino;
if (!is_file($origen)) {
    fwrite(STDERR, "No encuentro {$nombre_origen}.\n");
    exit(1);
}

$GLOBALS['guia'] = ['carpeta' => $raiz, 'titulo' => '', 'indice' => [], 'ids' => [], 'imagenes' => 0, 'faltan' => []];

/** Identificador para el índice: «Parte A. La persona…» → parte-a-la-persona… */
function guia_id(string $texto): string
{
    $t = strtr(mb_strtolower(strip_tags($texto)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    $t = trim((string) preg_replace('/[^a-z0-9]+/', '-', $t), '-') ?: 'seccion';
    $id = $t;
    for ($n = 2; isset($GLOBALS['guia']['ids'][$id]); $n++) {
        $id = $t . '-' . $n;
    }
    $GLOBALS['guia']['ids'][$id] = true;
    return $id;
}

/** Negrita, `código` y enlaces dentro de una línea. El texto se escapa antes. */
function guia_linea(string $texto): string
{
    $t = htmlspecialchars($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $codigos = [];
    $t = (string) preg_replace_callback('/`([^`]+)`/', function (array $m) use (&$codigos): string {
        $codigos[] = '<code>' . $m[1] . '</code>';
        return "\x01" . (count($codigos) - 1) . "\x02";
    }, $t);
    $t = (string) preg_replace('#&lt;(https?://[^\s]+?)&gt;#', '<a href="$1">$1</a>', $t);
    $t = (string) preg_replace('/\[([^\]]+)\]\(([^)\s]+)\)/', '<a href="$2">$1</a>', $t);
    $t = (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $t);
    return (string) preg_replace_callback('/\x01(\d+)\x02/', fn (array $m): string => $codigos[(int) $m[1]], $t);
}

function guia_empieza_bloque(string $linea): bool
{
    return (bool) preg_match('/^(#{1,4}\s|```|\||!\[|([-*]|\d+\.)\s)/', $linea);
}

function guia_parrafo(string $html): string
{
    // «Dónde:» y «Vas a ver» se destacan para encontrarlos de un vistazo.
    if (str_starts_with($html, '<strong>Dónde:</strong>')) {
        return '<p class="donde">' . $html . "</p>\n";
    }
    if (str_starts_with($html, '<strong>Vas a ver</strong>')) {
        return '<p class="vas-a-ver">' . $html . "</p>\n";
    }
    return '<p>' . $html . "</p>\n";
}

function guia_figura(string $alt, string $ruta): string
{
    $archivo = $GLOBALS['guia']['carpeta'] . '/' . $ruta;
    if (!is_file($archivo)) {
        $GLOBALS['guia']['faltan'][] = $ruta;
        return '<p class="falta">Falta la captura ' . htmlspecialchars($ruta) . "</p>\n";
    }
    $info = getimagesize($archivo);
    $tipo = $info['mime'] ?? 'image/jpeg';
    $GLOBALS['guia']['imagenes']++;
    $alt = htmlspecialchars($alt, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $tam = $info ? ' width="' . $info[0] . '" height="' . $info[1] . '"' : '';
    return '<figure><img src="data:' . $tipo . ';base64,' . base64_encode((string) file_get_contents($archivo)) . '" alt="' . $alt . '"' . $tam . ' loading="lazy">'
        . '<figcaption>' . $alt . "</figcaption></figure>\n";
}

function guia_celdas(string $fila): array
{
    return array_map('trim', explode('|', trim(trim($fila), '|')));
}

/** Una lista desde la línea $i; devuelve [html, siguiente línea]. */
function guia_lista(array $l, int $i): array
{
    $n = count($l);
    preg_match('/^([-*]|(\d+)\.)\s/', $l[$i], $m);
    $ordenada = ($m[2] ?? '') !== '';
    $inicio = $ordenada ? (int) $m[2] : 1;
    $items = [];
    while ($i < $n && preg_match('/^([-*]|\d+\.)(\s+)(.*)$/', $l[$i], $m) && (str_ends_with($m[1], '.') === $ordenada)) {
        $ancho = strlen($m[1]) + strlen($m[2]);
        $contenido = [$m[3]];
        $i++;
        while ($i < $n) {
            $x = $l[$i];
            if (trim($x) === '') {
                $j = $i;
                while ($j < $n && trim($l[$j]) === '') {
                    $j++;
                }
                if ($j < $n && strspn($l[$j], ' ') >= $ancho) {
                    $contenido[] = '';
                    $i = $j;
                    continue;
                }
                break;
            }
            if (strspn($x, ' ') >= $ancho) {
                $contenido[] = substr($x, $ancho);
            } elseif (!guia_empieza_bloque($x)) {
                $contenido[] = trim($x);   // línea que sigue el párrafo sin sangría
            } else {
                break;
            }
            $i++;
        }
        $dentro = guia_bloques($contenido);
        if (substr_count($dentro, '<p') === 1 && preg_match('#^<p>(.*)</p>\n$#s', $dentro, $p)) {
            $dentro = $p[1];   // un solo párrafo: sin <p>
        }
        $items[] = '<li>' . $dentro . '</li>';
        // Entre un ítem y el siguiente puede haber líneas vacías.
        $j = $i;
        while ($j < $n && trim($l[$j]) === '') {
            $j++;
        }
        if ($j < $n && preg_match('/^([-*]|\d+\.)\s/', $l[$j], $s) && str_ends_with($s[1], '.') === $ordenada) {
            $i = $j;
        }
    }
    $etiqueta = $ordenada ? 'ol' : 'ul';
    $empieza = $ordenada && $inicio !== 1 ? ' start="' . $inicio . '"' : '';
    return ['<' . $etiqueta . $empieza . ">\n" . implode("\n", $items) . "\n</{$etiqueta}>\n", $i];
}

/** Convierte un grupo de líneas en HTML. */
function guia_bloques(array $l): string
{
    $html = '';
    $n = count($l);
    $i = 0;
    while ($i < $n) {
        $linea = $l[$i];
        if (trim($linea) === '') {
            $i++;
            continue;
        }
        if (preg_match('/^(#{1,4})\s+(.*)$/', $linea, $m)) {
            $nivel = strlen($m[1]);
            $texto = guia_linea(trim($m[2]));
            if ($nivel === 1) {
                $GLOBALS['guia']['titulo'] = strip_tags($texto);
                $html .= "<h1>{$texto}</h1>\n";
            } else {
                $id = guia_id($texto);
                if ($nivel <= 3) {
                    $GLOBALS['guia']['indice'][] = [$nivel, $id, $texto];
                }
                $html .= "<h{$nivel} id=\"{$id}\">{$texto}</h{$nivel}>\n";
            }
            $i++;
            continue;
        }
        if (str_starts_with($linea, '```')) {
            $codigo = [];
            for ($i++; $i < $n && !str_starts_with($l[$i], '```'); $i++) {
                $codigo[] = $l[$i];
            }
            $i++;
            $html .= '<div class="comando"><pre><code>' . htmlspecialchars(implode("\n", $codigo), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                . '</code></pre><button type="button" class="copiar">Copiar</button></div>' . "\n";
            continue;
        }
        if (str_starts_with($linea, '|') && isset($l[$i + 1]) && preg_match('/^\|[\s:|-]+\|\s*$/', $l[$i + 1])) {
            $cabecera = guia_celdas($linea);
            $i += 2;
            $filas = '';
            for (; $i < $n && str_starts_with($l[$i], '|'); $i++) {
                $filas .= '<tr>' . implode('', array_map(fn (string $c): string => '<td>' . guia_linea($c) . '</td>', guia_celdas($l[$i]))) . "</tr>\n";
            }
            $html .= '<div class="tabla"><table><thead><tr>' . implode('', array_map(fn (string $c): string => '<th>' . guia_linea($c) . '</th>', $cabecera))
                . "</tr></thead>\n<tbody>\n{$filas}</tbody></table></div>\n";
            continue;
        }
        if (preg_match('/^!\[([^\]]*)\]\(([^)]+)\)\s*$/', $linea, $m)) {
            $html .= guia_figura($m[1], $m[2]);
            $i++;
            continue;
        }
        if (preg_match('/^([-*]|\d+\.)\s/', $linea)) {
            [$lista, $i] = guia_lista($l, $i);
            $html .= $lista;
            continue;
        }
        $parrafo = [trim($l[$i++])];
        while ($i < $n && trim($l[$i]) !== '' && !guia_empieza_bloque($l[$i])) {
            $parrafo[] = trim($l[$i++]);
        }
        $html .= guia_parrafo(guia_linea(implode(' ', $parrafo)));
    }
    return $html;
}

$lineas = explode("\n", str_replace("\r\n", "\n", (string) file_get_contents($origen)));
$cuerpo = guia_bloques($lineas);

// El índice: las partes y, dentro, sus secciones.
$indice = '';
$abierta = false;
foreach ($GLOBALS['guia']['indice'] as [$nivel, $id, $texto]) {
    if ($nivel === 2) {
        $indice .= ($abierta ? "</ul></li>\n" : '') . '<li><a href="#' . $id . '">' . $texto . '</a><ul>';
        $abierta = true;
    } else {
        $indice .= '<li><a href="#' . $id . '">' . $texto . '</a></li>';
    }
}
$indice .= $abierta ? "</ul></li>\n" : '';
$indice = str_replace('<ul></ul>', '', $indice);

$titulo = htmlspecialchars($GLOBALS['guia']['titulo'] ?: 'Guía de uso', ENT_QUOTES | ENT_HTML5, 'UTF-8');
$fecha = date('d-m-Y');

$estilos = <<<'CSS'
:root { --verde: #1e4d38; --verde-medio: #2e7a57; --verde-claro: #e7f1ec; --tinta: #1d2723; --suave: #56635c; --linea: #d6dfda; --fondo: #f5f7f6; --ambar: #fff4dc; --naranja: #f76707; }
* { box-sizing: border-box; }
html { scroll-padding-top: 16px; }
body { margin: 0; background: var(--fondo); color: var(--tinta); font: 17px/1.65 "Segoe UI", system-ui, -apple-system, sans-serif; }
a { color: var(--verde-medio); overflow-wrap: anywhere; }
.pagina { display: grid; grid-template-columns: minmax(0, 1fr); max-width: 1240px; margin: 0 auto; }
.indice { padding: 20px 16px 8px; }
.indice h2 { margin: 0 0 8px; font-size: 15px; text-transform: uppercase; letter-spacing: .06em; color: var(--suave); border: 0; padding: 0; }
.indice ul { list-style: none; margin: 0; padding: 0; }
.indice > ul > li { margin: 2px 0; }
.indice > ul > li > a { font-weight: 600; }
.indice ul ul { padding-left: 14px; margin: 2px 0 8px; font-size: 15px; }
.indice a { display: block; padding: 3px 8px; border-radius: 6px; text-decoration: none; color: var(--tinta); }
.indice a:hover { background: var(--verde-claro); color: var(--verde); }
main { background: #fff; padding: 28px 18px 48px; border-top: 1px solid var(--linea); min-width: 0; }
.cinta { display: inline-block; margin: 0 0 6px; padding: 3px 10px; border-radius: 99px; background: var(--verde-claro); color: var(--verde); font-size: 14px; font-weight: 600; }
h1 { margin: 0 0 12px; font-size: 34px; line-height: 1.2; color: var(--verde); }
h2 { margin: 48px 0 12px; padding-top: 20px; border-top: 3px solid var(--verde-claro); font-size: 27px; line-height: 1.25; color: var(--verde); }
h3 { margin: 32px 0 8px; font-size: 21px; line-height: 1.3; }
h4 { margin: 24px 0 6px; font-size: 18px; }
p, li { max-width: 72ch; }
li { margin: 6px 0; }
li > p { margin: 8px 0; }
ol, ul { padding-left: 28px; }
ol > li::marker { font-weight: 700; color: var(--verde); }
strong { font-weight: 650; }
code { font: 0.88em Consolas, "Cascadia Mono", monospace; background: #eef2f0; padding: 1px 5px; border-radius: 4px; word-break: break-word; }
.donde { display: inline-block; margin: 12px 0 4px; padding: 6px 14px; border-radius: 8px; background: var(--ambar); border: 1px solid #f0dca8; }
.vas-a-ver { margin: 8px 0; padding: 8px 14px; border-left: 4px solid var(--verde-medio); background: var(--verde-claro); border-radius: 0 8px 8px 0; }
figure { margin: 18px 0 26px; max-width: 900px; }
figure img { display: block; width: 100%; height: auto; border: 1px solid var(--linea); border-radius: 10px; box-shadow: 0 4px 16px rgba(20, 40, 30, .10); cursor: zoom-in; }
figure.grande { position: fixed; inset: 0; z-index: 10; max-width: none; margin: 0; padding: 16px; overflow: auto; background: rgba(15, 22, 19, .92); cursor: zoom-out; }
figure.grande img { width: auto; max-width: none; margin: 0 auto; cursor: zoom-out; }
figure.grande figcaption { text-align: center; color: #fff; }
figcaption { margin-top: 8px; font-size: 15px; color: var(--suave); }
figcaption::before { content: "▲ "; color: var(--naranja); }
figcaption::after { content: " · toca la imagen para verla en grande"; color: var(--suave); font-size: 13px; }
figure.grande figcaption::after { content: " · toca de nuevo o presiona Esc para cerrar"; color: #cfd8d3; }
.tabla { overflow-x: auto; margin: 14px 0 22px; border: 1px solid var(--linea); border-radius: 10px; }
table { width: 100%; border-collapse: collapse; font-size: 16px; }
th, td { padding: 9px 12px; text-align: left; vertical-align: top; border-bottom: 1px solid var(--linea); }
th { background: var(--verde-claro); color: var(--verde); font-weight: 650; }
tbody tr:last-child td { border-bottom: 0; }
tbody tr:nth-child(even) td { background: #fafcfb; }
td:first-child { font-weight: 600; min-width: 140px; }
.comando { position: relative; margin: 12px 0 18px; max-width: 900px; }
pre { margin: 0; padding: 14px 16px; padding-right: 96px; background: #1d2723; color: #e8f1ec; border-radius: 10px; overflow-x: auto; }
pre code { background: none; padding: 0; color: inherit; font-size: 15px; word-break: normal; white-space: pre; }
.copiar { position: absolute; top: 8px; right: 8px; padding: 5px 12px; border: 1px solid #5d6e66; border-radius: 6px; background: #2c3a34; color: #fff; font: 600 14px "Segoe UI", system-ui, sans-serif; cursor: pointer; }
.copiar:hover, .copiar:focus-visible { background: var(--verde-medio); }
.falta { color: #b42318; font-weight: 600; }
.pie { margin-top: 48px; padding-top: 16px; border-top: 1px solid var(--linea); font-size: 14px; color: var(--suave); }
.arriba { position: fixed; right: 16px; bottom: 16px; padding: 8px 14px; border-radius: 99px; background: var(--verde); color: #fff; text-decoration: none; font-weight: 600; font-size: 15px; box-shadow: 0 4px 12px rgba(0, 0, 0, .18); }
:focus-visible { outline: 3px solid var(--naranja); outline-offset: 2px; }
@media (min-width: 1100px) {
  .pagina { grid-template-columns: 290px minmax(0, 1fr); }
  .indice { position: sticky; top: 0; align-self: start; max-height: 100vh; overflow-y: auto; padding: 28px 18px; }
  main { padding: 40px 48px 64px; border-top: 0; border-left: 1px solid var(--linea); min-height: 100vh; }
  .arriba { display: none; }
}
@media print {
  body { background: #fff; font-size: 12pt; }
  .indice, .arriba, .copiar { display: none; }
  .pagina { display: block; }
  main { padding: 0; border: 0; }
  figure, .tabla, pre { break-inside: avoid; }
  h2 { break-before: page; }
  figure img { box-shadow: none; }
  figcaption::after { content: none; }
}
CSS;

$guion = <<<'JS'
document.addEventListener('click', function (e) {
  var b = e.target.closest('.copiar');
  if (b) {
    var texto = b.parentNode.querySelector('code').textContent;
    var listo = function () { b.textContent = 'Copiado'; setTimeout(function () { b.textContent = 'Copiar'; }, 1600); };
    var aMano = function () { var t = document.createElement('textarea'); t.value = texto; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); listo(); } catch (x) {} t.remove(); };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(texto).then(listo, aMano); } else { aMano(); }
    return;
  }
  // Tocar una captura la abre en grande; tocarla otra vez (o Esc) la cierra.
  var figura = e.target.closest('figure');
  if (figura) { figura.classList.toggle('grande'); }
});
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') { document.querySelectorAll('figure.grande').forEach(function (f) { f.classList.remove('grande'); }); }
});
JS;

$html = <<<HTML
<!doctype html>
<html lang="es-CL">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$titulo}</title>
<style>
{$estilos}
</style>
</head>
<body>
<div class="pagina">
<nav class="indice" id="indice" aria-label="Índice de la guía">
<h2>Índice</h2>
<ul>
{$indice}</ul>
</nav>
<main>
<p class="cinta">{$cinta}</p>
{$cuerpo}
<p class="pie">Esta página se armó el {$fecha} desde <code>{$nombre_origen}</code>. Si cambias ese archivo, vuelve a armarla en PowerShell, dentro de la carpeta del proyecto: <code>C:\\xampp\\php\\php.exe tareas\\generar-guia.php{$volver}</code></p>
</main>
</div>
<a class="arriba" href="#indice">↑ Índice</a>
<script>
{$guion}
</script>
</body>
</html>

HTML;

file_put_contents($destino, $html);
$faltan = $GLOBALS['guia']['faltan'];
printf("Listo: {$nombre_destino} (%s KB, %d capturas, %d secciones en el índice).\n", number_format(strlen($html) / 1024, 0, ',', '.'), $GLOBALS['guia']['imagenes'], count($GLOBALS['guia']['indice']));
if ($faltan) {
    echo 'Faltan estas capturas: ', implode(', ', $faltan), "\n";
    exit(1);
}
