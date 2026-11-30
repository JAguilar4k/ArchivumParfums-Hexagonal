"""Pruebas adicionales contra la copia LOCAL: identificadores no numéricos o enormes en la ruta,
valores extremos, flujo de cuentas, máquina de estados de trabajos y reservas simultáneas.
Imprime código y respuesta resumida de cada petición."""
import json
import re
from concurrent.futures import ThreadPoolExecutor

from cliente_http import req, show, tok

contrato = json.load(open('openapi-v1-c6d3e6a.json'))
print('== Identificadores no numéricos en la ruta (personal del taller A)')
quinientos = []
for ruta, ops in contrato['paths'].items():
    if '{' not in ruta:
        continue
    for metodo in ops:
        if metodo in ('get', 'post', 'put', 'patch', 'delete'):
            codigo, _ = req(metodo.upper(), re.sub(r'\{[^}]+\}', 'abc', ruta), {} if metodo != 'get' else None, who='A_personal')
            print(f'  {codigo} {metodo.upper()} {ruta}')
            quinientos += [ruta] if codigo == 500 else []
print(f'  -> {len(quinientos)} operaciones responden 500')
show('Sin sesión: GET /talleres/abc/servicios', req('GET', '/talleres/abc/servicios'))
show('Id fuera de rango: GET /vehiculos/99999999999999999999', req('GET', '/vehiculos/99999999999999999999', who='A_personal'))

print('== Valores extremos')
show('precio negativo', req('POST', '/servicios', {'nombre': 'Neg', 'duracion_minutos': 30, 'precio': -5000}, who='A_personal'))
show('capacidad negativa', req('PUT', '/talleres/1/capacidad-fisica', {'capacidad_fisica': -1}, who='A_personal'))
show('año fuera de rango', req('POST', '/vehiculos', {'placa': 'BIG1', 'marca': 'x', 'modelo': 'y', 'anio': 99999999999}, who='A_personal'))
show('servicio_id 2^63', req('POST', '/reservas', {'servicio_id': 9223372036854775808, 'fecha': '2026-12-02', 'hora': '09:00'}, who='A_cliente'))
show('fecha imposible', req('POST', '/reservas', {'servicio_id': 2, 'fecha': '2026-02-30', 'hora': '09:00'}, who='A_cliente'))

print('== Cuentas')
show('perfil con rol y taller', req('PATCH', '/auth/profile', {'name': 'X', 'rol': 'personal', 'taller_id': 2}, who='A_cliente'))
show('correo de otra cuenta', req('PATCH', '/auth/profile', {'email': 'ADMIN@taller.test ', 'current_password': 'x' * 12}, who='A_cliente'))
show('verificar el correo de otra cuenta', req('POST', '/auth/email/verify/1/abc?expires=9999999999&signature=x', {'nonce': 'x'}, who='A_cliente'))
show('login: correo inexistente', req('POST', '/auth/login', {'email': 'noexiste@auditoria.test', 'password': 'x' * 12}, headers={'X-Forwarded-For': '8.8.8.8'}))

print('== Máquina de estados de trabajos')
codigo, cuerpo = req('POST', '/trabajos', {'servicio_id': 2}, who='A_personal')
trabajo = cuerpo['data']['id']
show('finalizar sin iniciar', req('PATCH', f'/trabajos/{trabajo}/finalizar', {}, who='A_personal'))
show('estado arbitrario', req('PATCH', f'/trabajos/{trabajo}/estado', {'estado': 'finalizado'}, who='A_personal'))
show('HTML en observación (se guarda como texto)', req('POST', f'/trabajos/{trabajo}/observaciones', {'observacion': '<img src=x onerror=alert(1)>'}, who='A_personal'))
