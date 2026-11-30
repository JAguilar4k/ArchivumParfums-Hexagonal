#!/usr/bin/env bash
# Prueba de concepto: una sola cuenta de cliente ocupa todos los horarios de un día
# en la agenda de su taller. Se ejecuta solo contra una copia local con datos ficticios.
# Uso: BASE=http://127.0.0.1:8000/api/v1 EMAIL=<cliente> PASSWORD=<contraseña> SERVICIO=<id> TALLER=<id> FECHA=<AAAA-MM-DD> ./poc-agenda-completa.sh
set -euo pipefail
BASE=${BASE:-http://127.0.0.1:8000/api/v1}
H=(-H 'Accept: application/json' -H 'Content-Type: application/json')

echo "== 1. Inicio de sesión como cliente ($EMAIL)"
TOKEN=$(curl -s "${H[@]}" -X POST "$BASE/auth/login" \
  -d "{\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\"}" | python3 -c 'import json,sys; print(json.load(sys.stdin)["token"])')
AUTH=(-H "Authorization: Bearer $TOKEN")

slots() {
  curl -s "${H[@]}" "${AUTH[@]}" "$BASE/talleres/$TALLER/horarios-disponibles?servicio_id=$SERVICIO&fecha=$FECHA" \
    | python3 -c 'import json,sys; print(len(json.load(sys.stdin)["data"]["horarios"]))'
}
echo "== 2. Horarios libres el $FECHA antes de la prueba: $(slots)"

echo "== 3. La misma cuenta solicita una cita por hora, de 07:00 a 16:00"
for h in 07 08 09 10 11 12 13 14 15 16; do
  printf 'POST /reservas {"servicio_id":%s,"fecha":"%s","hora":"%s:00"} -> ' "$SERVICIO" "$FECHA" "$h"
  curl -s -o /dev/null -w '%{http_code}\n' "${H[@]}" "${AUTH[@]}" -X POST "$BASE/reservas" \
    -d "{\"servicio_id\":$SERVICIO,\"fecha\":\"$FECHA\",\"hora\":\"$h:00\"}"
done

echo "== 4. Horarios libres el $FECHA después de la prueba: $(slots)"
echo "== 5. Citas pendientes de esta cuenta:"
curl -s "${H[@]}" "${AUTH[@]}" "$BASE/reservas" | python3 -c '
import json,sys
d=json.load(sys.stdin)["data"]; rows=d if isinstance(d,list) else d.get("data",[])
print(len([r for r in rows if r["estado"]=="pendiente"]), "en la primera página (15 por página)")'
