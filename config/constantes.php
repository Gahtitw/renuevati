<?php
// Prefijos de códigos únicos (RNF-11): sin 0, O, 1 ni I para evitar confusión
define('PREFIJO_STICKER',   'RTI-ST-');
define('PREFIJO_INTERNO',   'RTI-IN-');
define('PREFIJO_CERT',      'RTI-C-');
define('PREFIJO_ENTREGA',   'E-');
define('PREFIJO_LOTE',      'L-');
define('CHARSET_CODIGO',    'ABCDEFGHJKLMNPQRSTUVWXYZ23456789');

// Estados del equipo (los 13 de la máquina de estados)
define('ESTADO_DECLARADO',            'declarado');
define('ESTADO_EN_PUNTO_ACOPIO',      'en_punto_acopio');
define('ESTADO_EN_TRASLADO',          'en_traslado');
define('ESTADO_NO_RECIBIDO',          'no_recibido');
define('ESTADO_RECIBIDO',             'recibido');
define('ESTADO_RETENIDO',             'retenido');
define('ESTADO_ENTREGADO_POLICIA',    'entregado_policia');
define('ESTADO_POR_DIAGNOSTICAR',     'por_diagnosticar');
define('ESTADO_POR_BORRAR',           'por_borrar');
define('ESTADO_POR_DEFINIR_DESTINO',  'por_definir_destino');
define('ESTADO_ESPERANDO_APROBACION', 'esperando_aprobacion');
define('ESTADO_CON_DESTINO',          'con_destino');
define('ESTADO_FINALIZADO',           'finalizado');

// Texto público de cada estado (lo que ve el usuario, RNF-08)
// Oculta motivos internos: Retenido → "En revisión", etc.
define('TEXTO_ESTADOS_USUARIO', [
    'declarado'            => 'Declarado',
    'en_punto_acopio'      => 'En punto de acopio',
    'en_traslado'          => 'En tránsito',
    'no_recibido'          => 'No recibido',
    'recibido'             => 'Recibido',
    'retenido'             => 'En revisión',
    'entregado_policia'    => 'Proceso cerrado',
    'por_diagnosticar'     => 'En proceso',
    'por_borrar'           => 'En proceso',
    'por_definir_destino'  => 'En proceso',
    'esperando_aprobacion' => 'Por definir destino',
    'con_destino'          => 'Listo para salida',
    'finalizado'           => 'Finalizado',
]);

// Roles de trabajadores internos
define('ROL_OPERARIO',      'operario');
define('ROL_TECNICO',       'tecnico');
define('ROL_SUPERVISOR',    'supervisor');
define('ROL_ADMINISTRADOR', 'administrador');
