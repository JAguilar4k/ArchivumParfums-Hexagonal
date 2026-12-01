# Barrido de credenciales en el repositorio auditado

Objetivo: comprobar que no haya credenciales reales filtradas en el código ni en el historial de `Danna-uma/taller-mecanico-plataforma`.

Alcance del barrido: **todas las ramas** (17) y **todo el historial** (247 commits), no solo `main`.

## Qué se revisó

1. **Archivos sensibles por nombre** en cada commit de cada rama (`.env` real, `*.pem`, `*.key`, `*.p12`, `id_rsa`, `.npmrc`, `auth.json`, archivos con `secret`/`credential`).
2. **Patrones de secretos de alta señal** en todas las líneas añadidas del historial: claves privadas (`-----BEGIN ... PRIVATE KEY-----`), claves en vivo (`onvo_live_`, `sk_live_`, `pk_live_`), AWS (`AKIA…`), Google (`AIza…`), tokens de GitHub (`ghp_`, `github_pat_`), Slack (`xox…`), SendGrid (`SG.…`), `APP_KEY` tipo `base64:…`, JWT y tokens de Sanctum (`<id>|<40 hex>`).
3. **Asignaciones embebidas** (`password`/`secret`/`token`/`api_key` = '…') en `src/`, `config/`, `app/`, `database/`, `routes/`.
4. **Valores por defecto** en `config/database.php` y en los seeders.

## Resultado: sin credenciales filtradas

- El único archivo de entorno versionado en todo el historial es **`.env.example`**, y todas sus variables sensibles están **vacías** (`APP_KEY=`, `DB_PASSWORD=`, `ONVO_SECRET_KEY=`, `PAYPAL_CLIENT_SECRET=`, `DEMO_*_PASSWORD=`, etc.). Nunca se versionó un `.env` real.
- Las siete coincidencias de "alta señal" son **todas inocuas**:
  - `playwright.config.js`: `APP_KEY: 'base64:MDAw…MDA='`, que decodifica a ceros (marcador de prueba).
  - Varias pruebas de pago usan cadenas como `onvo_live_forbidden` / `onvo_live_not_allowed` precisamente para **verificar que una clave en vivo se rechaza**; no son claves reales.
- No hay contraseñas ni secretos embebidos en el código de la aplicación: `config/database.php` lee de `env(...)` con valores por defecto vacíos, y los seeders leen las contraseñas de demostración de variables de entorno.
- El script `scripts/payments/sandbox/prepare-paypal-sandbox-secrets.ps1` **genera** secretos aleatorios en una carpeta ignorada por git y de acceso solo para el usuario actual; no contiene ningún valor.

Conclusión: **ningún secreto real está expuesto** en el repositorio ni en su historial. Coincide con el veredicto "Secretos en el repositorio: correcto" del informe.
