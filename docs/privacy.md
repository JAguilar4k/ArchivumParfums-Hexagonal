# Privacidad de los datos personales

Este documento lista cada dato personal que guarda ArchivumParfums, para qué se usa, dónde vive y quién lo ve (Ley 8968). Un campo personal nuevo no entra al esquema sin agregarse aquí.

## Datos que se guardan

| Dato | Para qué se usa | Dónde vive | Quién lo ve |
| --- | --- | --- | --- |
| Nombre | Identificar a la persona en sus pedidos y citas, y en el panel | `users.name` | La propia persona y el dueño de la tienda donde opera |
| Correo | Ingresar y recibir avisos | `users.email`, único en toda la instalación | La propia persona; el dueño ve el del personal de su tienda |
| Contraseña | Verificar el ingreso | `users.password`, solo el hash bcrypt | Nadie: ninguna respuesta la incluye |
| Teléfono, por tienda | Coordinar la entrega por WhatsApp | `customers.phone`, cifrado con `APP_KEY` | Hoy nadie: ningún endpoint lo devuelve. Ver "Pendiente" |
| Fecha y versión del aviso aceptado | Demostrar el consentimiento | `users.privacy_accepted_at` y `users.privacy_notice_version` | El equipo que opera la base; ningún endpoint lo devuelve |
| Avisos en la app y fecha de lectura | Mostrar al cliente el historial de sus avisos y distinguir los que tiene pendientes | `customer_notifications` | El cliente titular, desde su cuenta |
| Tokens de sesión y dispositivo | Mantener la sesión | `personal_access_tokens`, solo el hash del token | La propia persona recibe el token una vez, al ingresar |

## Datos que no se guardan

- La IP no se guarda en la base. Los límites de tasa (#108) la usan como clave temporal en la caché, y el correo entra allí solo como hash.
- No se guardan datos de tarjetas: el cobro ocurre en la pasarela.

## Cómo se protegen

- **Teléfono cifrado.** `CustomerModel` usa el cast `encrypted`, así que una consulta directa a la base no muestra el número. La clave es `APP_KEY`, y `APP_PREVIOUS_KEYS` permite rotarla sin perder lo ya cifrado. Si hiciera falta buscar por teléfono, se agrega un hash aparte, nunca el número en claro.
- **Aviso de privacidad.** `POST /api/v1/cuentas` exige `acepta_privacidad: true`. La versión aceptada sale de `ARCHIVUM_PRIVACY_NOTICE_VERSION`, nunca del cuerpo. El texto del aviso lo muestra archivum-web.
- **Registros sin datos sensibles.** `RedactSensitiveData` reemplaza contraseñas, tokens, correos y teléfonos (con o sin `+506`, espacios o guion) en cada entrada de los canales `single`, `daily`, `stderr`, `syslog` y `errorlog`, también si vienen en el mensaje de una consulta fallida. Las excepciones conservan su traza y las que envuelven, sin los argumentos de cada llamada. Los canales `slack` y `papertrail` no llevan el filtro: si se activan, hay que agregárselo en `config/logging.php`.
- **Datos ficticios.** Los seeders solo crean correos del dominio reservado `.test` y teléfonos de prueba; una prueba falla si eso cambia.
- **Recomendador con IA.** Al proveedor solo viajan el texto del cliente y el catálogo de la vitrina, con los campos que ya publica (R51, #121): el caso de uso no recibe la cuenta de quien pregunta. Antes de enviarlo, `PersonalDataMask` cambia los correos y teléfonos que el texto traiga por `[correo]` y `[teléfono]`, con los patrones de `RedactSensitiveData`. El log de la IA guarda la causa y la duración de cada falla y cuántos valores se descartaron de una sugerencia, por causa, nunca el texto. `RecommendationPrivacyTest` lo comprueba con un cliente autenticado, la solicitud simulada al proveedor y el log.

- **Eliminar la cuenta (#112).** `DELETE /api/v1/cuenta` con la contraseña actual cambia el nombre por «Cuenta eliminada» y el correo por uno que no recibe mensajes, borra el teléfono en cada tienda, revoca todas las sesiones y deja el correo libre para otro registro. Los pedidos, pagos y reembolsos se conservan por obligación contable, ligados al cliente sin sus datos. Con pedidos en curso o citas por venir responde 409: primero se cancelan o terminan. Los paquetes de decants que queden se pierden. Falta definir cuánto tiempo se conservan los pedidos y pagos.

## Lo que cubren otros issues

- Exportar y corregir los datos: #111.
- Pulse todavía no está instalado: #180 debe probar que tampoco guarda estos datos. `RedactSensitiveData` no lo cubre.
- El formulario del recomendador avisa que el texto viaja a un proveedor externo de IA y sugiere no incluir datos personales: es un criterio de aceptación de #128, que lo construye en archivum-web. Julián lo decidió junto con la máscara de #121.

## Pendiente de definir

- **Texto del aviso.** Falta redactar el responsable, los fines y los destinatarios que pide la Ley 8968.
- **Retención de avisos en la app (#164).** Falta definir cuánto tiempo se conservan conforme a la Ley 8968. Por ahora se guardan sin purga programada.
- **Quién ve el teléfono.** Se propone que solo el dueño de la tienda, para coordinar la entrega por WhatsApp. Mientras no se confirme, ningún endpoint lo devuelve.
