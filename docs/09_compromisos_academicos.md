# Compromisos académicos del proyecto

Esto es lo que Juan comprometió ante su profesor en el Entregable Parte I (Avance 2). El prototipo tiene
que permitir cumplirlo y medirlo. Si algo de aquí cambia, Juan lo avisará y se actualiza este archivo.

## Problemática

En la Región Metropolitana, las personas, pymes y colegios que dan de baja computadores y celulares
enfrentan la pérdida de equipos que todavía sirven y la exposición de sus datos, principalmente porque no
existe un registro por unidad de cada equipo entregado ni una comprobación de que sus datos fueron borrados.

## Alcance y grado

- **Grado:** prototipo funcional, probado con datos, equipos propios y usuarios de prueba.
- **Dentro:** registro de cuentas y de equipos con sticker QR; recepción por lote y revisión contra
  equipos reportados; registro del borrado y certificado verificable; definición del destino de cada
  equipo (donar, vender o reciclar).
- **Fuera:** operación real (planta, camiones, personal, registro como gestor); tienda en línea con pagos e
  integración con Mercado Libre; el programa que borra los discos (se usa uno existente); puntos
  canjeables, panel de impacto, expansión a todo Chile y aplicación móvil.

## Objetivos

- **General:** desarrollar, antes del cierre de la asignatura en diciembre de 2026, un prototipo funcional
  de la plataforma web RenuevaTI que registre por unidad los equipos dados de baja, compruebe el borrado de
  sus datos y les asigne un destino.
- **Específico 1:** construir, a más tardar el **4 de diciembre de 2026**, los módulos de registro de
  equipos con QR, recepción por lote, borrado con certificado y definición de destino, aprobando al menos
  el **90 % de un plan de 30 casos de prueba** basado en los requerimientos funcionales.
- **Específico 2:** validar el prototipo con **al menos cinco usuarios de prueba** (personas del entorno de
  Juan y al menos una que trabaje en una pyme) **entre el 7 y el 11 de diciembre de 2026**, logrando que al
  menos el **80 %** declare un equipo y verifique un certificado sin ayuda, y que la facilidad de uso tenga
  un promedio de **4 o más** en una escala de 1 a 5.

## Resultados e indicadores

| Resultado | Indicador | Meta | Cómo se verifica |
|---|---|---|---|
| 1. Los equipos con disco se borran y certifican antes de recibir destino | (equipos con certificado antes del destino ÷ equipos con disco registrados) × 100 | 100 % | Consulta a la base de datos y casos de prueba que intentan saltarse el borrado |
| 2. Las funciones del prototipo responden a los requerimientos | (casos de prueba aprobados ÷ 30) × 100 | 90 % o más | Plan y registro de pruebas |
| 3. Los usuarios usan la plataforma sin ayuda | (usuarios que completan las dos tareas sin ayuda ÷ usuarios de prueba) × 100, y promedio de facilidad de uso | 80 % o más; promedio de 4 o más | Hoja de observación y pregunta final |

## Producto que se entrega

1. Prototipo de diseño (ya hecho): wireframes, requerimientos, diagramas BPMN y UML, modelo de datos.
2. Prototipo funcional con los cuatro módulos, hecho con Python (Django), HTML, CSS, JavaScript y MySQL.
3. Informe de pruebas con usuarios.

Se mostrará con una demostración en vivo de un equipo: se declara, se recibe por QR, se registra su
borrado, se verifica el certificado y se le asigna un destino. **El prototipo debe permitir hacer esa
demostración completa de punta a punta.**
