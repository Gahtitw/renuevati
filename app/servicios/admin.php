<?php
// -- Lo que hace el administrador: trabajadores, empresas y configuración.
/**
 * Lógica del administrador: trabajadores, empresas, tabla de puntos,
 * parámetros, recompensas, equipos reportados, noticias, registro de
 * actividad y panel de impacto (RF-62 a RF-68).
 * La logística (puntos de acopio, stickers y retiros) está en logistica.php.
 */

/** Cantidades que se muestran como aviso en el menú del administrador. */
function admin_pendientes(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [
            'empresas' => (int) bd_valor("SELECT COUNT(*) FROM usuario WHERE tipo = 'empresa' AND estado = 'pendiente' AND eliminado_en IS NULL"),
            'comunidad' => pedidos_pendientes_total(),
            'logistica' => (int) bd_valor("SELECT COUNT(*) FROM solicitud_retiro WHERE estado = 'pendiente'")
                         + count(array_filter(puntos_con_estado(), fn ($p) => $p['requiere'] && !$p['retiro_id'])),
        ];
    }
    return $cache;
}

// ---------------------------------------------------------------------------
// Trabajadores (RF-63): se crean, se editan y se desactivan; nunca se eliminan
// ---------------------------------------------------------------------------

function trabajadores_todos(): array
{
    return bd_filas('SELECT id, nombre, correo, rol, activo, hash_contrasena IS NOT NULL AS tiene_clave, creado_en FROM trabajador ORDER BY activo DESC, nombre');
}

/** Envía el enlace para que el trabajador fije su contraseña. Vence en 24 horas. */
function trabajador_enviar_enlace(array $trabajador): void
{
    $horas = (int) config('seguridad.confirmar_horas');
    $token = token_crear('fijar_contrasena', null, (int) $trabajador['id'], $horas * 60);
    correo_enviar($trabajador['correo'], 'Crea tu contraseña de RenuevaTI', 'trabajador-bienvenida', [
        'nombre' => $trabajador['nombre'], 'rol' => ROLES_INTERNOS[$trabajador['rol']] ?? $trabajador['rol'],
        'enlace' => url_absoluta('cuenta/restablecer.php?token=' . $token), 'horas' => $horas,
    ]);
}

/** Crea o edita un trabajador. Devuelve los errores por campo. */
function trabajador_guardar(?int $id, array $f, array $admin): array
{
    $errores = [];
    $nombre = texto_limpio((string) ($f['nombre'] ?? ''));
    $correo = correo_normalizar((string) ($f['correo'] ?? ''));
    $rol = (string) ($f['rol'] ?? '');

    if (!nombre_valido($nombre, 3, 120)) {
        $errores['nombre'] = 'Escribe el nombre y el apellido (solo letras).';
    }
    if (!isset(ROLES_INTERNOS[$rol])) {
        $errores['rol'] = 'Elige un rol.';
    }

    if ($id === null) {
        if (!correo_valido($correo)) {
            $errores['correo'] = 'Escribe un correo válido.';
        } elseif (bd_valor('SELECT COUNT(*) FROM trabajador WHERE correo = ?', [$correo])) {
            $errores['correo'] = 'Ya existe un trabajador con ese correo.';
        }
        if ($errores) {
            return $errores;
        }
        bd_consulta('INSERT INTO trabajador (nombre, correo, rol, activo, creado_en) VALUES (?, ?, ?, 1, ?)', [$nombre, $correo, $rol, ahora()]);
        $nuevo = (int) bd()->lastInsertId();
        actividad('creo_trabajador', 'trabajador', $nuevo, null, $rol);
        trabajador_enviar_enlace(['id' => $nuevo, 'nombre' => $nombre, 'correo' => $correo, 'rol' => $rol]);
        return [];
    }

    $actual = bd_fila('SELECT * FROM trabajador WHERE id = ?', [$id]);
    if (!$actual) {
        return ['nombre' => 'Ese trabajador no existe.'];
    }
    // Nadie se cambia su propio rol: evita quedarse sin acceso por error.
    if ($id === (int) $admin['id'] && $rol !== $actual['rol']) {
        $errores['rol'] = 'No puedes cambiar tu propio rol. Pídeselo a otro administrador.';
    }
    if ($actual['rol'] === 'administrador' && $rol !== 'administrador' && !trabajador_quedan_admins($id)) {
        $errores['rol'] = 'Tiene que quedar al menos un administrador activo.';
    }
    if ($errores) {
        return $errores;
    }
    bd_consulta('UPDATE trabajador SET nombre = ?, rol = ? WHERE id = ?', [$nombre, $rol, $id]);
    actividad('edito_trabajador', 'trabajador', $id, $actual['nombre'] . ' · ' . $actual['rol'], $nombre . ' · ' . $rol);
    return [];
}

/** ¿Queda otro administrador activo además de este? */
function trabajador_quedan_admins(int $excepto_id): bool
{
    return (bool) bd_valor("SELECT COUNT(*) FROM trabajador WHERE rol = 'administrador' AND activo = 1 AND id <> ?", [$excepto_id]);
}

