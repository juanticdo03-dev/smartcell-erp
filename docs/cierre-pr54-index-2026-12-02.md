# SmartCell · Ajustes de Inicio y revisión del PR 54

Fecha: **2 de diciembre de 2026, Lima**. Autor del avance: **Saúl Ccasaniramos**.

## Punto de partida y estado remoto

- El PR [54](https://github.com/juanticdo03-dev/smartcell-almacen/pull/54) está abierto, sin fusionar. Su commit remoto es `d34074c0901ba0a5276df6d1af7bcdec14b81909` y su árbol coincide con el paquete de `b1e800e`.
- `git fetch origin` detectó ocho commits adicionales en `main`, hasta `dc7ac2d0fd421303e7e20bf2472c11058a91c0cd`. GitHub informó que el PR no puede fusionarse automáticamente.
- Se creó la rama local **`mejora/cierre-index-pr54-2026-12-02`** desde el commit real del PR. La rama anterior sigue en `b1e800e`; no se modificó `main` ni se integró completo su historial.

## Cambios propios de este cierre

1. **Botones cómodos:** `assets/css/controls.css` centraliza tamaño táctil mínimo de 44 × 44 px, texto de 14 px y foco visible. Se carga al final desde el header y desde Inicio; respeta colores, tarjetas, enlaces de texto y estilos de impresión. Se conservaron los documentos de ticket independientes, incluido `pages/ticket_venta.php`.
2. **Inicio centralizado:** los accesos de trabajo aparecen antes del teléfono ilustrativo, con POS, ventas, clientes, inventario y los módulos permitidos por rol. Caja y Reportes se reservan al administrador.
3. **Reporte del día visible:** `dashboard-daily-report.js` consulta la API existente de Reportes con día explícito de Lima y muestra ingresos, costos, ganancia y operaciones. No calcula utilidades en el navegador. Acepta el contrato anterior de ventas y el contrato unificado del equipo; indica cuál recibió. Si faltan datos o falla la consulta, muestra un error y conserva únicamente cifras previamente confirmadas.
4. **Resumen operativo:** reutiliza los datos ya consultados por el controlador del panel, sin una segunda consulta a Dashboard. Identifica las órdenes del período y el inventario informado.
5. **Una sola inicialización:** se eliminó de `index.php` el bloque inline que duplicaba 17 funciones ya presentes en los controladores externos y redeclaraba variables globales. Esto provocaba un error JavaScript. Se conservaron las funciones externas y sus filtros, gráficos, control de respuestas tardías y notificaciones.
6. **Tablas dinámicas y teclado:** el helper observa cambios y sustituciones de `tbody`, tablas y buscadores; retira sus observadores/resúmenes al reemplazarlos. `/` respeta campos de entrada, editores de contenido, composición IME, Shadow DOM y ventanas nativas, personalizadas y SweetAlert. No sustituye filtros de negocio ni hace llamadas API. Etiquetas conserva su atajo nativo.
7. **Router de pruebas:** exige servidor PHP de desarrollo, loopback, Host local, configuración privada y opt-in `SMARTCELL_NEXUS_TEST_FIXTURE=isolated`. Se bloquea el espacio de rutas `__nexus_test*` salvo la sesión exacta protegida del sandbox. Apache tiene bloqueo del directorio `tests/`, del router y de las rutas reservadas mediante `.htaccess`.
8. **Ubicaciones:** se confirmó que el PUT ya incluía los seis campos editables y el estado. Se agregó bloqueo de apertura/guardado cuando falta el registro confirmado o su estado es inválido, para impedir un reinicio implícito. Se verificó preservación de referencia, contacto, teléfono, correo y estado activo/inactivo.

## Aportes del equipo conservados y adaptados

Estos cambios **no son nuevas funciones propias de Saúl**:

- Etiquetas A4 de 40 por hoja y costo visible solo para administrador: `f1b8107`, PR 57, autor Git `jbustinzaprivado-dotcom`. Se conservaron los assets originales del equipo y se combinaron sus cambios de markup con NEXUS.
- Fundas y Micas en Productos/Repuestos: `3d5a598`, PR 58, autor Git `! A c H 3`. Se preservaron categorías, filtros, contadores y selectores junto con los estados y guardas de nuestra interfaz.
- La reparación del Cliente Genérico y el reporte unificado son de Juan (`359ee3a`, PR 56), ya presentes en `main`. **No se volvió a ejecutar el SQL recibido por chat**.
- Las ventas rápidas, exportaciones de clientes, reparaciones rápidas y mejoras QR de PR 59–62 permanecen en `main`. No se copiaron ni reemplazaron sus módulos. Los accesos de Inicio apuntan a las rutas existentes.

Las adaptaciones de las tres pantallas se hicieron por cambios concretos, sin reemplazar nuestros archivos completos. Los assets de Etiquetas se tomaron del equipo después de comprobar que nuestra Entrega 1 no los había modificado.

## Pruebas focalizadas de esta sesión

Todas las pruebas de navegador usaron datos ficticios y APIs interceptadas. Las páginas sí fueron renderizadas por PHP y los estilos/scripts son los reales. **No se consultó una base de datos ni se repitieron las 143 pruebas de negocio anteriores.**

| Área | Resultado |
|---|---|
| Inicio y permisos | Tres roles, seis vistas 1440/390 px, reporte diario, contrato anterior/unificado, valores cero válidos, errores HTTP/JSON/campos faltantes, reintento, resumen operativo y teléfono: PASS. Trabajador/técnico no reciben HTML ni peticiones financieras. |
| Regresión de Inicio | Controlador existente: cuatro períodos, categorías, gráficos, descarte de respuesta tardía, recuperación de error, teléfono por teclado y eventos sin paneles opcionales: PASS. |
| Header compartido | 45 renders, guardas y alcance exacto del tema: PASS. |
| Botones | Seis combinaciones de tres temas y dos anchos; 96 medidas de controles y 18 de SweetAlert. Mínimo 44 × 44 px, texto de 14 px y cierres accesibles: PASS. Sin desbordamiento ni cambios en la impresión medida. |
| Tablas y búsqueda | DOM dinámico, reemplazo de tablas/campos, un listener/ayuda y protección del atajo: PASS. Los seis estados de filtros de Compras coinciden con los originales; cero APIs extra y cero errores JS. |
| Router | 19 comprobaciones HTTP reales del servidor PHP más rechazo CLI: PASS. Host manipulado, rutas reservadas, archivos físicos, codificación y opt-in comprobados sin cargar BD. |
| Ubicaciones | Dos PUT completos para estado 0/1 y cinco casos bloqueados: PASS. Se probaron los handlers originales en Chromium con API ficticia interceptada. |
| Compatibilidad de categorías y Etiquetas | Nueve renders PHP sin advertencias, Fundas/Micas y cuatro formatos por tres roles: PASS. A4·40 distribuye 41 etiquetas en 40+1; costo de compra solo para administrador. |

Pruebas reproducibles: `tests/nexus_pr54_dashboard.cjs`, `tests/nexus_cierre_browser.cjs`, `tests/new/controls_browser.cjs`, `tests/nexus_modules_dom.cjs`, `tests/nexus_pr54_guards.cjs`, `tests/nexus_pr54_team.cjs` y `tests/shared_header_render.php`. Requieren el PHP y Chromium/Playwright del entorno de QA; no se añadieron dependencias de ejecución al ERP.

Evidencias externas a Git: `/workspace/smartcell-evidencias/cierre-pr54/`, con JSON por área, capturas de Inicio a 1440/390 px y seis capturas de regresión por rol. Son datos ficticios, no cifras de la empresa. Las evidencias anteriores de Entrega 1 se conservan.

## Pendientes antes de fusionar

- **Actualización autorizada:** después del punto de recuperación `fe636a0`, el usuario autorizó sincronizar y publicar exclusivamente la rama del PR 54. Se conserva `b1e800e` y el commit original remoto `d34074c`; no se utiliza force push. La publicación se verifica cotejando el SHA de la rama y el PR en GitHub. El PR permanece sin fusionar.
- **Sincronización con `main` completada:** se incorporó `dc7ac2d` mediante un commit de integración en la rama de revisión. Se conciliaron `pages/inventario.php`, `pages/repuestos.php` y `pages/etiquetas.php` usando las versiones que ya combinaban NEXUS y todos los cambios funcionales del equipo. CSS/JS de Etiquetas coinciden con `main`. Se verificó que APIs, SQL, helpers, POS, ventas, reparaciones, clientes y tickets permanecen idénticos a `main`; las funciones del equipo conservan su historial y autoría.
- **Comprobación posterior a la integración:** volvieron a pasar Inicio con tres roles y contratos de Reportes anterior/unificado, nueve renders de las pantallas conciliadas, categorías Fundas/Micas y cuatro formatos de etiquetas por tres roles, incluido A4·40 con 41 etiquetas en dos hojas. Sin advertencias PHP, errores JavaScript ni conexiones a base de datos.
- **Apache:** no está instalado en este entorno. Se comprobaron las directivas en fuente, pero falta probar en XAMPP/Apache que `/tests/nexus_inventory_router.php` y `/__nexus_test_session` devuelvan denegación/404 y nunca inicien una sesión. En Nginx deben configurarse los bloqueos equivalentes; `.htaccess` no aplica allí.
- **Integración real:** quedan pendientes los recorridos con la base aislada del equipo, particularmente Fundas/Micas y el reporte unificado. Las pruebas frontend no acreditan la ejecución SQL. No se ejecutó el script del Cliente Genérico ni ninguna migración en producción.
- Siguen vigentes los pendientes anteriores de importación Excel, sesión válida del router con BD recreada, recorrido integral de seis módulos e impresora física.

No se atribuyen horas académicas automáticamente a esta sesión; el tiempo efectivo del practicante debe registrarse en su bitácora.
