# SmartCell NEXUS · Informe técnico de la Entrega 1

Implementación y pruebas: **26 de noviembre de 2026, hora de Lima**. Cierre documental tras la interrupción: **27 de noviembre de 2026**. Responsable del avance individual: **Saúl Ccasaniramos**. Rama: `mejora/nexus-entrega1-inventario`. Base del equipo: `origin/main`, commit `ca570cbef10d45078c4538f6256a14afd7c5e176`.

## Objetivo y alcance

En esta entrega extendí la identidad visual de Inicio NEXUS al área de Inventario. Trabajé en Productos, Repuestos, Etiquetas, Movimientos, Compras y Ubicaciones. Incluí la presentación de Importar productos porque pertenece a Productos. No avancé a las entregas 2 y 3.

El propósito fue facilitar la búsqueda, la lectura de existencias y el uso de formularios, sin reconstruir el sistema ni cambiar las reglas de venta. La rama se creó desde la versión actual del equipo; las ramas anteriores y sus commits permanecen conservados.

## Problemas encontrados y cambios realizados

| Parte | Antes | Cambio realizado y beneficio |
|---|---|---|
| Componentes compartidos | Había estilos oscuros globales, pero con tamaños pequeños y reglas que igualaban botones principales y secundarios. | Añadí un tema acotado a las siete rutas de esta entrega: encabezados, tarjetas, formularios, estados, tablas y botones. Las acciones principales se distinguen y el foco del teclado es visible. |
| Navegación móvil | A 390 px la barra lateral ocupaba 256 px y dejaba aproximadamente 134 px para trabajar. | En estas rutas la navegación pasa a una barra horizontal desplazable y el contenido ocupa el ancho disponible. No se cambiaron enlaces ni permisos. |
| Productos | Las acciones y los filtros tenían poca explicación. Un error de consulta podía parecer un inventario vacío. | Organicé búsqueda, categorías, resumen y listado. Añadí acceso directo a Etiquetas y convertí los filtros de resumen en botones accesibles. Una consulta fallida ya no se representa como cero productos. |
| Repuestos | Los formularios y el historial estaban poco diferenciados; los indicadores comenzaban en cero. | Separé las secciones, mejoré etiquetas y mensajes y distinguí carga, error y consulta vacía. Conservé mínimos, historial, consumo por orden y recuperación de piezas existentes. |
| Etiquetas | La pantalla ya generaba etiquetas, pero no compartía completamente la presentación NEXUS. | Integré sus secciones y mejoré instrucciones y distribución móvil. Reutilicé su búsqueda, QR, CODE128 e impresión; no dupliqué su atajo de teclado. |
| Movimientos | No quedaba suficientemente claro el límite de la consulta ni qué hacer ante una falla. | Organicé filtros y formulario. Se identifica la consulta de los últimos 100 movimientos, se ofrece reintento y se bloquea el formulario cuando no está confirmado el catálogo. |
| Compras | La carga del catálogo podía impedir ver el historial; los filtros y resultados necesitaban contexto. | Separé sus estados de carga, aclaré proveedor y período y mantuve el lote y sus cálculos. Los errores de eliminación se muestran en pantalla. |
| Ubicaciones | El detalle esperaba un objeto donde la API devuelve una lista. Editar una ubicación inactiva podía reactivarla. Desactivar usaba la baja lógica y la quitaba del filtro de inactivas. | El detalle utiliza el registro ya consultado; editar conserva el estado. Desactivar usa el cambio de estado existente en la API, de modo que la ubicación aparece en Inactivas y puede reactivarse. No cambié el backend. |

También moví la denegación de Repuestos para el rol `worker` antes de emitir HTML. La prohibición ya existía; ahora devuelve realmente HTTP 403 sin entregar la pantalla. El acceso anónimo mantiene su redirección.

En las tablas se conserva el desplazamiento horizontal, se agregan regiones accesibles y se aclara si el contador corresponde a las filas visibles. No se presenta ese número como el total de la empresa. El atajo `/` facilita enfocar búsquedas sin interceptar la escritura en formularios.

## Mis aportes y trabajo previo del equipo

**Mi aporte en esta entrega** es la base visual reutilizable, la organización y accesibilidad de estas pantallas, la mejora de sus mensajes y estados de consulta, las correcciones de interfaz descritas, las pruebas adicionales y esta documentación.

**Ya existían en la base del equipo** las APIs y las reglas de productos, mínimos de stock, historial de precios, importación Excel, repuestos por orden, Kardex, compras e impresión de etiquetas. También existían Caja, ventas, vales, devoluciones y los demás módulos. No atribuyo esas funciones a este rediseño. Los commits y autores del equipo se conservan en el historial.

