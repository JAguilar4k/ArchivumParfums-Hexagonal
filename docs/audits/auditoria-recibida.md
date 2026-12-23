# Auditoría recibida de ArchivumParfums

| Dato | Valor |
| --- | --- |
| Equipo auditor | Minisúper Teresita. Jania Hernandez Dormuz (`Jania02`) registró los tres hallazgos. |
| Pista | Investigación 2, pista 3 (Rendimiento y costo). |
| Versión auditada | `v-avance2` (`dd2f31c2`). |
| Fecha | Los hallazgos se publicaron el 1 de diciembre de 2026 y se cerraron el 2 de diciembre de 2026. La copia de los issues no indica la fecha exacta de las mediciones. |

El informe original está enlazado en los tres issues y se publicó en el repositorio del equipo auditor. En ArchivumParfums se conserva este registro de seguimiento. [Informe de la auditoría de Minisúper Teresita](https://github.com/artaviakarol-fk/proyecto-webII/blob/develop/docs/auditoria-equipo-archivum.md).

## Hallazgos

Los pasos reproducen las condiciones descritas por la auditoría en una copia local de la versión auditada, con datos ficticios. Las cifras provienen de los issues.

| Issue y severidad | Evidencia | Pasos para reproducir | Estado y corrección | Prueba de Pest |
| --- | --- | --- | --- | --- |
| [#361](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/issues/361) · Media | El listado del panel leía los pedidos sin `LIMIT` y recortaba la página en PHP. Con 3.015 pedidos, devolvió 15 en 0,85 s tras cargar también las 12.060 líneas. | 1. Cargar unos 3.000 pedidos de demostración. 2. Iniciar sesión como dueño de esa tienda y solicitar `GET /api/v1/panel/pedidos`. 3. Revisar el registro local de PostgreSQL con `log_statement=all` y comprobar si la consulta de pedidos tiene `LIMIT`. | Cerrado. [PR #364](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/pull/364) de Jania02, fusionado el 2 de diciembre. El conteo y la paginación del panel se hacen en PostgreSQL. | [`OrderEndpointsTest.php`](../../archivum-api-hexagonal/tests/Feature/Sales/Orders/OrderEndpointsTest.php) · `reads from the database only the page of owner orders it answers`. |
| [#362](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/issues/362) · Media | El agente incluía todos los perfumes visibles en el texto enviado al modelo. Con 200 perfumes se midieron 81.670 caracteres, unos 20.417 tokens. | 1. Cargar 200 perfumes visibles. 2. Generar el texto del agente con `medir-prompt.php` del equipo auditor, sin llamar al proveedor. 3. Contar los perfumes incluidos, medir los caracteres y estimar los tokens. | Cerrado. [PR #358](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/pull/358) limita el envío a 50 perfumes y prioriza los más afines a la solicitud. [PR #367](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/pull/367) de Basukazo registra tokens y duración en respuestas exitosas. | [`RecommendPerfumesTest.php`](../../archivum-api-hexagonal/tests/Unit/Recommendations/Recommender/Application/RecommendPerfumesTest.php) · `R50: sends the AI at most MAX_AI_CATALOG perfumes of a large showcase, the ones that share the most with the text first`. [`LaravelAiRecommenderTest.php`](../../archivum-api-hexagonal/tests/Feature/Recommendations/LaravelAiRecommenderTest.php) · `logs the token usage and duration when the provider answers in time, without warnings or customer text`. |
| [#363](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/issues/363) · Baja | La búsqueda de líneas por tienda y pedido hacía un `Seq Scan`. PostgreSQL leyó 12.060 filas, descartó 12.000 y devolvió 60 en 0,9 ms. | 1. Cargar el conjunto de pedidos y líneas en PostgreSQL. 2. Ejecutar `EXPLAIN ANALYZE SELECT * FROM order_lines WHERE business_id = '<tienda>' AND order_id IN (<15 ids>)`, con los identificadores de la copia local. 3. Revisar el tipo de recorrido y las filas descartadas. | Cerrado. [PR #368](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/pull/368) incorpora la revisión `b6743d2` del submódulo, con los índices de [Database PR #20](https://github.com/JAguilar4k/ArchivumParfums-Database/pull/20) en `order_lines (business_id, order_id)` y `orders (business_id, created_at DESC, id DESC)`. | [`OrderIndexesTest.php`](../../archivum-api-hexagonal/tests/Feature/Sales/Orders/OrderIndexesTest.php) · `declares the indexes on orders and order_lines for paginated listings and line lookups` y `uses the indexes when paging owner orders and reading lines by order across thousands of rows`. |

## Verificación de las pruebas

El 6 de diciembre de 2026 se ejecutaron las cinco pruebas con PostgreSQL 18. Las cinco pasan en `main` (`65782a6e`). Para comprobar que detectan cada hallazgo, se ejecutaron también en el commit que fusionó cada PR, con la prueba nueva y el código anterior.

| Hallazgo | Corrección | Con el código anterior | Con la corrección |
| --- | --- | --- | --- |
| #361 | PR #364 | Falla: se cargan 12 pedidos en lugar de 5. | Pasa. |
| #362 | PR #358 | Falla: la IA recibe 83 perfumes en lugar de 50. La constante del límite no existía, así que en la prueba se escribió 50. | Pasa. |
| #362 | PR #367 | Falla: no se registran los tokens ni la duración. | Pasa. |
| #363 | PR #368 | Fallan las dos pruebas: no existen los índices. | Pasan. |

La segunda prueba de índices depende del plan que elige PostgreSQL. En una ejecución de la suite completa falló y pasó las tres veces que se repitió sola.

## Alcance ampliado

- **#361, rutas de la cuenta.** El PR #364 corrigió el panel. `/api/v1/cuenta/pedidos` y `/api/v1/cuenta/citas` se corrigieron en el [PR #374](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/pull/374), fusionado el 7 de diciembre de 2026, con pruebas en `OrderEndpointsTest.php` y `CustomerAppointmentsTest.php`.

Los PR #358, #364, #367 y #368 se fusionaron con los checks `Quality` y `Web` en verde y la aprobación de otra persona. Los tres hallazgos son de severidad media o baja.
