# SyncMaster — Comparador y Sincronizador de Directorios

Herramienta PHP de un solo archivo (`MonitorArchivos.php`) para comparar el contenido de dos directorios (Ruta A y Ruta B), ver visualmente las diferencias entre archivos y copiar/sincronizar archivos entre ambas rutas de forma segura.

## Características

- **Análisis de dos directorios** (recursivo, con exclusiones configurables por patrones tipo glob avanzado: `*`, `**`, `#`, `@`, `%`, `[abc]`, `{a,b,c}`, etc.).
- **Detección de diferencias** por tamaño, fecha de modificación y contenido (compara binario/texto real, no solo metadatos).
- **Diff visual lado a lado** con resaltado de línea y de sub-cadena para archivos de texto.
- **Copia con respaldo obligatorio**: antes de sobrescribir un archivo existente en el destino (A→B o B→A), se guarda una copia del original en una carpeta `RESPALDO/` dentro de esa misma ruta, con marca de tiempo.
- **Copia verificada de forma atómica**: cada copia se escribe primero en un archivo temporal, se verifica con SHA-256 contra el origen, y solo entonces se renombra sobre el destino final. Si algo falla, el destino no se modifica.
- **Gestor de respaldos**: listar, restaurar (respaldando también el archivo actual antes de restaurar) y purgar respaldos antiguos.
- **Perfiles**: guarda combinaciones de Ruta A / Ruta B / exclusiones / selección de archivos para reutilizar.
- **Sincronización masiva** de archivos seleccionados, con confirmación y verificación de cada copia.
- Análisis paralelizado en lotes desde el navegador para directorios grandes, con opción de cancelar.

## Requisitos

- PHP 8.0 o superior, con las extensiones estándar (`hash`, `json`, `fileinfo` no es estrictamente necesaria).
- Permisos de lectura sobre la Ruta A y de lectura/escritura sobre la Ruta B (y viceversa si se sincroniza en ambos sentidos).
- El usuario del servidor web debe tener permiso para crear la carpeta `_configs/` junto al script (guarda perfiles, exclusiones globales y trabajos de análisis temporales).

## Uso

1. Copiar `MonitorArchivos.php` a un servidor con PHP.
2. Abrirlo en el navegador.
3. Indicar la Ruta A (origen) y la Ruta B (destino) — deben ser rutas del sistema de archivos accesibles por PHP en el servidor, no rutas del navegador del usuario.
4. Pulsar **ANALIZAR** para ver los archivos distintos, nuevos o exclusivos de cada lado.
5. Usar **Diff** para comparar visualmente un archivo presente en ambos lados.
6. Usar los botones **A → B** / **B → A** (por archivo o en bloque con la selección) para copiar. El original del destino se respalda automáticamente antes de reemplazarse.
7. Usar **Ver Respaldos** para restaurar o limpiar versiones anteriores.

## ⚠️ Importante: seguridad antes de exponer la herramienta

Esta herramienta **no incluye autenticación ni protección CSRF**. Cualquier persona que pueda acceder a la URL puede analizar, leer el contenido de archivos de texto (vía Diff) y sobrescribir archivos en cualquier ruta del servidor a la que PHP tenga acceso. Antes de usarla fuera de un entorno local/confiable, se recomienda:

- Colocarla detrás de autenticación (HTTP Basic Auth vía `.htaccess`, un proxy con login, o VPN/IP allowlist).
- No exponerla directamente en Internet sin control de acceso.
- Ejecutarla con un usuario de sistema con permisos mínimos, limitados a las rutas que realmente necesita sincronizar.

Si se desea, se puede añadir una capa de autenticación (usuario/contraseña + token CSRF) como siguiente paso.