No modifiqué `index.php`, `pages/ticket_venta.php`, APIs, precios, pagos, stock del negocio, permisos administrativos, migraciones ni credenciales. Las modificaciones de formularios siguen usando los controladores y la protección CSRF existentes.

## Archivos del avance

| Grupo | Archivos |
|---|---|
| Base compartida | `includes/header.php`, `assets/css/nexus-modules.css`, `assets/js/nexus-modules.js` |
| Productos y repuestos | `pages/inventario.php`, `pages/repuestos.php`, `pages/productos_importar.php` |
| Etiquetas y operaciones | `pages/etiquetas.php`, `pages/kardex.php`, `pages/compras.php`, `pages/ubicaciones.php` |
| Pruebas | `tests/nexus_inventory_api.py`, `tests/nexus_inventory_fixture.php`, `tests/nexus_inventory_browser.cjs`, `tests/nexus_inventory_render.php`, `tests/shared_header_render.php`, `tests/nexus_inventory_router.php`, `tests/nexus_inventory_sandbox.example.json` |
| Documentación | Este informe, `docs/nexus-inventario-pantallas.md`, `tests/NEXUS_INVENTORY_SANDBOX.md`, `docs/nexus-entrega1-resultados.json` e índice de evidencias |

El [inventario de pantallas](nexus-inventario-pantallas.md) identifica 26 rutas reales y distribuye el trabajo pendiente. No encontré una pantalla independiente de Configuración, por lo que no inventé ese módulo.

## Pruebas y entorno

Las pruebas se ejecutaron en **PHP 8.4.27 y MariaDB 11.8.9**, en localhost. La base temporal estaba en RAM y se creó usando exclusivamente definiciones de tablas, sin importar registros del volcado heredado. Las cuentas, clientes, productos y operaciones usados fueron ficticios. El archivo privado de configuración y las sesiones de prueba no forman parte de la entrega.

| Comprobación ejecutada | Resultado verificable |
|---|---|
| Integración HTTP con APIs y SQL reales | **10 de 10 escenarios aprobados**: permisos/CSRF donde existen, productos, historial de precios, Kardex, repuestos, compras, atomicidad, idempotencia y ubicaciones. |
| Regresión de pruebas originales | **143 de 143 comprobaciones aprobadas**: vales 33, seguimiento QR 63 y técnicos por reparación 47. Se incluyó la prueba concurrente original de vales. |
| Render PHP de las siete rutas y tres roles | **21 casos aprobados**, sin advertencias ni identificadores HTML duplicados. |
| Navegación y aislamiento del tema | **45 renders aprobados** después del ajuste de Repuestos: rutas compartidas, tres roles y lista exacta de siete vistas con tema. Las otras vistas no cargan los nuevos recursos. |
| Adaptación en navegador | **63 casos aprobados: 56 geometrías y 7 restricciones de acceso**, a **390, 768, 1440 y 3840 px**, con administrador, técnico/vendedor y trabajador. |
| Operaciones desde la interfaz | **PASS consolidado guardado para Ubicaciones y Etiquetas**. Productos, Compras, Kardex y Repuestos completaron tramos previos, pero el recorrido conjunto se interrumpió al detectar el error de desactivación. Se corrigió y comprobó esa parte; **queda pendiente una ejecución completa del recorrido de seis módulos**. No se presenta como una suite integral aprobada. |
| Formularios móviles | **Cinco modales aprobados** a 390 × 844 px, foco visible de 2 px, campos de 14 px y acciones principales diferenciadas. Instrucciones de importación cierran con Escape. |
| Impresión de etiquetas | QR y CODE128 reales, dos copias, formatos 58/80 mm y A4, precio opcional y evento de impresión. El modo de impresión conserva ancho físico, papel blanco y barra lateral oculta. **No se usó una impresora física**. |
| Errores controlados | Respuestas HTTP 503 en las seis pantallas: error explícito, sin inventar ceros de inventario. |
| Cierre tras la interrupción | Sintaxis: **12 PHP, 2 JavaScript, AST Python y JSON aprobados**. **10 guardas HTTP del router y 2 rechazos del fixture aprobados**, sin conexión a base de datos. Ningún archivo de API o esquema alterado. |

Los JSON y el manifiesto de evidencias registran el cierre exacto de las comprobaciones de navegador. No se usaron respuestas ficticias para aprobar operaciones: los flujos de escritura utilizaron las APIs y transacciones reales sobre la base aislada. Solo se simularon fallas 503 para comprobar los mensajes de error. Las bibliotecas públicas se sirvieron desde una caché local durante las pruebas de navegador.

## Rendimiento y compatibilidad

Se reutilizan las bibliotecas del sistema. No añadí paquetes de ejecución, fuentes externas, imágenes pesadas, consultas SQL, llamadas de negocio ni animaciones continuas. La nueva base consta de un CSS y un JavaScript pequeños, cargados únicamente en las rutas de esta entrega. Los efectos se reducen según la preferencia de movimiento del usuario.

