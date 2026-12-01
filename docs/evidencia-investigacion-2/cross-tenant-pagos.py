"""Ronda ampliada: acceso entre talleres en los endpoints de pago (IDOR).

Comprueba que una cuenta del taller A no pueda leer ni operar sobre un intento
de pago (pago), un movimiento o una devolución del taller B. Requiere la copia
LOCAL levantada y las variables AUDIT_PASS_* (ver cliente_http.py).

No contacta a ONVO ni a PayPal: la copia local tiene
ONVO_ALLOW_EXTERNAL_REQUESTS=false y PAYPAL_ALLOW_EXTERNAL_REQUESTS=false, por lo
que iniciar un pago crea el intento en la base pero nunca sale al proveedor.
"""
from cliente_http import req, show

PAGO_B, RES_B = 1, 1  # intento de pago y reserva del taller B (cliente-b, id 8)
intent = {"provider": "onvo", "mode": "advance", "idempotency_key": "audit-cross-001", "method": "checkout"}

print("== Control: el dueño del recurso (cliente B) sí accede a lo suyo ==")
show("B_cliente GET /reservas/1/saldo", req('GET', f'/reservas/{RES_B}/saldo', who='B_cliente'))
show("B_cliente POST /pagos/1/sincronizacion", req('POST', f'/pagos/{PAGO_B}/sincronizacion', {}, who='B_cliente'))

print("\n== Entre talleres: el taller A contra el pago 1 / reserva 1 del taller B ==")
for who in ('A_personal', 'A_cliente', 'A_dueno'):
    show(f"{who} GET /reservas/1/saldo", req('GET', f'/reservas/{RES_B}/saldo', who=who))
    show(f"{who} POST /reservas/1/pagos", req('POST', f'/reservas/{RES_B}/pagos', intent, who=who))
    show(f"{who} POST /pagos/1/sincronizacion", req('POST', f'/pagos/{PAGO_B}/sincronizacion', {}, who=who))
    show(f"{who} POST /pagos/1/captura", req('POST', f'/pagos/{PAGO_B}/captura', {}, who=who))
    show(f"{who} POST /pagos/1/conciliacion", req('POST', f'/pagos/{PAGO_B}/conciliacion', {"idempotency_key": "audit-valid-conc-01"}, who=who))
    show(f"{who} POST /movimientos/1/devoluciones", req('POST', f'/movimientos/{PAGO_B}/devoluciones', {"idempotency_key": "audit-ref-001", "monto": 1}, who=who))
    show(f"{who} POST /devoluciones/1/conciliacion", req('POST', f'/devoluciones/{PAGO_B}/conciliacion', {"idempotency_key": "audit-ref-conc-01"}, who=who))
    print()

print("== Directorio de usuarios e inspecciones entre talleres ==")
show("A_personal GET /auth/users/8 (usuario del taller B)", req('GET', '/auth/users/8', who='A_personal'))
show("A_personal POST /vehiculos/1/inspecciones (vehículo del taller B)",
     req('POST', '/vehiculos/1/inspecciones', {"fecha_inspeccion": "2026-11-20", "estado_general": "bueno"}, who='A_personal'))
