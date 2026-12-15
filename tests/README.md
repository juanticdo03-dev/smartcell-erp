# Validación de devoluciones y reportes netos

El programa usa las mismas funciones que la pantalla de devoluciones, la API
de anulación y la consulta del reporte. Crea una base temporal cuyo nombre
empieza por smartcell_test_ y la elimina al terminar. El usuario de pruebas
requiere permiso para crear y eliminar esa base.

Requisitos. PHP 8 de 64 bits con pdo_mysql, proc_open habilitado y un servidor
MySQL 8 o MariaDB 10.2 o posterior con InnoDB. Apache puede estar detenido para
esta prueba de consola. MySQL debe estar iniciado.

Desde Git Bash, en la raíz del repositorio, ejecutar:

    /c/xampp/php/php.exe tests/devoluciones_mysql.php

Se espera un mensaje OK por escenario y TODAS LAS PRUEBAS PASARON al final.
Si el programa muestra un error, conservar su salida y corregirlo antes de
solicitar la aprobación de la PR.

Si XAMPP utiliza otra conexión, configurar MYSQL_TEST_HOST, MYSQL_TEST_PORT,
MYSQL_TEST_USER y MYSQL_TEST_PASS mediante variables de entorno.

## Escenarios automatizados

- Devoluciones sucesivas de 10.00 en tres unidades, con importes 3.33, 3.34 y 3.33.
- Comprobante de 15.00 con líneas de 8.00 y 12.00. Se distribuye el descuento.
- Coincidencia del ranking, el total por productos y el resumen neto.
- Consulta diaria, semanal y un período vacío.
- Devolución antigua cuyo importe ya registrado debe respetarse.
- Líneas sin precio y comprobante con importe, con reparto por cantidad.
- Importes y cantidades grandes con cálculo decimal exacto.
- Rechazo de cantidades excesivas con rollback.
- Fallo simulado al guardar Kardex, con rollback de devolución e inventario.
- Dos solicitudes independientes por la última unidad pendiente.
- Reintentos simultáneos con una misma clave.
- Anulación y devolución simultáneas.
- Dos ventas que reponen el stock del mismo producto simultáneamente.

## Comprobación de pantalla

Con una cuenta administradora y datos de prueba:

1. Registrar una venta de varias unidades y consultar su fecha en Reportes comerciales.
2. Devolver una unidad desde Ventas. Comprobar el stock y la entrada en Kardex.
3. Consultar nuevamente el día y la semana de la venta original.
4. Confirmar que la suma del ranking coincide con el total neto y el descuento.
5. Devolver el resto y verificar que esa venta aporta cero al total neto.
6. Anular la venta y comprobar que el inventario no aumenta otra vez.
7. Imprimir o guardar como PDF y comparar fechas y cifras con la pantalla.
8. Probar sesión expirada, cuenta sin permisos y una cantidad superior a la pendiente.

## Alcance de la corrección

El total efectivamente cobrado se distribuye entre las líneas mediante
acumulados en centavos. Cada nuevo importe a devolver es el acumulado que
corresponde a las unidades devueltas menos lo ya registrado. Los registros
anteriores conservan sus importes. El reporte descuenta los importes
almacenados, incluso cuando proceden de la versión anterior.

Las operaciones bloquean primero la venta y luego el producto antes de leer
los acumulados. La anulación comparte el bloqueo de la venta. Los reintentos
con la misma clave no insertan un segundo registro.

El descuento se atribuye a la fecha original de la venta. Si todas las líneas
tienen importe cero, el total del comprobante se distribuye por cantidades.

Las pruebas de consola cubren las funciones transaccionales y la consulta SQL.
La comprobación de interfaz y PDF requiere realizar los pasos anteriores.


## Fechas y respuestas del reporte comercial

El backend construye el día y la semana con America/Lima explícitamente.
El frontend utiliza esa misma zona para la fecha inicial y la presentación.
Las fechas sin hora de la API se anclan al mediodía de Lima para conservar
su día al mostrarlas.

El frontend comprueba el arreglo productos y los campos de sus elementos.
Un arreglo vacío muestra un mensaje y permite consultar de nuevo. Una
respuesta mal formada informa del error y deshabilita la impresión hasta
recibir datos válidos.

Para ejecutar las pruebas del frontend con Node.js desde la raíz del proyecto:

    node tests/reportes_frontend.cjs

El programa ejecuta el archivo JavaScript real con un DOM de prueba. Cubre
el cambio de día entre UTC y Lima, semanas entre meses y años, resultados
vacíos, respuestas inválidas y recuperación de la consulta.


## Apartado independiente de reportes operativos

Con MySQL iniciado, ejecutar desde la raíz del proyecto:

    /c/xampp/php/php.exe tests/reportes_operativos_mysql.php

Utiliza una base temporal nueva, y admite las mismas variables MYSQL_TEST_*
que las pruebas de devoluciones. Comprueba fechas inválidas, semana entre
años, límites de medianoche en Lima, técnico opcional, bajas, período vacío
y los estados actuales de las órdenes ingresadas durante el período.

La pantalla está en pages/reportes_operativos.php, enlazada desde
pages/reportes_comerciales.php. Reutiliza requireAdmin de auth_guard.php
hasta que el equipo publique su política centralizada de tres roles.
Los estados se obtienen de device_repairs; el SQL oficial actual usa
recibido, en_reparacion, reparado y entregado.

Es una consulta de órdenes ingresadas en el período y su estado actual.
No representa un historial de cambios de estado al cierre de cada fecha.


La verificación del frontend operativo se ejecuta con:

    node tests/reportes_operativos_frontend.cjs

Antes de la PR, ejecutar ambos scripts nuevos en XAMPP/Node y comprobar en
pantalla ambos apartados. Con el dump oficial del 16/11/2026, la consulta de
esa fecha debe devolver 2 comprobantes por S/ 15.00 y 7 órdenes recibidas,
si no se han realizado movimientos adicionales.

No se añade una migración para reportes. Se consulta la tabla sale_returns
que ya contiene la base oficial, y se reutiliza la consulta de ventas netas
existente sin modificar las funciones de devolución.
