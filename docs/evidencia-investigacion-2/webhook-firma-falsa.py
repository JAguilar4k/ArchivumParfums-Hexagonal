"""Ronda ampliada: webhook de pago ONVO con firma falsa contra el endpoint propio.

Comprueba que el endpoint `POST /api/v1/onvo/webhook` rechace (401) cualquier
webhook cuya firma HMAC no se calcule con el secreto configurado, de modo que un
tercero NO pueda marcar un pago como cobrado forjando un webhook ("cobrar mal").

No contacta a ONVO: el endpoint es de entrada (lo recibe la propia app). Para
esta prueba la copia LOCAL se configuró con un secreto de webhook sintético
conocido (ONVO_WEBHOOK_SECRET=whsec_audit_test_123); ese ajuste se revierte al
terminar. ONVO_ALLOW_EXTERNAL_REQUESTS sigue en false.

Verifica el esquema real de VerifySignature: cabecera `t=<ts>,v1=<hmac_sha256(ts.'.'.raw, secret)>`,
ventana de 300 s, comparación en tiempo constante.
"""
import hashlib
import hmac
import json
import time
import urllib.request
import urllib.error

URL = 'http://127.0.0.1:8000/api/v1/onvo/webhook'
REAL_SECRET = 'whsec_audit_test_123'      # el secreto configurado en la copia local
WRONG_SECRET = 'whsec_atacante_000'        # el secreto que tendría un atacante (desconocido)

# Cuerpo que un atacante enviaría para "confirmar" un pago sin pagar.
event = {
    "object": "event", "mode": "test", "accountId": "acct_audit_test",
    "id": "evt_forjado_auditoria_001", "type": "payment_intent.succeeded",
    "data": {"object": {"object": "payment_intent", "id": "pi_forjado_001", "amount": 750000, "currency": "CRC"}},
}
raw = json.dumps(event, separators=(',', ':')).encode()


def sign(secret, ts, body):
    return hmac.new(secret.encode(), f'{ts}.'.encode() + body, hashlib.sha256).hexdigest()


def send(label, header, event_id='evt_forjado_auditoria_001'):
    h = {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Onvo-Event-Id': event_id}
    if header is not None:
        h['X-Onvo-Signature'] = header
    r = urllib.request.Request(URL, data=raw, method='POST', headers=h)
    try:
        resp = urllib.request.urlopen(r)
        code, txt = resp.status, resp.read().decode()
    except urllib.error.HTTPError as e:
        code, txt = e.code, e.read().decode()
    print(f'{label}: {code} {txt[:160]}')


now = int(time.time())
print("== Forjados: deben responder 401 (firma no válida) ==")
send("1. sin cabecera de firma", None)
send("2. firma con secreto equivocado", f't={now},v1={sign(WRONG_SECRET, now, raw)}')
send("3. v1 basura (64 hex)", f't={now},v1=' + 'a' * 64)
send("4. firma correcta pero caducada (t-400s)", f't={now - 400},v1={sign(REAL_SECRET, now - 400, raw)}')
send("5. sin t, solo v1 correcta", f'v1={sign(REAL_SECRET, now, raw)}')

print("\n== Control positivo: firma correcta con el secreto real ==")
print("   (debe PASAR el 401 y llegar a la validación/proceso del cuerpo)")
send("6. firma correcta, cuerpo válido", f't={now},v1={sign(REAL_SECRET, now, raw)}')
