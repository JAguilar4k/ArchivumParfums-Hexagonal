# Servidor MCP

Un asistente de IA puede consultar los datos de una tienda con el [Model Context Protocol](https://modelcontextprotocol.io) en `POST /api/v1/mcp`. El servidor usa `laravel/mcp` y solo lee. La ruta habla JSON-RPC y describe sus propias herramientas, así que no aparece en `openapi/v1.json`.

## Herramientas (#186)

| Herramienta | Argumentos | Qué devuelve |
| --- | --- | --- |
| `consultar_disponibilidad` | `servicio` (nombre o id), `fecha`, `persona` opcional | Las mismas franjas que `GET /tiendas/{tienda}/disponibilidad` |
| `citas_del_dia` | `fecha` opcional; sin ella, hoy | Hora, servicio, persona que atiende, estado y perfumes a llevar |
| `buscar_perfumes` | Los filtros de la vitrina | Los perfumes a la venta con sus presentaciones y precios en colones |

Cada una vive en la infraestructura del módulo que lee y llama al caso de uso de su endpoint. Un argumento inválido devuelve un error de la herramienta en español.

`citas_del_dia` no incluye el nombre, el correo, el teléfono ni el identificador del cliente. Sí incluye el nombre de la persona que atiende. Lo que devuelve una herramienta llega al proveedor de IA del asistente que la tienda conecte.

`buscar_perfumes` no usa la caché de la vitrina, porque en una transacción `READ ONLY` no podría guardar la respuesta.

Una herramienta nueva se agrega a `ArchivumServer::$tools` con `#[IsReadOnly]`.

## Token de la tienda (#187)

```bash
php artisan archivum:mcp-token archivumparfums           # emite un token
php artisan archivum:mcp-token archivumparfums --revoke  # revoca todos los de la tienda
```

- El token pertenece a la tienda, no a una persona, y solo lleva la ability `mcp:read`. Se muestra una vez y se guarda su hash.
- Vence a los `ARCHIVUM_MCP_TOKEN_DAYS` días (30 por defecto; el equipo debe confirmar el valor).
- Emitir otro no revoca los anteriores. Para cambiarlo, emita el nuevo, configúrelo en el asistente y revoque. `--revoke` borra todos, también el nuevo: si hay que cortar el acceso de inmediato, revoque primero y emita después.
- El asistente lo envía como `Authorization: Bearer <token>`. Quien lo tenga lee los datos de la tienda, así que se guarda como una contraseña.

## Aislamiento

| Barrera | Cómo funciona |
| --- | --- |
| Guard `asistente` | Es el único que acepta el token de una tienda. En las demás rutas ese token responde 401. |
| Ability | El token de una persona no lleva `mcp:read` y responde 403. |
| Tienda | `TokenBusinessContext` la toma del token. Ningún argumento puede cambiarla. |
| Políticas de fila | La transacción fija `app.business_id`, y PostgreSQL oculta las filas de otras tiendas. |
| Solo lectura | La transacción es `READ ONLY`: PostgreSQL rechaza cualquier escritura. |
| Límite | 60 peticiones por minuto por token (`ARCHIVUM_RATE_ASSISTANT_*`). |

`tests/Feature/Assistant/McpTokenTest.php` prueba cada barrera, y `McpToolsTest.php`, las herramientas.