/** Activa o desactiva. Devuelve un mensaje de error o null. */
function trabajador_cambiar_activo(int $id, bool $activo, array $admin): ?string
{
    $t = bd_fila('SELECT * FROM trabajador WHERE id = ?', [$id]);
    if (!$t) {
        return 'Ese trabajador no existe.';
    }
    if (!$activo && $id === (int) $admin['id']) {
        return 'No puedes desactivar tu propia cuenta.';
    }
    if (!$activo && $t['rol'] === 'administrador' && !trabajador_quedan_admins($id)) {
        return 'Tiene que quedar al menos un administrador activo.';
    }
    bd_consulta('UPDATE trabajador SET activo = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?', [$activo ? 1 : 0, $id]);
    if (!$activo) {
        bd_consulta('DELETE FROM llave_acceso WHERE trabajador_id = ?', [$id]);   // si vuelve, registra su llave de nuevo
    }
    actividad($activo ? 'activo_trabajador' : 'desactivo_trabajador', 'trabajador', $id, $t['activo'] ? 'activo' : 'inactivo', $activo ? 'activo' : 'inactivo');
    return null;
}

// ---------------------------------------------------------------------------
// Empresas (RF-64): aprobar o rechazar en un plazo de 72 horas
// ---------------------------------------------------------------------------

function empresas_pendientes(): array
{
    return bd_filas(
        "SELECT u.id, u.nombres AS contacto, u.correo, u.creado_en, u.correo_confirmado_en, e.razon_social, e.rut, e.direccion_retiro,
                TIMESTAMPDIFF(HOUR, COALESCE(u.correo_confirmado_en, u.creado_en), ?) AS horas
           FROM usuario u JOIN empresa e ON e.usuario_id = u.id
          WHERE u.tipo = 'empresa' AND u.estado = 'pendiente' AND u.eliminado_en IS NULL
          ORDER BY COALESCE(u.correo_confirmado_en, u.creado_en)",
        [ahora()]
    );
}

function empresas_decididas(): array
{
    return bd_filas(
        "SELECT u.id, u.estado, u.correo, e.razon_social, e.rut, e.aparece_en_lista, e.decidida_en, e.motivo_rechazo,
                (SELECT COUNT(*) FROM entrega en JOIN equipo q ON q.entrega_id = en.id
                  WHERE en.usuario_id = u.id AND q.estado NOT IN ('declarado', 'en_punto_acopio', 'en_traslado', 'no_recibido')) AS equipos
           FROM usuario u JOIN empresa e ON e.usuario_id = u.id
          WHERE u.tipo = 'empresa' AND u.estado IN ('activa', 'rechazada') AND u.eliminado_en IS NULL
          ORDER BY u.estado, e.razon_social"
    );
}

/** Aprueba o rechaza una empresa pendiente y le avisa por correo. Devuelve un error o null. */
function empresa_decidir(int $id, bool $aprobar, string $motivo, array $admin): ?string
{
    $empresa = cuenta_por_id($id);
    if (!$empresa || $empresa['tipo'] !== 'empresa' || $empresa['estado'] !== 'pendiente') {
        return 'Esa empresa ya no está pendiente.';
    }
    $motivo = texto_limpio($motivo);
    if (!$aprobar && (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 255)) {
        return 'Escribe el motivo del rechazo (entre 5 y 255 caracteres). Se envía a la empresa.';
    }

    $estado = $aprobar ? 'activa' : 'rechazada';
    bd_consulta('UPDATE usuario SET estado = ? WHERE id = ?', [$estado, $id]);
    bd_consulta('UPDATE empresa SET decidida_por = ?, decidida_en = ?, motivo_rechazo = ? WHERE usuario_id = ?',
        [$admin['id'], ahora(), $aprobar ? null : $motivo, $id]);
    actividad($aprobar ? 'aprobo_empresa' : 'rechazo_empresa', 'usuario', $id, 'pendiente', $estado);

    correo_enviar($empresa['correo'], $aprobar ? 'Tu empresa fue aprobada en RenuevaTI' : 'Sobre el registro de tu empresa en RenuevaTI', 'empresa-decision', [
        'nombre' => $empresa['nombres'], 'razon_social' => $empresa['razon_social'], 'aprobada' => $aprobar,
        'motivo' => $motivo, 'enlace' => url_absoluta('cuenta/ingresar.php'),
    ]);
    return null;
}

// ---------------------------------------------------------------------------
// Tabla de puntos y parámetros (RF-65, RNF-22)
// ---------------------------------------------------------------------------

/** Tabla de puntos como [categoria_id => ['nombre', 'por_kg', 'valores' => [estado => puntos]]]. */
function tabla_puntos_completa(): array
{
    $tabla = [];
    foreach (categorias() as $c) {
        $tabla[(int) $c['id']] = ['nombre' => $c['nombre'], 'por_kg' => $c['nombre'] === 'Cables', 'valores' => []];
    }
    foreach (bd_filas('SELECT categoria_id, estado_equipo, puntos, por_kg FROM tabla_puntos') as $f) {
        if (isset($tabla[(int) $f['categoria_id']])) {
            $tabla[(int) $f['categoria_id']]['valores'][$f['estado_equipo']] = (int) $f['puntos'];
            $tabla[(int) $f['categoria_id']]['por_kg'] = (bool) $f['por_kg'];
        }
    }
    return $tabla;
}

