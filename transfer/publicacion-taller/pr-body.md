<!-- claude-projects-attribution: {"github_login":"JAguilar4k"} -->
_Requested by **Julián** · [project thread](https://claude.ai/code/project/chan_01FnkfVhnsbC6r5FMpWsJsj8?thread=cmsg_01FnkfVhnsbC6r5FMpWsJsj8QQ5JYERxWKced9EUp2y2fF)_

## Resumen

Corrige el hallazgo "[Media] Una sola cuenta de cliente puede ocupar toda la agenda del taller" (#ISSUE_H01) de la auditoría cruzada de la Investigación 2. Un cliente puede tener como máximo **tres** citas activas por taller: pendientes, en revisión o confirmadas que todavía no terminaron. La cuarta solicitud responde 422 con un error en `fecha`. Las citas canceladas y las que ya terminaron no cuentan, y el límite no afecta a los demás clientes.

## Cambios

- `Reserva::MAX_ACTIVE_PER_CLIENT`, `Reserva::ACTIVE_STATES` (los mismos estados que ocupan la agenda en `EloquentAgendaSource`) y `Reserva::assertClientCanBook()`.
- `Repository::countActiveForClient()` y su implementación en `EloquentRepository`.
- `RequestReservation` cuenta dentro de la transacción, **después** de `lockWorkshop()`, para que dos solicitudes paralelas del mismo cliente no superen el límite.
- Prueba nueva `tests/Feature/Reservations/ReservaLimiteCitasActivasTest.php`.

## Prueba que falla antes y pasa después

El primer commit agrega solo la prueba:

```
⨯ it impide que un cliente ocupe la agenda con más citas activas que el límite
  Expected response status code [422] but received 201.
✓ it no cuenta las citas canceladas ni las que ya terminaron
```

Con el segundo commit las dos pasan. La suite completa pasa en local (1595 pasadas, 26 omitidas) y `pint --test` también. Larastan no se pudo ejecutar en nuestro entorno; lo cubre el check de CI.

## Decisión para el equipo

El número tres es una propuesta. Si el negocio necesita otro valor, basta cambiar la constante.

---
🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_01KA8iY4YMCwxGVDYzjSb8pF
