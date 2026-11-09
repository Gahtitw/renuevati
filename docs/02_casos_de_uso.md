# RenuevaTI · Casos de uso definitivos (MVP)

Fuente: wireframes MVP v2 y diagrama de actividades definitivo. La columna "Pasos" indica los pasos del diagrama de actividades que cubre cada caso de uso.

## Actores

| Actor | Tipo | Descripción |
|---|---|---|
| Visitante | Externo, sin sesión | Ve la parte pública |
| Usuario registrado | Externo (abstracto) | Generaliza a Persona y Empresa |
| Persona | Externo | Dona o gana puntos con cada equipo |
| Empresa | Externo | Siempre dona; la aprueba el administrador; con 20 o más equipos pide retiro |
| Personal interno | Interno (abstracto) | Generaliza a Operario, Técnico, Supervisor y Administrador |
| Operario | Interno | Recibe lotes, registra lo que llega sin sticker, retiene y clasifica |
| Técnico | Interno | Diagnostica, registra el borrado, define destino y marca la salida |
| Supervisor | Interno | Resuelve retenidos y aprueba excepciones |
| Administrador | Interno | Configura y administra el sistema |
| Reloj del sistema | Actor de tiempo | Ejecuta la tarea diaria de las 06:00 |

## Lista

| CU | Nombre | Actor | Páginas | Relación | Pasos |
|---|---|---|---|---|---|
| CU-01 | Consultar puntos de acopio | Visitante | P01 | — | — |
| CU-02 | Verificar certificado | Visitante | P02 | — | — |
| CU-03 | Leer noticias | Visitante | P07 | — | — |
| CU-04 | Consultar preguntas frecuentes (RecyclenBot) | Visitante | P01, P07 | — | — |
| CU-05 | Crear cuenta como persona o empresa | Visitante | P04 | incluye CU-06 | 1.2–1.4 |
| CU-06 | Confirmar correo | Visitante | Enlace por correo | incluido por CU-05 | 1.5 |
| CU-07 | Iniciar sesión | Usuario registrado | P03 | — | 1.9–1.10 |
| CU-08 | Recuperar contraseña | Usuario registrado | P05 | extiende CU-07 | — |
| CU-09 | Declarar equipos | Usuario registrado | U02a, U02ae | — | 2.1–2.2 |
| CU-10 | Cargar planilla CSV | Empresa | U02ae | extiende CU-09 | 2.1 |
| CU-11 | Solicitar retiro en la empresa | Empresa | U02ae | extiende CU-09 (20 o más equipos) | 3.4 |
| CU-12 | Vincular sticker | Usuario registrado | U02b, U02c | — | 2.3–2.5 |
| CU-13 | Eliminar equipo declarado sin sticker | Usuario registrado | U03 | — | — |
| CU-14 | Seguir mis entregas | Usuario registrado | U01, U03, U04 | — | 6.9 |
| CU-15 | Descargar certificado | Usuario registrado | U04 | extiende CU-14 | 6.9 |
| CU-16 | Consultar mis puntos | Persona | U05 | — | 6.9 |
| CU-17 | Gestionar mi cuenta | Usuario registrado | U06 | — | — |
| CU-18 | Descargar sello de empresa | Empresa | U01e | — | — |
| CU-19 | Ingresar con verificación en dos pasos | Personal interno | P06a, P06b | — | — |
| CU-20 | Recibir lote: escanear stickers | Operario | O01a | incluye CU-24 | 4.1, 4.4, 4.9 |
| CU-21 | Registrar equipo sin sticker | Operario | O01d | incluye CU-24 | 4.5–4.8 |
| CU-22 | Cerrar recepción del lote | Operario | O01a | — | 4.2–4.3 |
| CU-23 | Clasificar equipo | Operario | O01b, O02 | — | 4.16 |
| CU-24 | Comparar serie con equipos reportados | Sistema (incluido) | — | incluido por CU-20, CU-21, CU-26 | 4.9, 5.3 |
| CU-25 | Retener equipo | Operario, Técnico | O01c, TE02a | extiende CU-20 y CU-26 | 4.10 |
| CU-26 | Diagnosticar equipo | Técnico | TE01, TE02a | incluye CU-24 | 5.1–5.3 |
| CU-27 | Registrar borrado y emitir certificado | Técnico | TE02b | — | 5.4–5.6 |
| CU-28 | Definir destino y puntos | Técnico | TE02c, TE02d | — | 6.1–6.3, 6.6 |
| CU-29 | Solicitar aprobación | Técnico | TE02e | extiende CU-28 (ajuste > ±20 % o alto valor) | 6.4 |
| CU-30 | Marcar salida del equipo | Técnico | TE02c | — | 6.7–6.8 |
| CU-31 | Aprobar o rechazar solicitudes | Supervisor | S01 | — | 6.5 |
| CU-32 | Resolver equipo retenido | Supervisor | S02 | — | 4.11–4.15 |
| CU-33 | Consultar registro de actividad | Supervisor, Administrador | S03, A06 | — | — |
| CU-34 | Ver panel de impacto | Administrador | A01 | — | — |
| CU-35 | Gestionar trabajadores | Administrador | A02 | — | — |
| CU-36 | Aprobar o rechazar empresas | Administrador | A07 | — | 1.6–1.8 |
| CU-37 | Configurar tabla de puntos y parámetros | Administrador | A03 | — | — |
| CU-38 | Gestionar puntos de acopio y stickers | Administrador | A04 | — | 3.1 |
| CU-39 | Programar y confirmar retiros | Administrador | A04 | — | 3.3, 3.5–3.8 |
| CU-40 | Gestionar equipos reportados | Administrador | A05 | — | — |
| CU-41 | Publicar noticias | Administrador | A08 | — | — |
| CU-42 | Marcar puntos para retiro | Reloj del sistema | A04 | — | 3.2 |