function tabla_puntos_ultimo_cambio(): ?array
{
    return bd_fila('SELECT tp.actualizado_en, t.nombre FROM tabla_puntos tp LEFT JOIN trabajador t ON t.id = tp.actualizado_por
                    ORDER BY tp.actualizado_en DESC LIMIT 1');
}

/**
 * Guarda la tabla de puntos. $enviado = [categoria_id => [estado => valor]].
 * Solo escribe lo que cambió y deja cada cambio en el registro de actividad.
 * Devuelve [cantidad de cambios, error o null].
 */
function tabla_puntos_guardar(array $enviado, array $admin): array
{
    $tabla = tabla_puntos_completa();
    $cambios = [];
    foreach ($tabla as $categoria_id => $fila) {
        foreach (['funciona', 'se_puede_reparar', 'solo_reciclaje'] as $estado) {
            $texto = preg_replace('/[^\d]/', '', (string) ($enviado[$categoria_id][$estado] ?? ''));
            if ($texto === '' || (int) $texto > 100000) {
                return [0, 'Revisa los puntos de "' . $fila['nombre'] . '": deben ser un número entre 0 y 100.000.'];
            }
            $antes = $fila['valores'][$estado] ?? null;
            if ($antes !== (int) $texto) {
                $cambios[] = [$categoria_id, $estado, $antes, (int) $texto, $fila];
            }
        }
    }
    foreach ($cambios as [$categoria_id, $estado, $antes, $despues, $fila]) {
        bd_consulta(
            'INSERT INTO tabla_puntos (categoria_id, estado_equipo, puntos, por_kg, actualizado_por, actualizado_en) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE puntos = VALUES(puntos), actualizado_por = VALUES(actualizado_por), actualizado_en = VALUES(actualizado_en)',
            [$categoria_id, $estado, $despues, $fila['por_kg'] ? 1 : 0, $admin['id'], ahora()]
        );
        actividad('cambio_tabla_puntos', 'tabla_puntos', $fila['nombre'] . ' · ' . $estado, $antes === null ? null : (string) $antes, (string) $despues);
    }
    return [count($cambios), null];
}

/** Parámetros editables: clave => [etiqueta, unidad, mínimo, máximo]. */
const PARAMETROS_EDITABLES = [
    'umbral_empresa'   => ['Umbral de retiro en empresa', 'equipos', 2, 500],
    'nivel_retiro'     => ['Nivel para retiro del punto', '%', 10, 100],
    'dias_sin_retiro'  => ['Días sin retiro', 'días', 1, 90],
    'ajuste_maximo'    => ['Ajuste máximo sin aprobación', '± %', 0, 100],
    'monto_alto_valor' => ['Monto de alto valor', 'CLP', 1000, 100000000],
    'plazo_empresas_h' => ['Plazo de respuesta a empresas y pedidos', 'horas', 1, 720],
    'pedido_maximo'    => ['Equipos por pedido de la comunidad', 'equipos', 1, 200],
];

/**
 * Parámetros de la economía de los puntos. El valor del punto no está: si cambiara, los puntos que las
 * personas ya ganaron valdrían otra cosa.
 */
const PARAMETROS_PUNTOS = [
    'parte_persona' => ['Parte de la persona', '% del valor del equipo', 5, 60],
    'bono_primera'  => ['Bono de bienvenida', 'puntos', 0, 1000],
    'costo_equipo'  => ['Retirar, recibir y clasificar', 'CLP por equipo', 0, 100000],
    'costo_borrado' => ['Diagnosticar, borrar y certificar', 'CLP por equipo', 0, 100000],
    'costo_venta'   => ['Vender: limpieza, garantía y comisión', '% del precio', 0, 50],
];

/** Guarda los parámetros de una lista. Devuelve [cantidad de cambios, errores por clave]. */
function parametros_guardar(array $enviado, array $admin, array $lista = PARAMETROS_EDITABLES): array
{
    $errores = [];
    $nuevos = [];
    foreach ($lista as $clave => [$etiqueta, , $minimo, $maximo]) {
        $texto = preg_replace('/[^\d]/', '', (string) ($enviado[$clave] ?? ''));
        if ($texto === '' || (int) $texto < $minimo || (int) $texto > $maximo) {
            $errores[$clave] = 'Debe ser un número entre ' . numero_cl($minimo) . ' y ' . numero_cl($maximo) . '.';
        } else {
            $nuevos[$clave] = (string) (int) $texto;
        }
    }
    if ($errores) {
        return [0, $errores];
    }
    $cambios = 0;
    foreach ($nuevos as $clave => $valor) {
        $antes = parametro($clave);
        if ($antes !== $valor) {
            bd_consulta('UPDATE parametro SET valor = ?, actualizado_por = ?, actualizado_en = ? WHERE clave = ?', [$valor, $admin['id'], ahora(), $clave]);
            actividad('cambio_parametro', 'parametro', $clave, $antes, $valor);
            $cambios++;
        }
    }
    return [$cambios, []];
}

// ---------------------------------------------------------------------------
// Recompensas del canje
// ---------------------------------------------------------------------------

const RECOMPENSA_ICONOS = [
    'gift' => 'Regalo', 'cup-hot' => 'Café', 'tree' => 'Árbol', 'film' => 'Cine', 'laptop' => 'Computador',
    'phone' => 'Celular', 'headphones' => 'Audífonos', 'book' => 'Libro', 'cart' => 'Compras',
    'ticket-perforated' => 'Entrada', 'bicycle' => 'Bicicleta', 'bus-front' => 'Transporte', 'heart' => 'Donación',
];

function recompensas_todas(): array
{
    return bd_filas("SELECT r.*, (SELECT COUNT(*) FROM canje c WHERE c.recompensa_id = r.id AND c.estado <> 'anulado') AS canjes
                       FROM recompensa r ORDER BY r.activo DESC, r.orden, r.puntos");
}

/** Crea o edita una recompensa. Devuelve los errores por campo. */
function recompensa_guardar(?int $id, array $f, ?array $foto): array
{
    $errores = [];
    $nombre = texto_limpio((string) ($f['nombre'] ?? ''));
    $descripcion = texto_limpio((string) ($f['descripcion'] ?? ''));
    $categoria = texto_limpio((string) ($f['categoria'] ?? ''));
    $costo = (int) preg_replace('/[^\d]/', '', (string) ($f['costo'] ?? ''));
    $puntos = recompensa_puntos($costo);   // salen solos de lo que cuesta: así ninguna recompensa es injusta
    $orden = (int) ($f['orden'] ?? 0);
    $icono = (string) ($f['icono'] ?? 'gift');

    if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 80) { $errores['nombre'] = 'Escribe un nombre de entre 3 y 80 caracteres.'; }
    if (mb_strlen($descripcion) < 5 || mb_strlen($descripcion) > 200) { $errores['descripcion'] = 'Describe la recompensa en 5 a 200 caracteres.'; }
    if (mb_strlen($categoria) < 2 || mb_strlen($categoria) > 40) { $errores['categoria'] = 'Escribe la categoría, por ejemplo Cafetería.'; }
    if ($costo < 100 || $costo > 10000000) { $errores['costo'] = 'Escribe cuánto le cuesta a RenuevaTI, en pesos (mínimo $100).'; }
    if (!isset(RECOMPENSA_ICONOS[$icono])) { $icono = 'gift'; }
    if ($orden < 0 || $orden > 999) { $orden = 0; }

    $actual = $id ? bd_fila('SELECT * FROM recompensa WHERE id = ?', [$id]) : null;
    if ($id && !$actual) {
        return ['nombre' => 'Esa recompensa no existe.'];
    }
    $ruta_foto = $actual['foto'] ?? null;
    if (!$errores && $foto && ($foto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        [$nueva, $error] = imagen_publica_guardar($foto, 'recompensas');
        if ($error) {
            $errores['foto'] = $error;
        } else {
            imagen_publica_borrar($ruta_foto);
            $ruta_foto = $nueva;
        }
    }
    if (!$errores && !empty($f['quitar_foto'])) {
        imagen_publica_borrar($ruta_foto);
        $ruta_foto = null;
    }
    if ($errores) {
        return $errores;
    }

    $datos = [$nombre, $descripcion, $categoria, $costo, $puntos, $icono, $orden, empty($f['activo']) ? 0 : 1, $ruta_foto];
    if ($id) {
        bd_consulta('UPDATE recompensa SET nombre = ?, descripcion = ?, categoria = ?, costo = ?, puntos = ?, icono = ?, orden = ?, activo = ?, foto = ? WHERE id = ?', [...$datos, $id]);
        actividad('edito_recompensa', 'recompensa', $id, $actual['nombre'] . ' · ' . $actual['puntos'], $nombre . ' · ' . $puntos);
    } else {
        bd_consulta('INSERT INTO recompensa (nombre, descripcion, categoria, costo, puntos, icono, orden, activo, foto, creado_en) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$datos, ahora()]);
        actividad('creo_recompensa', 'recompensa', (int) bd()->lastInsertId(), null, $nombre . ' · ' . $puntos);
    }
    return [];
}

// ---------------------------------------------------------------------------
// Equipos reportados como robados (RF-66)
// ---------------------------------------------------------------------------

function reportes_listar(string $buscar = ''): array
{
    $buscar = strtoupper(preg_replace('/\s+/', '', $buscar) ?? '');
    $sql = "SELECT r.*, t.nombre AS creado_por_nombre,
                   (SELECT COUNT(*) FROM equipo q
                     WHERE (q.serie_leida = r.serie_imei OR q.serie_declarada = r.serie_imei)
                       AND q.estado NOT IN ('finalizado', 'no_recibido', 'entregado_policia')) AS coincidencias
              FROM reporte r JOIN trabajador t ON t.id = r.creado_por";
    $parametros = [];
    if ($buscar !== '') {
        $sql .= ' WHERE r.serie_imei LIKE ?';
        $parametros[] = '%' . addcslashes($buscar, '%_\\') . '%';
    }
    return bd_filas($sql . " ORDER BY r.estado = 'vigente' DESC, r.fecha DESC, r.id DESC LIMIT 300", $parametros);
}

/**
 * Agrega un reporte y lo compara con los equipos en proceso.
 * Los que están Recibidos o Por diagnosticar se retienen de inmediato; los demás
 * se retendrán cuando lleguen a la planta. Al dueño nunca se le dice el motivo (RNF-08).
 * Devuelve ['errores' => [...]] o ['errores' => [], 'retenidos' => n, 'otros' => n].
 */
function reporte_agregar(array $f, array $admin): array
{
    $errores = [];
    $serie = strtoupper(preg_replace('/\s+/', '', (string) ($f['serie_imei'] ?? '')) ?? '');
    $equipo = texto_limpio((string) ($f['equipo_descrito'] ?? ''));
    $origen = texto_limpio((string) ($f['origen'] ?? ''));
    $denuncia = texto_limpio((string) ($f['n_denuncia'] ?? ''));
    $fecha = (string) ($f['fecha'] ?? date('Y-m-d'));

    if (!preg_match('/^[A-Z0-9\-\/]{4,40}$/', $serie)) { $errores['serie_imei'] = 'La serie o IMEI lleva letras, números y guiones (entre 4 y 40).'; }
    elseif (bd_valor("SELECT COUNT(*) FROM reporte WHERE serie_imei = ? AND estado = 'vigente'", [$serie])) { $errores['serie_imei'] = 'Ya hay un reporte vigente con esa serie.'; }
    if (mb_strlen($equipo) > 120) { $errores['equipo_descrito'] = 'Describe el equipo en menos de 120 caracteres.'; }
    if (mb_strlen($origen) < 3 || mb_strlen($origen) > 80) { $errores['origen'] = 'Indica el origen, por ejemplo "Denuncia del dueño".'; }
    if (mb_strlen($denuncia) < 1 || mb_strlen($denuncia) > 30) { $errores['n_denuncia'] = 'Escribe el número de denuncia.'; }
    $d = DateTime::createFromFormat('Y-m-d', $fecha);
    if (!$d || $d->format('Y-m-d') !== $fecha || $fecha > date('Y-m-d')) { $errores['fecha'] = 'Elige una fecha válida, no posterior a hoy.'; }
    if ($errores) {
        return ['errores' => $errores];
    }

    $pdo = bd();
    $pdo->beginTransaction();
    try {
        bd_consulta('INSERT INTO reporte (serie_imei, equipo_descrito, origen, n_denuncia, fecha, estado, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$serie, $equipo === '' ? null : $equipo, $origen, $denuncia, $fecha, 'vigente', $admin['id']]);
        $reporte_id = (int) $pdo->lastInsertId();
        actividad('agrego_reporte', 'reporte', $reporte_id, null, $serie);

        $coinciden = bd_filas(
            "SELECT id, estado FROM equipo WHERE (serie_leida = ? OR serie_declarada = ?)
                AND estado NOT IN ('finalizado', 'no_recibido', 'entregado_policia', 'retenido')",
            [$serie, $serie]
        );
        $retenidos = 0;
        foreach ($coinciden as $q) {
            if (in_array($q['estado'], ['recibido', 'por_diagnosticar'], true)) {
                equipo_cambiar_estado((int) $q['id'], 'retener', 'sistema', null);
                bd_consulta('INSERT INTO caso_retencion (equipo_id, reporte_id, motivo, retenido_en) VALUES (?, ?, ?, ?)',
                    [$q['id'], $reporte_id, 'Coincide con el reporte de la denuncia N° ' . $denuncia, ahora()]);
                $retenidos++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    if ($retenidos > 0) {
        foreach (bd_filas("SELECT correo FROM trabajador WHERE rol = 'supervisor' AND activo = 1") as $supervisor) {
            correo_enviar($supervisor['correo'], 'Equipo retenido por coincidir con un reporte', 'equipo-retenido', [
                'serie' => $serie, 'denuncia' => $denuncia, 'cantidad' => $retenidos,
            ]);
        }
    }
    return ['errores' => [], 'retenidos' => $retenidos, 'otros' => count($coinciden) - $retenidos];
}

function reporte_cerrar(int $id): bool
{
    $filas = bd_consulta("UPDATE reporte SET estado = 'cerrado' WHERE id = ? AND estado = 'vigente'", [$id])->rowCount();
    if ($filas) {
        actividad('cerro_reporte', 'reporte', $id, 'vigente', 'cerrado');
    }
    return $filas > 0;
}

// ---------------------------------------------------------------------------
// Noticias (RF-67)
// ---------------------------------------------------------------------------

function noticias_admin(): array
{
    return bd_filas('SELECT n.id, n.titulo, n.estado, n.publicada_en, n.foto, e.razon_social AS empresa
                       FROM noticia n LEFT JOIN empresa e ON e.usuario_id = n.empresa_id
                      ORDER BY n.estado = \'borrador\' DESC, COALESCE(n.publicada_en, \'9999-12-31\') DESC, n.id DESC');
}

/** Empresas aprobadas, para relacionarlas con una noticia. */
function empresas_para_noticia(): array
{
    return bd_filas("SELECT e.usuario_id AS id, e.razon_social FROM empresa e JOIN usuario u ON u.id = e.usuario_id
                      WHERE u.estado = 'activa' AND u.eliminado_en IS NULL ORDER BY e.razon_social");
}

/** Crea o edita una noticia. Devuelve los errores por campo. */
function noticia_guardar(?int $id, array $f, ?array $foto, array $admin): array
{
    $errores = [];
    $titulo = texto_limpio((string) ($f['titulo'] ?? ''));
    $resumen = texto_limpio((string) ($f['resumen'] ?? ''));
    $texto = texto_limpio((string) ($f['texto'] ?? ''));
    $empresa_id = (int) ($f['empresa_id'] ?? 0) ?: null;
    $publicar = !empty($f['publicar']);

    if (mb_strlen($titulo) < 5 || mb_strlen($titulo) > 150) { $errores['titulo'] = 'Escribe un título de entre 5 y 150 caracteres.'; }
    if (mb_strlen($resumen) < 10 || mb_strlen($resumen) > 300) { $errores['resumen'] = 'Escribe un resumen de entre 10 y 300 caracteres.'; }
    if (mb_strlen($texto) < 20 || mb_strlen($texto) > 20000) { $errores['texto'] = 'Escribe el texto de la noticia (al menos 20 caracteres).'; }
    if ($empresa_id && !bd_valor("SELECT COUNT(*) FROM empresa e JOIN usuario u ON u.id = e.usuario_id WHERE e.usuario_id = ? AND u.estado = 'activa'", [$empresa_id])) {
        $errores['empresa_id'] = 'Esa empresa no está aprobada.';
    }

    $actual = $id ? bd_fila('SELECT * FROM noticia WHERE id = ?', [$id]) : null;
    if ($id && !$actual) {
        return ['titulo' => 'Esa noticia no existe.'];
    }
    $ruta_foto = $actual['foto'] ?? null;
    if (!$errores && $foto && ($foto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        [$nueva, $error] = imagen_publica_guardar($foto, 'noticias');
        if ($error) {
            $errores['foto'] = $error;
        } else {
            imagen_publica_borrar($ruta_foto);
            $ruta_foto = $nueva;
        }
    }
    if (!$errores && !empty($f['quitar_foto'])) {
        imagen_publica_borrar($ruta_foto);
        $ruta_foto = null;
    }
    if ($errores) {
        return $errores;
    }

    $estado = $publicar ? 'publicada' : 'borrador';
    // La fecha de publicación se fija la primera vez que se publica y se conserva.
    $publicada_en = $publicar ? ($actual['publicada_en'] ?? ahora()) : ($actual['publicada_en'] ?? null);
    if ($id) {
        bd_consulta('UPDATE noticia SET titulo = ?, resumen = ?, texto = ?, foto = ?, empresa_id = ?, estado = ?, publicada_en = ? WHERE id = ?',
            [$titulo, $resumen, $texto, $ruta_foto, $empresa_id, $estado, $publicada_en, $id]);
        actividad('edito_noticia', 'noticia', $id, $actual['estado'], $estado);
    } else {
        bd_consulta('INSERT INTO noticia (titulo, resumen, texto, foto, empresa_id, estado, publicada_en, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$titulo, $resumen, $texto, $ruta_foto, $empresa_id, $estado, $publicada_en, $admin['id']]);
        actividad('creo_noticia', 'noticia', (int) bd()->lastInsertId(), null, $estado);
    }
    return [];
}

// ---------------------------------------------------------------------------
// Registro de actividad (RF-68): solo lectura, con filtros y exportación
// ---------------------------------------------------------------------------

/** Nombres legibles de las acciones más comunes; las demás se muestran tal cual. */
const ACCIONES_NOMBRES = [
    'ingreso' => 'Ingresó', 'ingreso_fallido' => 'Ingreso fallido', 'bloqueo_por_intentos' => 'Cuenta bloqueada', 'cerro_sesion' => 'Cerró sesión',
    'codigo_incorrecto' => 'Código incorrecto', 'creo_cuenta' => 'Creó su cuenta', 'confirmo_correo' => 'Confirmó su correo',
    'cambio_contrasena' => 'Cambió la contraseña', 'pidio_recuperar_contrasena' => 'Pidió recuperar contraseña', 'cambio_correo' => 'Cambió el correo',
    'elimino_cuenta' => 'Eliminó su cuenta', 'declaro_equipo' => 'Declaró un equipo', 'declaro_entrega' => 'Declaró una entrega',
    'vinculo_sticker' => 'Vinculó un sticker', 'elimino_equipo' => 'Eliminó un equipo', 'cambio_estado' => 'Cambió el estado',
    'canjeo_puntos' => 'Canjeó puntos', 'aprobo_empresa' => 'Aprobó una empresa', 'rechazo_empresa' => 'Rechazó una empresa',
    'creo_trabajador' => 'Creó un trabajador', 'edito_trabajador' => 'Editó un trabajador', 'desactivo_trabajador' => 'Desactivó un trabajador',
    'activo_trabajador' => 'Activó un trabajador', 'cambio_tabla_puntos' => 'Cambió la tabla de puntos', 'cambio_parametro' => 'Cambió un parámetro',
    'genero_stickers' => 'Generó stickers', 'anulo_stickers' => 'Anuló stickers', 'programo_retiro' => 'Programó un retiro',
    'confirmo_retiro' => 'Confirmó un retiro', 'reprogramo_retiro' => 'Cambió la fecha de un retiro', 'cancelo_retiro' => 'Canceló un retiro', 'cancelo_solicitud_retiro' => 'Canceló una solicitud de retiro',
    'agrego_reporte' => 'Agregó un reporte', 'cerro_reporte' => 'Cerró un reporte', 'creo_noticia' => 'Creó una noticia', 'edito_noticia' => 'Editó una noticia',
    'creo_punto' => 'Creó un punto de acopio', 'edito_punto' => 'Editó un punto de acopio', 'anoto_nivel' => 'Anotó el nivel de un punto',
    'creo_recompensa' => 'Creó una recompensa', 'edito_recompensa' => 'Editó una recompensa',
    'canje_usado' => 'Marcó un canje como usado', 'canje_anulado' => 'Anuló un canje y devolvió los puntos',
    'cargo_datos_demo' => 'Cargó los datos de prueba', 'ordeno_datos_demo' => 'Ordenó los datos de prueba', 'cierre_sesion' => 'Cerró sesión', 'declarar_equipo' => 'Declaró un equipo',
    'descargo_etiquetas' => 'Descargó etiquetas', 'descargo_sello' => 'Descargó el sello', 'descargo_stickers' => 'Descargó stickers',
    'descargo_sus_datos' => 'Descargó sus datos', 'edito_cuenta' => 'Editó su cuenta', 'envio_mensaje_contacto' => 'Envió un mensaje de contacto',
    'pidio_cambio_correo' => 'Pidió cambiar su correo', 'registro_correo_repetido' => 'Se registró con un correo que ya existía',
    'respaldo_base' => 'Respaldó la base de datos', 'subio_foto' => 'Subió una foto',
    'recibio_equipo' => 'Recibió un equipo', 'registro_sin_sticker' => 'Registró un equipo sin sticker', 'clasifico_equipo' => 'Clasificó un equipo',
    'retuvo_equipo' => 'Retuvo un equipo', 'ubico_equipo' => 'Anotó la ubicación en bodega', 'cerro_recepcion' => 'Cerró la recepción de un lote',
    'imprimio_sticker' => 'Imprimió un sticker interno', 'corrigio_categoria' => 'Corrigió la categoría de un equipo',
    'diagnostico_equipo' => 'Diagnosticó un equipo', 'borrado_fallido' => 'Registró un borrado fallido', 'emitio_certificado' => 'Emitió un certificado',
    'confirmo_destino' => 'Confirmó un destino', 'pidio_aprobacion' => 'Pidió aprobación', 'cancelo_aprobacion' => 'Canceló una solicitud de aprobación',
    'agrego_llave' => 'Agregó una llave de acceso', 'elimino_llave' => 'Eliminó una llave de acceso', 'llave_sospechosa' => 'Una llave de acceso pudo ser copiada',
    'detecto_alerta' => 'Detectó algo fuera de lo normal', 'reviso_alerta' => 'Revisó una alerta',
    'marco_salida' => 'Marcó la salida de un equipo', 'descargo_certificado' => 'Descargó un certificado',
    'imprimio_pasaporte' => 'Imprimió la etiqueta de un pasaporte digital', 'emitio_pasaporte' => 'Emitió el pasaporte digital de un equipo',
    'emitio_pasaportes_antiguos' => 'Emitió los pasaportes de equipos que ya habían salido',
    'aprobo_solicitud' => 'Aprobó una solicitud', 'rechazo_solicitud' => 'Rechazó una solicitud',
    'libero_equipo' => 'Liberó un equipo retenido', 'entrego_policia' => 'Entregó un equipo a la policía', 'exporto_registro' => 'Exportó el registro',
    'conecto_sensor' => 'Conectó el sensor de un punto', 'desconecto_sensor' => 'Desconectó el sensor de un punto',
    'sensor_nivel_alto' => 'Un sensor avisó nivel de retiro', 'simulo_lecturas' => 'Generó lecturas de prueba de los sensores',
    'pidio_ayuda' => 'Pidió ayuda para su comunidad', 'confirmo_pedido' => 'Confirmó el correo de un pedido', 'aprobo_pedido' => 'Publicó un pedido',
    'rechazo_pedido' => 'Rechazó un pedido', 'cerro_pedido' => 'Cerró un pedido', 'completo_pedido' => 'Completó un pedido',
    'reenvio_seguimiento' => 'Reenvió el enlace de un pedido', 'asigno_a_pedido' => 'Asignó un equipo a un pedido', 'emitio_acta' => 'Entregó equipos con un acta',
    'confirmo_recepcion' => 'Confirmó que los equipos llegaron', 'aporto_puntos' => 'Donó puntos a un pedido', 'oculto_mensaje' => 'Ocultó el mensaje de una entrega',
    'mostro_mensaje' => 'Volvió a mostrar el mensaje de una entrega', 'imprimio_acta' => 'Imprimió un acta',
    'firmo_certificados_antiguos' => 'Firmó digitalmente los certificados antiguos', 'tarea_diaria' => 'Ejecutó la revisión diaria',
];

function accion_nombre(string $accion): string
{
    return ACCIONES_NOMBRES[$accion] ?? ucfirst(str_replace('_', ' ', $accion));
}

/**
 * Consulta el registro. Filtros: quien ('' | 't<ID>' | 'usuarios' | 'sistema'), accion, desde, hasta.
 * Devuelve [filas, total].
 */
function registro_consultar(array $filtros, int $limite = 50, int $desde_fila = 0): array
{
    $donde = ['1 = 1'];
    $p = [];
    $quien = (string) ($filtros['quien'] ?? '');
    if (preg_match('/^t(\d+)$/', $quien, $m)) {
        $donde[] = "r.actor_tipo = 'trabajador' AND r.actor_id = ?";
        $p[] = (int) $m[1];
    } elseif ($quien === 'usuarios') {
        $donde[] = "r.actor_tipo = 'usuario'";
    } elseif ($quien === 'sistema') {
        $donde[] = "r.actor_tipo = 'sistema'";
    }
    if (($filtros['accion'] ?? '') !== '') {
        $donde[] = 'r.accion = ?';
        $p[] = (string) $filtros['accion'];
    }
    foreach (['desde' => ['>=', ' 00:00:00'], 'hasta' => ['<=', ' 23:59:59']] as $campo => [$operador, $hora]) {
        $fecha = (string) ($filtros[$campo] ?? '');
        $d = DateTime::createFromFormat('Y-m-d', $fecha);
        if ($d && $d->format('Y-m-d') === $fecha) {
            $donde[] = "r.creado_en {$operador} ?";
            $p[] = $fecha . $hora;
        }
    }
    $donde = implode(' AND ', $donde);
    $limite = max(1, min(5000, $limite));
    $desde_fila = max(0, $desde_fila);

    $total = (int) bd_valor("SELECT COUNT(*) FROM registro_actividad r WHERE {$donde}", $p);
    $filas = bd_filas(
        "SELECT r.*, t.nombre AS trabajador, t.rol, u.tipo AS usuario_tipo, u.nombres AS usuario_nombres, e.razon_social,
                q.marca_modelo AS equipo_modelo, s.codigo AS equipo_sticker
           FROM registro_actividad r
           LEFT JOIN trabajador t ON r.actor_tipo = 'trabajador' AND t.id = r.actor_id
           LEFT JOIN usuario u    ON r.actor_tipo = 'usuario' AND u.id = r.actor_id
           LEFT JOIN empresa e    ON e.usuario_id = u.id
           LEFT JOIN equipo q     ON r.entidad = 'equipo' AND q.id = r.entidad_id
           LEFT JOIN sticker s    ON s.id = q.sticker_id
          WHERE {$donde}
          ORDER BY r.id DESC
          LIMIT {$limite} OFFSET {$desde_fila}",
        $p
    );
    return [$filas, $total];
}

/** Quién hizo la acción, en texto: nombre y rol. */
function registro_actor(array $fila): array
{
    if ($fila['actor_tipo'] === 'trabajador') {
        return [$fila['trabajador'] ? nombre_corto($fila['trabajador']) : 'Trabajador #' . $fila['actor_id'], ROLES_INTERNOS[$fila['rol']] ?? 'Trabajador'];
    }
    if ($fila['actor_tipo'] === 'usuario') {
        $nombre = $fila['razon_social'] ?: ($fila['usuario_nombres'] ?: 'Cuenta #' . $fila['actor_id']);
        return [$nombre, $fila['usuario_tipo'] === 'empresa' ? 'Empresa' : 'Persona'];
    }
    return ['Sistema', 'Automático'];
}

/** Sobre qué se hizo la acción. */
function registro_objeto(array $fila): string
{
    if ($fila['entidad'] === 'equipo' && ($fila['equipo_modelo'] || $fila['equipo_sticker'])) {
        return trim(($fila['equipo_modelo'] ?? 'Equipo') . ($fila['equipo_sticker'] ? ' · ' . $fila['equipo_sticker'] : ''));
    }
    $nombres = ['usuario' => 'Cuenta', 'trabajador' => 'Trabajador', 'equipo' => 'Equipo', 'entrega' => 'Entrega', 'canje' => 'Canje',
                'tabla_puntos' => 'Tabla de puntos', 'parametro' => 'Parámetro', 'reporte' => 'Reporte', 'noticia' => 'Noticia',
                'punto_acopio' => 'Punto de acopio', 'retiro' => 'Retiro', 'solicitud_retiro' => 'Solicitud de retiro', 'lote_sticker' => 'Lote de stickers',
                'sticker' => 'Sticker', 'certificado' => 'Certificado', 'recompensa' => 'Recompensa', 'mensaje_contacto' => 'Mensaje de contacto', 'pedido' => 'Pedido', 'acta' => 'Acta', 'sistema' => 'Sistema'];
    return ($nombres[$fila['entidad']] ?? ucfirst($fila['entidad'])) . ($fila['entidad_id'] !== null ? ' ' . $fila['entidad_id'] : '');
}

// ---------------------------------------------------------------------------
// Panel de impacto (RF-62)
// ---------------------------------------------------------------------------

/**
 * Cifras del panel. $periodo = 'AAAA-MM' para un mes, o '' para todo el tiempo.
 */
function impacto_periodo(string $periodo): array
{
    $rango = '';
    $p = [];
    if (preg_match('/^\d{4}-\d{2}$/', $periodo)) {
        $inicio = $periodo . '-01 00:00:00';
        $fin = date('Y-m-d 00:00:00', strtotime($inicio . ' +1 month'));
        $rango = ' AND %s >= ? AND %s < ?';
        $p = [$inicio, $fin];
    }
    $r = fn (string $columna) => $rango === '' ? '' : sprintf($rango, $columna, $columna);

    $recibidos = bd_fila(
        "SELECT COUNT(DISTINCT h.equipo_id) AS equipos, COALESCE(SUM(q.peso_kg), 0) AS kilos
           FROM (SELECT equipo_id, MIN(creado_en) AS creado_en FROM historial_estado WHERE estado_nuevo = 'recibido' GROUP BY equipo_id) h
           JOIN equipo q ON q.id = h.equipo_id WHERE 1 = 1" . $r('h.creado_en'),
        $p
    );
    return [
        'kilos' => (float) $recibidos['kilos'],
        'recibidos' => (int) $recibidos['equipos'],
        'certificados' => (int) bd_valor('SELECT COUNT(*) FROM certificado c WHERE 1 = 1' . $r('c.emitido_en'), $p),
        'donados' => (int) bd_valor("SELECT COUNT(*) FROM destino d WHERE d.salida = 'donado'" . $r('d.salida_en'), $p),
        'destinos' => bd_filas("SELECT d.tipo, COUNT(*) AS n FROM destino d WHERE d.confirmado_en IS NOT NULL" . $r('d.confirmado_en') . ' GROUP BY d.tipo', $p),
    ];
}

/** Equipos recibidos por mes en los últimos $meses meses: ['AAAA-MM' => cantidad]. */
function impacto_por_mes(int $meses = 6): array
{
    $serie = [];
    for ($i = $meses - 1; $i >= 0; $i--) {
        $serie[date('Y-m', strtotime(date('Y-m-01') . " -{$i} months"))] = 0;
    }
    $filas = bd_filas(
        "SELECT DATE_FORMAT(primera, '%Y-%m') AS mes, COUNT(*) AS n
           FROM (SELECT MIN(creado_en) AS primera FROM historial_estado WHERE estado_nuevo = 'recibido' GROUP BY equipo_id) h
          WHERE primera >= ? GROUP BY mes",
        [array_key_first($serie) . '-01 00:00:00']
    );
    foreach ($filas as $f) {
        if (isset($serie[$f['mes']])) {
            $serie[$f['mes']] = (int) $f['n'];
        }
    }
    return $serie;
}

/** Cuántos equipos hay hoy en cada estado. */
function impacto_estados_hoy(): array
{
    $conteo = [];
    foreach (bd_filas('SELECT estado, COUNT(*) AS n FROM equipo GROUP BY estado') as $f) {
        $conteo[$f['estado']] = (int) $f['n'];
    }
    return $conteo;
}

/** Meses con datos para elegir en el panel, del más nuevo al más antiguo. */
function impacto_meses_disponibles(): array
{
    return array_column(bd_filas("SELECT DISTINCT DATE_FORMAT(creado_en, '%Y-%m') AS mes FROM historial_estado WHERE estado_nuevo = 'recibido' ORDER BY mes DESC LIMIT 36"), 'mes');
}

/** "2026-11" → "Noviembre de 2026" */
function mes_nombre(string $periodo): string
{
    $meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    [$anio, $mes] = explode('-', $periodo);
    return $meses[(int) $mes - 1] . ' de ' . $anio;
}
