<?php
// -- Las preguntas frecuentes que responde el bot.
/**
 * Preguntas frecuentes (RF-14).
 * Las responde RecyclenBot (app/config/asistente.php indica qué pregunta responde cada una); no hay una lista
 * aparte en el sitio.
 * Las respuestas son fijas: el bot no inventa nada.
 */
return [
    [
        'pregunta'  => '¿Tiene algún costo?',
        'respuesta' => 'No. Entregar tus equipos es gratis para personas y empresas, incluido el retiro en la dirección de una empresa cuando entrega {umbral_empresa} equipos o más.',
    ],
    [
        'pregunta'  => '¿Necesito una cuenta para reciclar?',
        'respuesta' => 'No. Puedes dejar tu equipo en el tacho sin cuenta, pero se considera donación: no suma puntos y no podrás seguir su recorrido ni recibir el certificado de borrado.',
    ],
    [
        'pregunta'  => '¿Qué pasa con mis datos?',
        'respuesta' => 'Antes de decidir cualquier destino, un técnico borra los datos del equipo siguiendo el estándar NIST SP 800-88 (limpiar, purgar o destruir). Formatear no basta, y puedes verlo en el Laboratorio forense. Queda un certificado con código y QR que te llega por correo y que cualquiera puede verificar en esta web, sin ver tus datos.',
    ],
    [
        'pregunta'  => '¿Qué equipos reciben?',
        'respuesta' => 'Computadores, notebooks, celulares, tablets, pantallas, equipos de audio, periféricos (teclados, mouse, cámaras) y cables o cargadores. Si tu equipo no calza en ninguna categoría, decláralo como "Otro".',
    ],
    [
        'pregunta'  => '¿Cómo gano puntos?',
        'respuesta' => 'Crea una cuenta como persona, declara tu equipo y elige "Ganar puntos". Cuando el técnico lo revisa, recibes en puntos el {parte_persona} % de lo que vale tal como lo entregaste, con un mínimo garantizado según su tipo. Si solo sirve para reciclar, sumas los puntos de reciclaje. Con tu primer equipo hay un bono de bienvenida.',
    ],
    [
        'pregunta'  => '¿En qué puedo canjear mis puntos?',
        'respuesta' => 'En recompensas de comercios aliados y de RenuevaTI, como una carga Bip!, un café, una entrada al cine, una gift card o un vale para un equipo reacondicionado. Cada punto vale siempre ${valor_punto}, canjees lo que canjees. La lista está en el inicio, en “Tu equipo en desuso vale puntos”.',
    ],
    [
        'pregunta'  => 'Soy empresa, ¿retiran en mi oficina?',
        'respuesta' => 'Sí. Si entregas {umbral_empresa} equipos o más, los retiramos en la dirección que registraste. Con menos equipos puedes llevarlos a cualquier punto de acopio. Las empresas siempre donan.',
    ],
    [
        'pregunta'  => '¿Cómo sé que el certificado es real?',
        'respuesta' => 'Cada certificado tiene un código único (empieza con RTI-C-) y un QR. Escribe el código en "Verificar certificado" o escanea el QR: verás la fecha, el equipo, el método de borrado y el técnico responsable.',
    ],
    [
        'pregunta'  => '¿Qué hacen con los equipos?',
        'respuesta' => 'Según su estado, se donan a escuelas, juntas de vecinos y otras organizaciones que los pidieron, se venden reacondicionados o se reciclan con un gestor autorizado, que recupera sus piezas y materiales. Lo que entregas como donación nunca se vende.',
    ],
    [
        'pregunta'  => '¿Tengo que quitar mi cuenta del celular?',
        'respuesta' => 'Sí, por favor. Cierra tu sesión de Google o iCloud y desactiva "Buscar mi dispositivo" antes de entregarlo. Un equipo con la cuenta bloqueada no se puede reutilizar y solo puede ir a reciclaje.',
    ],
    [
        'pregunta'  => '¿Qué es el pasaporte digital de un equipo?',
        'respuesta' => 'Cuando un equipo se dona o se vende, sale con una etiqueta QR. Quien lo recibe la escanea y ve su historia verificada: cuándo llegó, en qué estado, cómo se borraron sus datos y a qué destino fue, con firma digital y registro encadenado. Nunca muestra al dueño anterior. El código empieza con RTI-P-.',
    ],
    [
        'pregunta'  => '¿No basta con formatear el equipo?',
        'respuesta' => 'No. Formatear o eliminar solo rehace el índice del disco: las fotos y los documentos siguen ahí y cualquier programa los recupera en segundos. Puedes verlo con tus propias fotos en el Laboratorio forense, que trabaja dentro de tu navegador. Por eso ningún equipo avanza sin un borrado NIST SP 800-88 y su certificado.',
    ],
    [
        'pregunta'  => '¿Cómo pide equipos una escuela o una comunidad?',
        'respuesta' => 'En “Ayuda a la comunidad” toca “Pedir equipos”: cuenta qué necesita tu organización y para qué, sin crear una cuenta. Confirmas tu correo, revisamos el pedido y, si se aprueba, se publica para que la gente done equipos o puntos. Es gratis, y los equipos llegan con sus datos borrados y un acta.',
    ],
];
