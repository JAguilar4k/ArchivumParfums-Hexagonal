"""Matriz de aislamiento: cada rol del taller A (id 1) contra los recursos del taller B (id 2).

Recursos del taller B creados con su propio personal y cliente antes de correr la matriz:
reserva 1, trabajo 2 (creado desde la reserva 1), vehículo 1, inspección 1, servicio 1,
especialidad 1, mecánico (colaborador) 2 y la cuenta de cliente 8.
Uso: python3 matriz-entre-talleres.py [id_del_trabajo_de_B]
Se espera 403, 404 o 422 en todas las filas: un 2xx sería un acceso entre talleres.
"""
import json
import sys

from cliente_http import req

trabajo = int(sys.argv[1]) if len(sys.argv) > 1 else 2
reads=[('GET',f'/talleres/2'),('GET','/talleres/2/capacidad-fisica'),('GET','/talleres/2/cierres-excepcionales'),('GET','/talleres/2/horarios'),
('GET','/talleres/2/disponibilidad?fecha=2026-12-03'),('GET','/talleres/2/horarios-disponibles?servicio_id=1&fecha=2026-12-03'),
('GET','/reservas/1'),('GET','/reservas/1/saldo'),(f'GET',f'/trabajos/{trabajo}'),('GET','/vehiculos/1'),('GET','/mecanicos/2/horarios'),('GET','/auth/users/8')]
writes=[('PUT','/talleres/2/capacidad-fisica',{'capacidad_fisica':9}),('PUT','/talleres/2/cierres-excepcionales',{'fecha':'2026-12-31','motivo':'X'}),
('PUT','/talleres/2/horarios',{'dia_semana':3,'cerrado':True}),('POST','/talleres/2/horas-extraordinarias',{'fecha':'2026-12-05','hora_inicio':'18:00','hora_fin':'19:00'}),
('PATCH','/reservas/1',{'fecha':'2026-12-04','hora':'09:00'}),('PATCH','/reservas/1/cancelar',{'motivo':'x'}),
('PATCH','/servicios/1',{'precio':1}),('PATCH','/servicios/1/desactivar',{}),('PATCH','/colaboradores/2',{'nombre':'X'}),('PUT','/colaboradores/2/especialidades',{'especialidades':[1]}),
('PUT','/mecanicos/2/horarios',{'dia_semana':2,'descanso':True}),('POST','/vehiculos/1/inspecciones',{'fecha_inspeccion':'2026-11-29','estado_general':'malo'}),
(f'PATCH',f'/trabajos/{trabajo}/iniciar',{}),(f'POST',f'/trabajos/{trabajo}/observaciones',{'observacion':'x','descripcion':'x'}),(f'PATCH',f'/trabajos/{trabajo}/mecanico',{'mecanico_id':1}),
('POST','/reservas/1/trabajos',{}),('POST','/inspecciones/1/trabajos',{}),('POST','/reservas/1/pagos',{'provider':'onvo','mode':'test','idempotency_key':'11111111-1111-4111-8111-111111111111'}),
('POST','/reservas/1/sandbox',{})]
for who in ['A_personal','A_dueno','A_mecanico','A_cliente']:
    print('==',who)
    for m,p in reads:
        c,j=req(m,p,who=who); print(f'  {c} {m} {p}', '' if c>=400 else json.dumps(j,ensure_ascii=False)[:160])
    for m,p,b in writes:
        c,j=req(m,p,b,who=who); print(f'  {c} {m} {p}', '' if c>=400 else json.dumps(j,ensure_ascii=False)[:160])
