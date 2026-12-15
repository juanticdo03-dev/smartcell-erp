# Evidencias · Entrega 1 NEXUS

Capturas reales de navegador con datos exclusivamente ficticios. Referencia anterior: `ca570cb`. Implementación y pruebas: 26/11/2026 (Lima); cierre de archivos: 27/11/2026.

Carpeta conservada fuera de Git: `/workspace/smartcell-evidencias/entrega1`. Paquete: `/workspace/smartcell-evidencias/entrega1-evidencias.zip`. El ZIP contiene capturas y resultados; no contiene SQL, sesiones, credenciales, código ni historial Git.

| Módulo | Antes, escritorio / móvil | Después, escritorio / móvil |
|---|---|---|
| Productos | `before-inventario-1440.jpg` / `before-inventario-390.jpg` | `after-inventario-1440.jpg` / `after-inventario-390.jpg` |
| Repuestos | `before-repuestos-1440.jpg` / `before-repuestos-390.jpg` | `after-repuestos-1440.jpg` / `after-repuestos-390.jpg` |
| Etiquetas | `before-etiquetas-1440.jpg` / `before-etiquetas-390.jpg` | `after-etiquetas-1440.jpg` / `after-etiquetas-390.jpg` |
| Movimientos | `before-kardex-1440.jpg` / `before-kardex-390.jpg` | `after-kardex-1440.jpg` / `after-kardex-390.jpg` |
| Compras | `before-compras-1440.jpg` / `before-compras-390.jpg` | `after-compras-1440.jpg` / `after-compras-390.jpg` |
| Ubicaciones | `before-ubicaciones-1440.jpg` / `before-ubicaciones-390.jpg` | `after-ubicaciones-1440.jpg` / `after-ubicaciones-390.jpg` |

## Resultados y límites

- APIs: 10 escenarios; suites originales: 143 comprobaciones; shell: 45 renders.
- Navegador: 63 casos de geometría/acceso, 5 modales y 6 pantallas con falla controlada.
- PASS final de operaciones guardado: Ubicaciones/Etiquetas. Recorrido conjunto de seis módulos pendiente; no se convierte una ejecución parcial en PASS.
- Comparación de recursos: 17 llamadas API antes y después, sin consultas adicionales. Gzip es una estimación calculada.
- Lectura Excel pendiente por bloqueo del CDN; impresión física pendiente.
- Los archivos FAIL anteriores se conservan en la carpeta original como diagnóstico histórico. Los PASS focalizados posteriores acreditan sus correcciones únicamente dentro de su alcance.

## SHA-256 de las capturas

| Archivo | SHA-256 |
|---|---|
| `before-inventario-1440.jpg` | `eef5660b11a5e9496156879debc52424ba5d1b5d1b9bac3ac98dbf1555e8e924` |
| `before-inventario-390.jpg` | `f2033e304c040e5e5f6819027213eebb4a2b3f577f2d6c7ce0ed592bea1e821c` |
| `after-inventario-1440.jpg` | `90119ebd7d176593528711b8ce1e125aded094d451003906fc711851eab96e18` |
| `after-inventario-390.jpg` | `21bddc62a9be65be3df0a735086cd0de33596e6510836176b8967fd4ab49d34f` |
| `before-repuestos-1440.jpg` | `2ed11f45cca0b987831d605dd787c2499572a235dcf8422ce7f985537375cb3e` |
| `before-repuestos-390.jpg` | `5762add140bc281554c116dc945554cfe137dce13382c17e8226b79d2b14b717` |
| `after-repuestos-1440.jpg` | `eb2e0333647dfd3d974ed8d2dad8a0ea7014b35d8f8e5f7bbafec609ff33ff86` |
| `after-repuestos-390.jpg` | `53b332a78967f0feb451fdc060297ffd99648f9a1415844ec1041150ef72ef43` |
| `before-etiquetas-1440.jpg` | `bab97bcb0a17716d8717852786c5500d8bc40874af22cc16cee0b16d61cabad1` |
| `before-etiquetas-390.jpg` | `1e73d7d1797f963e2863574848cbe40a9e6ee1eb9dc3c5bbd2622beeba9fb112` |
| `after-etiquetas-1440.jpg` | `e39ea3adcfc9f20f943c43b209fc3ad191865d0d7613aab6eb2c6d4db8233e58` |
| `after-etiquetas-390.jpg` | `09bc1b08999a9dba4ccdc907785d9ad6042a995de60cc21d02a1d632ab13c8a1` |
| `before-kardex-1440.jpg` | `145e979cdbab58d751530e1d524b342a81aaae4dbcc0d4dab2e1889e25e1e3ba` |
| `before-kardex-390.jpg` | `a90d18402668c0e3d34d274f273613e56b90291684df2c7fccb29a020520cd90` |
| `after-kardex-1440.jpg` | `8dac9787374fbb4c3d1238a33c89590534fed002d69519e7c76cadb23c0c81c6` |
| `after-kardex-390.jpg` | `aa2220003f4538411ce8d05ace49d5fc2fb2fe58c328cd33839dddff0cf92f6a` |
| `before-compras-1440.jpg` | `e3beffb815713b97e354ff116ebcb36f31840f77045a94a00e6631c956913230` |
| `before-compras-390.jpg` | `4c1fbd4d31132dbef9d3c6c91ebcfe7f5fa389084d924c4a12b488b127bdc72c` |
| `after-compras-1440.jpg` | `0bc3d296a7bd91b3ae1dbd689293fe5cb41df7baf2f9fcbeb0edc182178182a3` |
| `after-compras-390.jpg` | `757632932adde8204f68bfb75957fe391a214119912999843e94781bdab2ac1c` |
| `before-ubicaciones-1440.jpg` | `460257bbaf8cc334230e82c58f1f299ca34da0059e76f0530a5873ef3b457796` |
| `before-ubicaciones-390.jpg` | `dae4a00cb76aea46c23019f4c476bc1b96b024b19133359d716f921fe8ab08f3` |
| `after-ubicaciones-1440.jpg` | `7964f87865520e22d5088e3a9977152fff53a1c26598c2c232d2e5bcfc3f93f5` |
| `after-ubicaciones-390.jpg` | `321578f4ecb9456cbaf6031ee8f7e3b550b82e14abbb512ca777b40f73065bd8` |
