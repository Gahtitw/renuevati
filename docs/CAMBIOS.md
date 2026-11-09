# Registro de cambios y decisiones

Aquí se anota cada decisión técnica y cada cambio respecto del diseño original (`01_requisitos.md`,
wireframes y diagramas). La entrada más nueva va arriba.

Formato de cada entrada:

```
## AAAA-MM-DD · Título corto
- Qué cambió:
- Por qué:
- Afecta a: (RF, RNF, CU, pantallas, tablas)
- Decidido por: Juan / propuesto por Claude y aprobado por Juan
```

---

## 2026-11-09 · Cambio de stack: de Django a PHP + XAMPP
- Qué cambió: el backend pasa de Python/Django a PHP puro. El documento `09_compromisos_academicos.md`
  dice "Django" porque era el plan original; Juan decidió cambiarlo. Si el profesor lo pregunta, Juan
  deberá informarle del cambio.
- Por qué: Juan ya sabe PHP con XAMPP y quiere avanzar sin aprender Django al mismo tiempo. PHP puro con
  XAMPP es más directo para el plazo que tiene.
- Afecta a: sección 5 (stack), sección 6 (estructura), sección 9 (seguridad), sección 10 (pruebas) y
  sección 14 (comandos) de `CLAUDE.md`. El modelo de datos, los estados, las reglas de negocio y los
  wireframes no cambian.
- Decidido por: Juan.

## 2026-11-09 · Inicio de la programación
- Qué cambió: se acota el alcance a la prioridad 1 de `CLAUDE.md` (cuatro módulos).
- Por qué: es lo que Juan comprometió ante su profesor (ver `09_compromisos_academicos.md`).
- Afecta a: puntos, noticias, RecyclenBot, mapa, panel de impacto y tienda quedan fuera del semestre.
- Decidido por: Juan.
