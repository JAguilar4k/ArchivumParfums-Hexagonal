"""Cliente HTTP mínimo para repetir las pruebas de la auditoría contra una copia LOCAL.

Las contraseñas no se guardan aquí: se leen de variables de entorno.
  AUDIT_PASS_A_PERSONAL, AUDIT_PASS_A_DUENO, AUDIT_PASS_A_MECANICO, AUDIT_PASS_A_CLIENTE
  (las cuatro DEMO_*_PASSWORD que se usaron con TallerAccountsDemoSeeder)
  AUDIT_PASS_B (las cuentas del taller B que crea preparar-taller-b.php)
"""
import json, os, urllib.request, urllib.error

BASE = os.environ.get('AUDIT_BASE', 'http://127.0.0.1:8000/api/v1')
USERS = {
    'A_personal': ('admin@taller.test', 'AUDIT_PASS_A_PERSONAL'),
    'A_dueno': ('dueno@taller.test', 'AUDIT_PASS_A_DUENO'),
    'A_mecanico': ('mecanico@taller.test', 'AUDIT_PASS_A_MECANICO'),
    'A_cliente': ('cliente@taller.test', 'AUDIT_PASS_A_CLIENTE'),
    'B_personal': ('personal-b@auditoria.test', 'AUDIT_PASS_B'),
    'B_dueno': ('dueno-b@auditoria.test', 'AUDIT_PASS_B'),
    'B_mecanico': ('mecanico-b@auditoria.test', 'AUDIT_PASS_B'),
    'B_cliente': ('cliente-b@auditoria.test', 'AUDIT_PASS_B'),
}
TOK = {}


def req(method, path, body=None, who=None, headers=None):
    h = {'Accept': 'application/json', 'Content-Type': 'application/json'}
    if who:
        h['Authorization'] = 'Bearer ' + tok(who)
    if headers:
        h.update(headers)
    data = json.dumps(body).encode() if body is not None else None
    r = urllib.request.Request(BASE + path, data=data, method=method, headers=h)
    try:
        resp = urllib.request.urlopen(r)
        code, txt = resp.status, resp.read().decode()
    except urllib.error.HTTPError as e:
        code, txt = e.code, e.read().decode()
    try:
        return code, json.loads(txt)
    except ValueError:
        return code, txt


def tok(who):
    if who not in TOK:
        email, var = USERS[who]
        code, body = req('POST', '/auth/login', {'email': email, 'password': os.environ[var]})
        assert code == 200, (who, code, body)
        TOK[who] = body['token']
    return TOK[who]


def show(label, result, n=300):
    code, body = result
    print(f'{label}: {code} {json.dumps(body, ensure_ascii=False)[:n]}')
