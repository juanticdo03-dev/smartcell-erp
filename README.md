# SmartCell ERP — Almacén, Punto de Venta y Servicio Técnico

Sistema web integral desarrollado para la gestión operativa, comercial y técnica de tiendas de telefonía y soporte técnico. Diseñado con arquitectura cliente-servidor desacoplada, control transaccional estricto en base de datos y enfoque en seguridad e integridad financiera.

---

## Módulos Principales

- **Centro de Operaciones (NEXUS):** Panel principal con accesos rápidos táctiles, reporte diario unificado (zona horaria `America/Lima`), alertas de stock crítico y notificaciones multicanal.
- **Punto de Venta (POS) y Ventas:** Venta rápida con lector de códigos de barras, atajos de teclado (`Enter`, `F2`, `Esc`), cálculo exacto en centavos, pago en efectivo/tarjeta/Plin QR, vales de descuento, devoluciones parciales/totales, tickets térmicos de 80 mm y protección del cliente genérico (`00000000`).
- **Caja Diaria:** Apertura de turno único, registro de ingresos/egresos con idempotencia y cierre/cuadre por método de pago (Efectivo, Yape, Plin).
- **Compras, Inventario y Kardex:** Control de stock por producto y repuestos, importación masiva desde Excel (SheetJS), generación de etiquetas térmicas (58/80 mm) y formato `A4·40`, compras a proveedores y Kardex auditable de movimientos.
- **Reparaciones / Taller y Seguimiento Público por QR:** Recepción rápida de equipos, patrón/PIN de desbloqueo (visible solo en etiqueta técnica), asignación múltiple de técnicos, garantías, evidencias fotográficas (*Antes / Después* con cámara web o captura móvil) y consulta pública en tiempo real mediante token QR (`seguimiento.php?t=...`) + notificación por WhatsApp (`wa.me`).
- **Reportes Consolidados y Usuarios:** Reportes financieros, comerciales y operativos por período, exportación de clientes a Excel/PDF y administración de usuarios con control de acceso basado en roles (`admin`, `tecnico_vendedor`, `worker`).

---

## Stack Tecnológico y Seguridad

- **Backend:** PHP 8+ (API REST JSON, transacciones ACID en **MySQL / MariaDB** vía **PDO** con `EMULATE_PREPARES => false` y bloqueos pesimistas `SELECT ... FOR UPDATE`).
- **Frontend:** HTML5, **Tailwind CSS**, **Vanilla JavaScript (ES6+)**, SweetAlert2, SheetJS, JsBarcode, QRCode.js y Lucide Icons.
- **Seguridad e Integridad:**
  - Autenticación de sesión y control de roles RBAC (`api/config/auth_guard.php`).
  - Protección Anti-CSRF con tokens por sesión (`helpers/security.php` + cabecera `X-CSRF-Token`).
  - Idempotencia en ventas, compras y movimientos de caja (`X-Idempotency-Key` / `request_key`).
  - Aislamiento estricto de datos sensibles en el seguimiento público por QR (`repair_public_tokens`, tokens de 192 bits).
  - Validación de binarios por tipo MIME real (`finfo`) y limpieza segura con `realpath()` contra *path traversal*.

---

## Puesta en Marcha en Local (XAMPP)

1. **Clonar el repositorio** dentro de `htdocs/`:
   ```bash
   git clone https://github.com/juanticdo03-dev/smartcell-erp.git
   ```
2. **Iniciar Apache y MySQL** desde el Panel de Control de XAMPP.
3. **Crear la base de datos e importar el esquema:**
   - Abrir `http://localhost/phpmyadmin` y crear la base `bd_smartcell` (`utf8mb4_unicode_ci`).
   - Importar `database/bd_smartcell.sql` (y las migraciones en `database/migrations/` si corresponde).
4. **Configurar credenciales locales (opcional):**
   - Copiar `api/config/secrets.example.php` como `api/config/secrets.php` si deseas personalizar credenciales locales/producción o tokens de integración. Por defecto, `api/config/db.php` detecta `localhost`, `127.0.0.1`, `[::1]` y red LAN (`192.168.*` / `10.*`) conectándose a MySQL local (`root` sin contraseña).
5. **Acceder en el navegador:**
   ```text
   http://localhost/smartcell-erp/
   ```

---

## Pruebas Automatizadas

El proyecto cuenta con 5 suites de pruebas (MySQL transaccional con bases de datos temporales aisladas y pruebas frontend en Node.js):

```bash
# 1. Pruebas transaccionales de devoluciones, stock e idempotencia (MySQL)
/c/xampp/php/php.exe tests/devoluciones_mysql.php

# 2. Pruebas de reportes operativos y métricas de taller (MySQL)
/c/xampp/php/php.exe tests/reportes_operativos_mysql.php

# 3. Pruebas frontend de reportes comerciales (Node.js)
node tests/reportes_frontend.cjs

# 4. Pruebas de asignación múltiple de técnicos en reparaciones
/c/xampp/php/php.exe tests/reparacion_tecnicos_test.php

# 5. Pruebas de seguimiento público por QR, tokens y aislamiento de datos
/c/xampp/php/php.exe tests/reparacion_qr_test.php
```

---

## Estructura del Proyecto

```text
smartcell-erp/
├── api/                   # Endpoints REST JSON y configuración (db, auth_guard, idempotency)
├── assets/                # CSS (Tailwind/NEXUS/controles) y controladores JS ES6+
├── database/              # Esquema base (bd_smartcell.sql), seeds y migraciones
├── docs/                  # Documentación técnica, manuales y evidencias
├── helpers/               # Seguridad CSRF, QR de seguimiento, notificaciones y validadores
├── includes/              # Shell común (header.php, footer.php)
├── pages/                 # Vistas del sistema (POS, Ventas, Reparaciones, Seguimiento QR, etc.)
├── tests/                 # Suites de pruebas automatizadas PHP y Node.js
├── uploads/               # Directorios para evidencias (ignorados en Git, conservando .gitkeep)
├── AGENTS.md              # Convenciones de arquitectura y verificación
└── index.php              # Centro de Operaciones NEXUS
```