El JavaScript compartido no realiza peticiones ni envía formularios: mejora regiones de tablas, etiquetas y búsqueda. Los estilos nuevos se limitan a pantalla para conservar la impresión. La comparación guardada registró **17 peticiones API antes y 17 después** entre los seis módulos: ninguna adicional. El CSS y JavaScript nuevos suman **15.803 bytes**, aproximadamente **4.985 bytes con gzip calculado**, sin afirmar que el servidor tenga compresión HTTP habilitada. Una medición local no demuestra por sí sola una mejora de velocidad en producción.

## Dificultades y pendientes

- **Importación Excel:** el entorno bloquea el CDN de SheetJS 0.20.3. Se comprobó presentación, permisos y adaptación, pero queda pendiente abrir un Excel y completar su vista previa/importación en una instalación que tenga acceso a esa dependencia. No sustituí el lector por una versión antigua.
- **Recorrido completo de navegador:** falta consolidar los seis flujos en una sola ejecución satisfactoria. El arnés ahora conserva avances como `PARTIAL` y los incluye ante fallos; esa mejora de registro pasó sintaxis, pero no se repitieron operaciones para obtener un resultado nuevo. La base en RAM se perdió al reiniciar el entorno; los resultados y capturas anteriores se conservaron. No se reconstruyó la base solo para repetir pruebas aprobadas.
- **Router reutilizable de pruebas:** sus guardas y recursos públicos se comprobaron sin base de datos. El inicio de sesión válido de este archivo nuevo debe comprobarse al recrear el sandbox; las pruebas de negocio anteriores usaron el router temporal original.
- **Backend heredado:** se observaron falta de validación CSRF en `api/reparacion_repuestos.php`, un posible cálculo duplicado de cantidad al determinar `status` en Compras y campos `stock_resultante`/`reference_id` incompletos al anular compras. No se corrigieron en esta entrega de interfaz ni se atribuyen al tema nuevo. Requieren una tarea separada con el responsable de esas APIs.
- Queda pendiente la prueba con impresora física, dispositivos reales y datos de volumen representativo. La geometría 4K se probó a 3840 px, no en un monitor físico.
- Las entregas 2 y 3 quedan detenidas hasta recibir la validación de esta entrega. No se modificó su diseño.

## Evidencias y registro de actividad

Se conservaron **24 capturas JPEG comparativas**: antes y después de los seis módulos, a 1440 y 390 px. La referencia anterior es el commit `ca570cb`; las imágenes posteriores corresponden al código de esta entrega. Contienen exclusivamente información ficticia y sus cantidades pueden variar por la secuencia de pruebas, no por datos de la empresa. El [índice de evidencias](nexus-entrega1-evidencias.md) incluye nombres descriptivos y sumas SHA-256 para verificar los archivos.

| Fecha de Lima | Actividad real | Objetivo | Evidencia |
|---|---|---|---|
| 26/11/2026 | Revisé rutas y la base actual del equipo; creé una rama y un worktree independientes. | Conservar los avances anteriores y evitar duplicar módulos. | Base `ca570cb`, inventario de pantallas y reflog local de creación a las 21:54:39. |
| 26/11/2026 | Implementé componentes y adapté las pantallas de Inventario. | Unificar el uso y reducir errores de interpretación. | Diferencias de los archivos descritos y capturas comparativas. |
| 26/11/2026 | Ejecuté pruebas aisladas, corregí fallas de interfaz y preparé la entrega. | Comprobar operaciones y documentar límites reales. | Suites, JSON de resultados, índice de evidencias y commit local de recuperación. |
| 27/11/2026 | Recuperé archivos y resultados después del límite de uso, comprobé sintaxis y seguridad del arnés, y cerré el registro. | Dejar un punto de recuperación sin repetir el desarrollo. | Verificaciones finales, clasificación de pendientes y commit local. |

**Tiempo:** la hora de creación de la rama acredita un punto de inicio de implementación, no la presencia del estudiante durante toda la sesión. No convierto el tiempo de ejecución de la herramienta en horas académicas personales ni invento un total semanal. El tiempo efectivo del practicante y las horas restantes de sus 30 horas semanales deben completarse con su propia bitácora.

## Resultado y revisión propuesta

La Entrega 1 deja una base compartida y las seis pantallas de Inventario listas para revisión local, con las limitaciones anteriores identificadas. Para revisar mi trabajo, sugiero recorrer Productos → Repuestos → Etiquetas → Movimientos → Compras → Ubicaciones, probar un formulario y repetir el recorrido en móvil. Se debe usar una instalación de pruebas.

No se realizó push, merge ni despliegue. El siguiente paso es validar esta entrega antes de continuar con Soporte técnico y Comercial.
