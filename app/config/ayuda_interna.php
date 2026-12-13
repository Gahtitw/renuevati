<?php
// -- Los textos de ayuda de cada pantalla de los trabajadores.
/**
 * Ayuda de las pantallas internas. Es la única fuente: la usan el recuadro
 * "¿Para qué sirve y cómo se usa?" de cada página y la guía de cada rol
 * (interno/ayuda.php). Si una pantalla cambia, se corrige aquí.
 *
 * Texto plano (se escapa al mostrarlo). Los valores entre llaves se reemplazan
 * por los parámetros vigentes: {umbral_empresa}, {ajuste_maximo}, {monto_alto_valor},
 * {plazo_empresas_h}, {parte_persona} y {valor_punto}.
 *
 * clave => [titulo, ruta, roles, para (para qué sirve, en una frase), hace (qué cambia en el sistema al usarla),
 *           pasos (cómo se usa), notas (lo que conviene saber)]
 */
return [
    // --- Operario --------------------------------------------------------------
    'op-recepcion' => [
        'titulo' => 'Recepción', 'ruta' => 'operario/recepcion.php', 'roles' => ['operario'],
        'para' => 'La puerta de entrada a la planta: aquí se confirma qué equipos llegaron en cada camión.',
        'hace' => 'Al leer un sticker y guardar, el equipo pasa de En traslado a Recibido con su serie y su peso, y su dueño lo ve en su cuenta. La serie se compara con la lista de equipos reportados. Al cerrar el lote, lo que no se leyó queda No recibido y se avisa a su dueño.',
        'pasos' => [
            'Cuando llega un camión, abre su lote en «Lotes en traslado». También puedes leer directamente cualquier sticker: su lote se abre solo.',
            'Lee el sticker de cada equipo con el lector de códigos, o escribe el código en «Código del sticker» y presiona «Leer».',
            'Anota la serie o IMEI que trae el equipo (si tiene; puedes leerla con una foto) y su peso, y presiona «Guardar: Recibido». Si el peso se sale de lo normal, el sistema te avisa al escribirlo.',
            'Cuando el camión esté vacío, marca la casilla de confirmación y presiona «Cerrar recepción del lote».',
        ],
        'notas' => [
            'Si un equipo llega sin sticker o con el sticker ilegible, usa «Llegó un equipo sin sticker».',
            'Al leer la serie con una foto, compara siempre con la etiqueta: los caracteres subrayados (como 0 y O) se confunden. El sistema te dice si el IMEI es válido, si calza con la declarada o si se parece a la de un equipo reportado.',
            'Si algo no calza (viene abierto, con datos ajenos a la vista o no es lo declarado), usa «Recibir y retener».',
            'Si la serie coincide con un equipo reportado, el sistema lo retiene solo y avisa al supervisor.',
            'Cerrar el lote no se puede deshacer.',
        ],
    ],
    'op-sin-sticker' => [
        'titulo' => 'Llegó sin sticker', 'ruta' => 'operario/sin-sticker.php', 'roles' => ['operario'],
        'para' => 'Registra un equipo que bajó del camión sin sticker o con uno ilegible, para que no pierda su rastro.',
        'hace' => 'Si la serie calza con un equipo declarado, lo une a su dueño; si no, queda como donación anónima. Queda Recibido y, si hace falta, genera un sticker interno (RTI-IN-) para pegarle.',
        'pasos' => [
            'Elige la categoría y anota la marca, el modelo y la serie si se ven en el equipo. Con «Leer con una foto» el sistema lee la serie o el IMEI de la etiqueta.',
            'Pésalo y, si puedes, toma una foto.',
            'Si el equipo trae pegado un sticker que nunca se vinculó, escribe su código. Si no, deja ese campo vacío.',
            'Presiona «Guardar y generar sticker». Si el sistema genera un sticker interno (RTI-IN-), imprímelo y pégalo en el equipo.',
        ],
        'notas' => [
            'Al tomar la foto, la IA reconoce el equipo y, si está segura, marca la categoría. Si ya elegiste otra, te avisa. Revisa siempre lo que marcó: la decisión es tuya.',
        ],
    ],
    'op-pendientes' => [
        'titulo' => 'Pendientes de clasificar', 'ruta' => 'operario/pendientes.php', 'roles' => ['operario'],
        'para' => 'Muestra los equipos ya recibidos que esperan que alguien confirme qué son.',
        'hace' => 'Es solo una lista: no cambia nada. Desde aquí abres cada equipo para clasificarlo.',
        'pasos' => [
            'Toma de la bandeja el primer equipo de la lista: es el que lleva más tiempo esperando.',
            'Presiona «Clasificar» en su fila y confirma qué tipo de equipo es.',
        ],
        'notas' => [
            'Computadores y celulares pasan al técnico para borrar sus datos. Lo demás (pantallas, audio, periféricos, cables) va directo a definir su destino.',
        ],
    ],
    'op-clasificar' => [
        'titulo' => 'Verificar y clasificar un equipo', 'ruta' => '', 'roles' => ['operario'],
        'para' => 'Confirma que el equipo es lo que declaró su dueño, antes de que entre al taller.',
        'hace' => 'Al confirmar o corregir, el equipo pasa a Por diagnosticar si guarda datos (computadores y celulares) o a Por definir destino si no. La categoría que queda es la que vale para los puntos.',
        'pasos' => [
            'Mira el equipo y compáralo con lo que declaró el dueño (aparece arriba, y su opción viene marcada como «declarado»).',
            'Si calza, presiona «Sí, es …: confirmar». Si al verlo es otra cosa, elige la categoría correcta y presiona «Corregir a …».',
        ],
        'notas' => [
            'La corrección queda registrada con tu usuario y la ven el técnico y el dueño.',
            'Si el equipo tiene foto, la IA la revisa y dice qué ve en «Fotos». Si no calza con lo declarado, te avisa y marca con «IA» la categoría que ve. Es una ayuda: confírmalo tú mirando el equipo.',
            'Si el equipo no corresponde a lo declarado o te parece sospechoso, usa «Retener equipo» en vez de clasificarlo.',
        ],
    ],
    'op-retener' => [
        'titulo' => 'Retener un equipo', 'ruta' => '', 'roles' => ['operario', 'tecnico'],
        'para' => 'Aparta un equipo sospechoso para que un supervisor lo revise antes de seguir.',
        'hace' => 'El equipo queda Retenido: no se clasifica, no se abre ni se borra. Se avisa al supervisor y su dueño solo ve «En revisión».',
        'pasos' => [
            'Escribe el motivo en una frase concreta: qué viste.',
            'Aparta el equipo y anota el estante o la caja donde queda.',
            'Presiona «Retener equipo». Se avisa al supervisor, que decide qué pasa con él.',
        ],
        'notas' => [
            'Nunca le digas al dueño que su equipo está retenido ni por qué: él solo ve «En revisión». Si pregunta, deriva la consulta al supervisor.',
        ],
    ],
    'op-retenido' => [
        'titulo' => 'Equipo retenido', 'ruta' => '', 'roles' => ['operario'],
        'para' => 'Anota dónde quedó guardado un equipo que el sistema retuvo, por ejemplo porque su serie está reportada.',
        'hace' => 'Guarda la ubicación para que el supervisor lo encuentre. El equipo sigue Retenido hasta que él decida.',
        'pasos' => [
            'Aparta el equipo: mientras esté retenido no se clasifica, no se abre ni se borra.',
            'Anota el estante o la caja donde queda y presiona «Guardar y volver a leer».',
            'El supervisor decide si se entrega a la policía o si se libera.',
        ],
        'notas' => [
            'Nunca le digas al dueño que su equipo está retenido ni por qué: él solo ve «En revisión».',
        ],
    ],

    // --- Técnico ---------------------------------------------------------------
    'tec-cola' => [
        'titulo' => 'Cola de trabajo', 'ruta' => 'tecnico/cola.php', 'roles' => ['tecnico'],
        'para' => 'La lista de trabajo de todos los técnicos: qué equipos esperan y qué paso le toca a cada uno.',
        'hace' => 'Ordena los equipos por tiempo de espera. No cambia nada: cada paso se hace en la ficha del equipo.',
        'pasos' => [
            'Usa los filtros para ver los equipos de un paso, por ejemplo «Diagnosticar».',
            'Abre el primero de la lista: es el que lleva más tiempo esperando.',
            'En su ficha haz el paso que corresponde y vuelve a la cola.',
        ],
        'notas' => [
            'La cola es compartida. Si otro técnico toma el mismo equipo al mismo tiempo, el sistema avisa y no se pisa el trabajo.',
            '«Esperando aprobación» solo se mira: lo resuelve un supervisor.',
        ],
    ],
    'tec-ficha' => [
        'titulo' => 'Ficha del equipo', 'ruta' => '', 'roles' => ['tecnico'],
        'para' => 'Aquí se trabaja cada equipo en el taller: se revisa, se borran sus datos y se decide su destino y los puntos de su dueño.',
        'hace' => 'Cada paso cambia el estado del equipo y su dueño lo ve en su cuenta. El borrado emite el certificado firmado; el destino suma los puntos al dueño (o pide aprobación); la salida firma el pasaporte digital y deja el equipo Finalizado.',
        'pasos' => [
            'Diagnóstico: ejecuta el script de diagnóstico en el equipo y elige el archivo que deja en el Escritorio (los campos se llenan solos), o completa los datos a mano. Indica el estado del equipo y si tiene un disco o memoria con datos.',
            'Borrado: elige el método (Limpiar, Purgar o Destruir), la técnica, la herramienta y el resultado. Con «Completo» se emite el certificado y se avisa al dueño.',
            'Destino: confirma el destino recomendado o elige otro. Si el equipo da puntos, escribe a cuánto se vendería y lo que cuesta repararlo: los puntos salen solos y ves la cuenta de RenuevaTI mientras escribes.',
            'Ajusta los puntos solo si hay un motivo.',
            'Si se dona, el sistema propone a qué pedido de la comunidad va y muestra el cálculo. Puedes elegir otro, pero tienes que escribir por qué.',
            'Si se dona o se vende, imprime la etiqueta de su pasaporte digital y pégala en el equipo antes de que salga.',
            'Cuando salga del local, marca su salida. Lo que va a un pedido sale con un acta, desde «Entregas a la comunidad». El pasaporte se firma en ese momento.',
        ],
        'notas' => [
            'El pasaporte digital es la historia verificada que ve quien recibe el equipo al escanear el QR. Nunca muestra al dueño anterior.',
            'Si un borrado falla, el equipo sigue Por borrar y solo se permite Destruir.',
            'Una donación nunca se vende. Con la cuenta bloqueada o el disco destruido, el único destino es Reciclar.',
            'Los puntos son el {parte_persona} % de lo que vale el equipo tal como llegó, con un mínimo. Da lo mismo si se vende o se dona: su dueño recibe igual.',
            'Si no tiene valor de venta, su estado es «Solo reciclaje». Con la cuenta bloqueada se pagan los puntos de reciclaje.',
            'Un ajuste de puntos sobre ±{ajuste_maximo} %, un precio sobre ${monto_alto_valor} o un destino con el que RenuevaTI pierde lo aprueba un supervisor antes de seguir.',
            'Si al abrir el equipo algo te parece sospechoso, usa «Retener equipo» en el diagnóstico.',
        ],
    ],

    'tec-entregas' => [
        'titulo' => 'Entregas a la comunidad', 'ruta' => 'tecnico/entregas.php', 'roles' => ['tecnico'],
        'para' => 'Lleva a las escuelas y organizaciones los equipos donados que pidieron.',
        'hace' => '«Repartir» asigna cada equipo a un pedido con las reglas del reparto. «Entregar» saca los equipos del local (quedan Finalizados), firma sus pasaportes, emite un acta firmada y avisa a la organización y a quienes donaron.',
        'pasos' => [
            'En «Por repartir» mira a qué pedido iría cada equipo y por qué. Abre uno para ver la división. Presiona «Repartir».',
            'En «Listos para entregar» imprime las etiquetas de los pasaportes, pégalas y marca los equipos que salen.',
            'Presiona «Entregar y emitir el acta». Imprime el acta: la firman quien entrega y quien recibe.',
        ],
        'notas' => [
            'El reparto respeta lo que eligió quien donó. Si no eligió, va primero quien aún no recibe ninguno y después donde más personas comparten cada equipo: personas ÷ (equipos que ya tiene + 1).',
            'El acta se firma digitalmente y queda anclada en el registro. La organización confirma con su código que los equipos llegaron.',
        ],
    ],

    'adm-comunidad' => [
        'titulo' => 'Ayuda a la comunidad', 'ruta' => 'admin/comunidad.php', 'roles' => ['administrador'],
        'para' => 'Revisa los pedidos de escuelas y organizaciones antes de publicarlos, y sigue cómo avanzan.',
        'hace' => 'Publicar deja el pedido a la vista en «Comunidad», para que la gente done, y avisa a la organización; no publicar le envía el motivo. Cerrar un pedido deja sus equipos en preparación y sus puntos para otros pedidos.',
        'pasos' => [
            'En «Por revisar» comprueba fuera del sistema que la organización exista y que el RUT sea suyo.',
            'Ajusta las cantidades si hace falta, quita del texto lo que no deba ser público y presiona «Publicar el pedido». Si no corresponde, usa «No publicar» y explica por qué.',
            'En «Abiertos» ves cómo avanza cada uno. Si la organización perdió su código, usa «Reenviar enlace».',
        ],
        'notas' => [
            'El plazo de respuesta es de {plazo_empresas_h} horas. Solo llegan aquí los pedidos que confirmaron su correo.',
            'Tú no ves el código de seguimiento: solo lo recibe la organización, porque con él confirma que los equipos llegaron.',
        ],
    ],

    'adm-gemelo' => [
        'titulo' => 'Gemelo digital de los retiros', 'ruta' => 'admin/gemelo.php', 'roles' => ['administrador'],
        'para' => 'Prueba otra regla de retiros antes de aplicarla: cuándo pasar a buscar cada tacho.',
        'hace' => 'Simula 300 futuros con el ritmo real de llenado de los puntos y compara kilómetros, salidas del camión y riesgo de que un tacho se llene. No cambia ningún retiro.',
        'pasos' => [
            'Mueve los controles de «Tu regla» y mira en «Qué cambia» los kilómetros, las salidas y el riesgo de que un tacho se llene, comparados con la regla de hoy.',
            'Presiona «Buscar la mejor regla»: el sistema prueba cientos de combinaciones y propone la que recorre menos sin pasar el riesgo que aceptas.',
            'Presiona «Reproducir» para ver en el mapa un futuro típico, día a día.',
        ],
        'notas' => [
            'Si una regla te convence, cambia el nivel de retiro en Puntos y canjes, pestaña Valores.',
            'Con «¿Y si…?» puedes probar una campaña en que llegan más equipos.',
        ],
    ],

    'llaves' => [
        'titulo' => 'Mis llaves de acceso', 'ruta' => 'interno/llaves.php', 'roles' => ['operario', 'tecnico', 'supervisor', 'administrador'],
        'para' => 'Te deja entrar a la zona interna con la huella, el rostro o el PIN de tu dispositivo, sin contraseña ni código.',
        'hace' => 'Guarda solo una clave pública de tu dispositivo: tu huella nunca sale de él. Una llave eliminada deja de servir al instante.',
        'pasos' => [
            'Presiona «Agregar una llave de acceso» y sigue lo que pide tu dispositivo: la huella, el rostro o el PIN.',
            'La próxima vez, en el ingreso interno presiona «Ingresar con huella, rostro o PIN»: entras sin contraseña ni código.',
        ],
        'notas' => [
            'Si tu computador no tiene Windows Hello, crea un PIN en Configuración, Cuentas, Opciones de inicio de sesión, o usa tu celular con el código que aparece.',
            'Si pierdes el dispositivo, elimina su llave aquí.',
        ],
    ],

    // --- Supervisor --------------------------------------------------------------
    'sup-alertas' => [
        'titulo' => 'Alertas inteligentes', 'ruta' => 'supervisor/alertas.php', 'roles' => ['supervisor', 'administrador'],
        'para' => 'Revisa lo que se sale de lo normal: pesos raros, borrados demasiado rápidos, series repetidas o ajustes de puntos grandes.',
        'hace' => 'El sistema aprende lo normal con los equipos que ya pasaron y explica por qué avisa. Tu respuesta queda en el registro y le enseña: lo que marcas como normal deja de parecerle raro. Nada se bloquea solo.',
        'pasos' => [
            'Lee por qué el sistema cree que algo se sale de lo normal y abre el equipo o la cuenta para comprobarlo.',
            'Si tiene una explicación, presiona «Es normal»: el sistema aprende que eso puede pasar. Si es un problema, presiona «Confirmar alerta» y toma la medida que corresponda (por ejemplo, retener el equipo o hablar con el técnico).',
            'Puedes dejar una nota de lo que revisaste. La decisión queda en el registro de actividad.',
        ],
        'notas' => [
            'La rareza va de 0 a 99: 75 o más es alta (menos de 1 caso en 1.000).',
            'Las alertas se quitan solas si el dato se corrige. No puedes revisar una alerta sobre algo que hiciste tú.',
        ],
    ],
    'sup-aprobaciones' => [
        'titulo' => 'Aprobaciones', 'ruta' => 'supervisor/aprobaciones.php', 'roles' => ['supervisor'],
        'para' => 'Revisa las decisiones del técnico que pueden costarle a la empresa o a la persona: un ajuste grande de puntos, un precio muy alto o un destino con pérdida.',
        'hace' => 'Aprobar deja el equipo Con destino y suma los puntos a su dueño. Rechazar lo devuelve a Por definir destino con tu comentario, para que el técnico corrija.',
        'pasos' => [
            'Revisa qué pide el técnico (un ajuste de puntos, un precio alto o un destino con el que RenuevaTI pierde) y la cuenta que resulta.',
            'Si necesitas más contexto, abre el equipo: ves su diagnóstico y su historial.',
            'Aprueba, o rechaza escribiendo un comentario: el técnico lo ve en la ficha y corrige la propuesta.',
        ],
        'notas' => [
            'No puedes responder una solicitud que pediste tú: tiene que hacerlo otro supervisor.',
        ],
    ],
    'sup-retenidos' => [
        'titulo' => 'Equipos retenidos', 'ruta' => 'supervisor/retenidos.php', 'roles' => ['supervisor'],
        'para' => 'Resuelve los equipos retenidos: por coincidir con un reporte o porque alguien vio algo raro.',
        'hace' => 'Entregar a la policía cierra el caso: el dueño ve «Proceso cerrado». Liberar devuelve el equipo a Recibido para que siga su recorrido. Al dueño se le avisa que la revisión terminó, sin el motivo.',
        'pasos' => [
            'Elige un caso en «Por resolver». A la derecha ves quién entregó el equipo, su serie, el reporte o el motivo y dónde está guardado.',
            'Decide: entregarlo a Carabineros o a la PDI (con el N° de parte), o liberarlo explicando por qué.',
            'Presiona «Guardar decisión».',
        ],
        'notas' => [
            'Entregar a la policía es definitivo.',
            'Un equipo liberado no se vuelve a retener por el mismo reporte.',
        ],
    ],

    // --- Supervisor y administrador ----------------------------------------------
    'registro' => [
        'titulo' => 'Registro de actividad', 'ruta' => 'admin/registro.php', 'roles' => ['supervisor', 'administrador'],
        'para' => 'La prueba de quién hizo qué y cuándo en el sistema.',
        'hace' => 'Guarda cada movimiento encadenado con el anterior (SHA-256). Nadie puede editarlo ni borrarlo: si alguien lo cambiara en la base, el aviso de arriba se pondría en rojo e indicaría cuál.',
        'pasos' => [
            'Filtra por persona, acción o fechas y presiona «Filtrar».',
            'Para guardar o analizar los resultados, usa «Exportar CSV».',
        ],
        'notas' => [
            'Con «Pruébalo» simulas que alguien cambia un movimiento y ves cómo se detecta, sin tocar nada.',
            'El sello de cada fila (#número · código) se calcula con sus datos y con el sello del anterior.',
        ],
    ],

    // --- Administrador -----------------------------------------------------------
    'adm-panel' => [
        'titulo' => 'Panel', 'ruta' => 'admin/panel.php', 'roles' => ['administrador'],
        'para' => 'Muestra de un vistazo cuánto se ha recibido, borrado y donado, y qué trabajo te espera.',
        'hace' => 'Calcula las cifras en vivo (son las mismas de la portada) y muestra cada movimiento y cada lectura de un sensor apenas ocurren, sin recargar. No cambia nada.',
        'pasos' => [
            'Revisa el aviso de trabajo pendiente: empresas por aprobar, pedidos de la comunidad por revisar y retiros por programar.',
            'Mira «Ahora mismo»: cada movimiento del sistema y cada lectura de un sensor aparecen ahí solos, sin recargar la página.',
            'Elige un mes en «Periodo» para ver sus cifras, o «Todo el tiempo».',
        ],
        'notas' => [
            'Si «Ahora mismo» dice «Desconectado», tu sesión venció por inactividad: recarga la página e ingresa de nuevo.',
        ],
    ],
    'adm-trabajadores' => [
        'titulo' => 'Trabajadores', 'ruta' => 'admin/trabajadores.php', 'roles' => ['administrador'],
        'para' => 'Administra quién trabaja en la planta y qué puede hacer cada uno.',
        'hace' => 'Crear a alguien le envía un correo para fijar su contraseña. Su rol decide qué menú y qué pantallas ve. Desactivarlo le quita el acceso y sus llaves, sin borrar su historial del registro.',
        'pasos' => [
            'Para sumar a alguien, completa «Nuevo trabajador» con su nombre, su correo de trabajo y su rol.',
            'Le llega un correo para fijar su contraseña. El enlace vence en 24 horas; si vence, usa «Reenviar enlace».',
            'Para cambiar el rol o desactivar a alguien, usa los botones de su fila.',
        ],
        'notas' => [
            'Siempre debe quedar al menos un administrador activo.',
        ],
    ],
    'adm-empresas' => [
        'titulo' => 'Empresas', 'ruta' => 'admin/empresas.php', 'roles' => ['administrador'],
        'para' => 'Verifica que una empresa nueva sea real antes de que pueda declarar equipos.',
        'hace' => 'Aprobarla le permite declarar equipos y pedir retiros, y se le avisa por correo. Rechazarla le envía el motivo.',
        'pasos' => [
            'Revisa el RUT y la razón social fuera del sistema, por ejemplo en el sitio del SII.',
            'Aprueba la empresa, o recházala escribiendo el motivo: se le envía por correo.',
        ],
        'notas' => [
            'El plazo de respuesta es de {plazo_empresas_h} horas. Mientras está pendiente, la empresa no puede declarar equipos.',
        ],
    ],
    'adm-configuracion' => [
        'titulo' => 'Valores y recompensas', 'ruta' => 'admin/configuracion.php', 'roles' => ['administrador'],
        'para' => 'Fija los valores con que trabaja el sistema y lo que se puede canjear con los puntos.',
        'hace' => 'La tabla de puntos es el mínimo que recibe cada equipo; los parámetros son los umbrales y plazos del negocio; las recompensas, el catálogo del canje. Cada cambio queda en el registro y se ve de inmediato en el sitio.',
        'pasos' => [
            'Tabla de puntos: es el mínimo garantizado de cada categoría y los puntos de lo que solo se recicla. Cámbialos y presiona «Guardar tabla de puntos».',
            'Parámetros: ajusta los valores del negocio (equipos para retiro en empresa, nivel de alerta de los puntos, ajuste máximo, monto de alto valor) y guarda.',
            'En la pestaña «Recompensas» creas o editas lo que se puede canjear. Escribe lo que le cuesta a RenuevaTI: los puntos se calculan solos.',
        ],
        'notas' => [
            'Los cambios valen desde ahora y se ven de inmediato en la portada. No cambian los puntos ya entregados, y a quien ya declaró su equipo se le respeta lo que se le ofreció.',
            'La parte de la persona, los costos y la cuenta completa están en la pestaña «Economía».',
        ],
    ],
    'adm-economia' => [
        'titulo' => 'Economía de los puntos', 'ruta' => 'admin/economia.php', 'roles' => ['administrador'],
        'para' => 'Comprueba que los puntos sean justos para las personas y que RenuevaTI no pierda.',
        'hace' => 'Calcula con los equipos reales cuánto entró, cuánto recibieron las personas y cuánto le quedó a la empresa. El simulador no cambia nada; los «Supuestos» sí cambian la cuenta desde ahora.',
        'pasos' => [
            'En «Cómo va» mira cómo se reparte lo que entra: costos, IVA, lo que reciben las personas y lo que le queda a RenuevaTI.',
            'En «¿Y si la parte de la persona fuera otra?» mueve el control: se recalculan los equipos reales y ves hasta dónde aguanta la empresa.',
            'Revisa que cada recompensa diga «Justa» y que cada caso deje algo.',
            'Corrige los supuestos con los costos reales de la empresa y guarda.',
        ],
        'notas' => [
            '1 punto vale siempre ${valor_punto}, en cualquier recompensa.',
            'Para aplicar otra parte de la persona, cámbiala en «Supuestos».',
            'Los equipos que se donan no entran en esta cuenta: no dan puntos.',
        ],
    ],
    'adm-canjes' => [
        'titulo' => 'Canjes', 'ruta' => 'admin/canjes.php', 'roles' => ['administrador'],
        'para' => 'Confirma los canjes de puntos cuando un comercio entrega una recompensa.',
        'hace' => 'Marcar un código como usado impide que se use otra vez. Anularlo devuelve los puntos a la persona y le avisa.',
        'pasos' => [
            'Cuando un comercio te pida confirmar un canje, escribe el código (RTI-K-…) y presiona «Revisar».',
            'Si dice «Por usar», presiona «Marcar como usado»: desde ahí el código ya no sirve.',
            'Si la recompensa no se pudo entregar, anula el canje con su motivo: los puntos vuelven a la persona y se le avisa.',
        ],
        'notas' => [
            'Un código sirve una sola vez: si ya se usó, aquí aparece cuándo y quién lo marcó.',
        ],
    ],
    'adm-logistica' => [
        'titulo' => 'Acopio y retiros', 'ruta' => 'admin/logistica.php', 'roles' => ['administrador'],
        'para' => 'Organiza cuándo pasa el camión por los puntos de acopio y por las empresas, y repone los stickers.',
        'hace' => 'Programar fija la fecha (a una empresa se le avisa). Confirmar el retiro crea el lote: los equipos pasan a En traslado y aparecen en Recepción. Con las lecturas de los sensores estima cuándo se llenará cada punto y arma la ruta más corta.',
        'pasos' => [
            'En «Puntos», cuando uno aparece «Requiere retiro», elige la fecha en su fila y presiona «Programar». O usa la pestaña «Ruta»: arma el recorrido más corto del camión y lo programa completo con un botón.',
            'El día que pasa el camión, presiona «Confirmar retiro» en la pestaña «Retiros». Los equipos pasan a En traslado y el operario los ve en Recepción.',
            'Las solicitudes de empresas también se programan en «Retiros». Al programarlas se asigna un sticker a cada equipo: imprime las etiquetas y llévalas en el camión.',
            'Para reponer la cinta de un punto, genera un lote en la pestaña «Stickers» e imprime su PDF.',
        ],
        'notas' => [
            'Un retiro solo se confirma desde su fecha programada. Si el camión no pudo pasar, usa «Cambiar fecha»: a la empresa le llega un correo con el nuevo día.',
            'Al confirmar el retiro de un punto se llevan todos los equipos que están en él.',
            'Bajo cada nivel se ve cuándo se estima que el punto llegará al nivel de retiro, según el ritmo con que se ha llenado. Para conectar un sensor, entra al punto y usa «Sensor de llenado».',
            'La ruta incluye los puntos que ya requieren retiro y los que se llenarán en los próximos 2 días. Sale de la planta y vuelve a ella.',
            'Las empresas piden retiro desde {umbral_empresa} equipos; con menos, usan los puntos de acopio.',
        ],
    ],
    'adm-reportados' => [
        'titulo' => 'Equipos reportados', 'ruta' => 'admin/reportados.php', 'roles' => ['administrador'],
        'para' => 'Lleva la lista de equipos con denuncia por robo o pérdida, para no reacondicionarlos.',
        'hace' => 'Cada serie se compara con los equipos que llegan y con los que ya están en la planta: si coincide, el equipo queda Retenido y se avisa al supervisor. El dueño nunca sabe que coincidió.',
        'pasos' => [
            'Agrega la serie o IMEI del equipo reportado, con su origen y el N° de denuncia.',
            'Si el equipo ya está en la planta, queda retenido al instante. Si llega después, se retiene al recibirlo o al diagnosticarlo.',
            'Cierra el reporte cuando ya no esté vigente.',
        ],
        'notas' => [
            'Al dueño solo le aparece «En revisión».',
        ],
    ],
    'adm-noticias' => [
        'titulo' => 'Noticias', 'ruta' => 'admin/noticias.php', 'roles' => ['administrador'],
        'para' => 'Cuenta en el sitio las donaciones que llegaron, los puntos nuevos y cómo trabajamos.',
        'hace' => 'Una noticia publicada aparece en la portada y en «Noticias»; un borrador solo lo ve el administrador.',
        'pasos' => [
            'Presiona «Nueva noticia».',
            'Escribe el título, el resumen y el texto, y sube una foto (JPG, PNG o WebP, de al menos 300 × 200 píxeles).',
            'Marca «Publicada» para que aparezca en la portada, o déjala sin marcar para guardarla como borrador. Presiona «Guardar».',
        ],
        'notas' => [],
    ],
];
