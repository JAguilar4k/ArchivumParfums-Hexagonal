"""Pruebas de inyección SQL contra la copia LOCAL. Cada carga se envía por cada punto de entrada;
se registra el código, el tiempo y si la respuesta filtra un error de base de datos.
Una inyección se notaría como 500, como un texto de PostgreSQL en la respuesta, como un
tiempo cercano a 5 s (pg_sleep) o como más filas de las que tiene el taller."""
import json, time
from cliente_http import req

CARGAS = ["'", "\"", "' OR '1'='1", "' OR 1=1--", "1 OR 1=1", "1; DROP TABLE reservas--",
          "' UNION SELECT email,password,null,null,null,null,null FROM users--",
          "1' AND (SELECT pg_sleep(5)) IS NULL--", "'; SELECT pg_sleep(5)--", "%' OR '%'='",
          "\\'", "1)) OR ((1=1", "$ne", "admin@taller.test'--"]
ERRORES = ['SQLSTATE', 'syntax error', 'pg_', 'PDOException', 'QueryException', 'unterminated', 'relation "']

def probar(etiqueta, fn):
    filas = []
    for c in CARGAS:
        t = time.time(); code, body = fn(c); dt = time.time() - t
        txt = json.dumps(body, ensure_ascii=False)
        fuga = [e for e in ERRORES if e in txt]
        filas.append((code, round(dt, 2), fuga))
        marca = '  <-- REVISAR' if code >= 500 or fuga or dt > 4 else ''
        print(f'{etiqueta:<38} {code} {dt:5.2f}s {c[:45]!r}{marca}')
    return filas

todo = []
todo += probar('login email', lambda c: req('POST', '/auth/login', {'email': c, 'password': 'x' * 12}))
todo += probar('forgot-password email', lambda c: req('POST', '/auth/forgot-password', {'email': c}))
todo += probar('workspace vehicles ?q (personal)', lambda c: req('GET', '/workspace/vehicles?q=' + __import__('urllib.parse').parse.quote(c), who='A_personal'))
todo += probar('workspace services ?q (cliente)', lambda c: req('GET', '/workspace/services?q=' + __import__('urllib.parse').parse.quote(c), who='A_cliente'))
todo += probar('workspace reservations ?reservation_id', lambda c: req('GET', '/workspace/reservations?reservation_id=' + __import__('urllib.parse').parse.quote(c), who='A_personal'))
todo += probar('horarios-disponibles ?fecha', lambda c: req('GET', '/talleres/1/horarios-disponibles?servicio_id=2&fecha=' + __import__('urllib.parse').parse.quote(c), who='A_cliente'))
todo += probar('POST /reservas fecha/hora', lambda c: req('POST', '/reservas', {'servicio_id': 2, 'fecha': c, 'hora': c}, who='A_cliente'))
todo += probar('POST /reservas servicio_id', lambda c: req('POST', '/reservas', {'servicio_id': c, 'fecha': '2026-12-02', 'hora': '09:00'}, who='A_cliente'))
todo += probar('POST /vehiculos placa (personal)', lambda c: req('POST', '/vehiculos', {'placa': c[:10], 'marca': c, 'modelo': c, 'anio': 2020}, who='A_personal'))
todo += probar('GET /reservas/{id} en la ruta', lambda c: req('GET', '/reservas/' + __import__('urllib.parse').parse.quote(c, safe=''), who='A_cliente'))
todo += probar('GET /talleres/{taller}/servicios', lambda c: req('GET', '/talleres/' + __import__('urllib.parse').parse.quote(c, safe='') + '/servicios'))
print('\nTotal:', len(todo), 'peticiones;', sum(1 for f in todo if f[0] >= 500), 'con 500;',
      sum(1 for f in todo if f[2]), 'con texto de error SQL;', sum(1 for f in todo if f[1] > 4), 'lentas (>4 s)')
