# Modelo de datos

El repositorio de Base de datos mantiene el modelo junto a las migraciones. [Modelo de datos](https://github.com/JAguilar4k/ArchivumParfums-Database/blob/main/docs/data-model.md).

## Tablas de monitoreo

`pulse_entries`, `pulse_aggregates` y `pulse_values` guardan métricas globales de Laravel Pulse ([#180](https://github.com/JAguilar4k/ArchivumParfums-Hexagonal/issues/180)). Por ese alcance, quedan fuera de las reglas de aislamiento por tienda R54–R56 y se crean sin `business_id` ni políticas de seguridad a nivel de fila. `archivum_owner` crea las tablas con la migración del submódulo Database y concede a `archivum_app` acceso a las filas y secuencias mediante los privilegios predeterminados del esquema. El acceso al panel se controla con las credenciales de operación por HTTPS.
