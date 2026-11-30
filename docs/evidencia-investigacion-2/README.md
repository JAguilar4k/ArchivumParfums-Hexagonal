# Evidencia de la Investigación 2

Archivos que respaldan el [informe de auditoría](../auditoria-equipo-taller-mecanico.md) del proyecto Taller Mecánico (commit `c6d3e6a`). Todo se ejecutó contra una copia local con datos ficticios.

| Archivo | Qué contiene |
|---|---|
| `preparar-taller-b.php` | Crea el segundo taller ficticio con una cuenta por rol. Se copia a la raíz del repositorio auditado y se ejecuta con `AUDIT_PASS_B` definida. |
| `cliente_http.py` | Cliente HTTP mínimo. Lee las contraseñas de variables de entorno, nunca del archivo. |
| `matriz-entre-talleres.py` | Las 31 peticiones de lectura y escritura de cada rol del taller A contra los recursos del taller B. |
| `resultado-matriz-entre-talleres.txt` | Su salida: 124 peticiones, ninguna con respuesta 2xx. |
| `poc-agenda-completa.sh` | Prueba de concepto del hallazgo H-01, con `curl`. |
| `resultado-poc-agenda-completa.txt` | Su salida: 541 horarios libres antes y 0 después de diez reservas de una sola cuenta. |
| `composer-audit-c6d3e6a.json` | Salida de `composer audit --locked --format=json` sobre el commit auditado. |

## Cómo repetir las pruebas

1. Clonar el repositorio auditado y dejarlo en `c6d3e6a`. Seguir su README: `composer install`, `.env`, PostgreSQL, `php artisan migrate` y `php artisan db:seed --class=TallerAccountsDemoSeeder` con las cuatro `DEMO_*_PASSWORD`.
2. Ejecutar `preparar-taller-b.php` y levantar la API con `php artisan serve`.
3. Con las cuentas del taller B, crear por la API los horarios del taller y del mecánico, un servicio, una especialidad, un vehículo, una inspección, una cita del cliente B y un trabajo desde esa cita.
4. Exportar `AUDIT_PASS_A_PERSONAL`, `AUDIT_PASS_A_DUENO`, `AUDIT_PASS_A_MECANICO`, `AUDIT_PASS_A_CLIENTE` y `AUDIT_PASS_B`, y ejecutar `python3 matriz-entre-talleres.py`.
5. Para la prueba de concepto, configurar los horarios del taller A y de su mecánico, y ejecutar `EMAIL=... PASSWORD=... SERVICIO=... TALLER=1 FECHA=<un día laboral dentro de los próximos siete> ./poc-agenda-completa.sh`.
