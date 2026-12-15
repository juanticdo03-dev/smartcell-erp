# Pruebas de inventario en un sandbox aislado

El router y los fixtures sirven únicamente para pruebas locales. Usa una instancia
MySQL/MariaDB independiente, enlazada a `127.0.0.1` en un puerto no privilegiado y
con una base `smartcell_test_nexus_e1_<identificador>`. Su esquema debe haberse
creado **solo con DDL**, sin importar registros del volcado real. El volcado del
repositorio está codificado en UTF-16: cualquier extracción debe decodificarlo y
seleccionar exclusivamente `CREATE TABLE`/`ALTER TABLE`. Estos pasos presuponen que
esa instancia ya existe; no instalan paquetes ni arrancan una base de producción.

Desde la raíz del repositorio, prepara la configuración fuera del proyecto:

```sh
umask 077
cp tests/nexus_inventory_sandbox.example.json /tmp/nexus-e1-sandbox.json
chmod 600 /tmp/nexus-e1-sandbox.json
mkdir -p /tmp/nexus-e1-sessions
chmod 700 /tmp/nexus-e1-sessions
```

Edita esa copia para señalar el ejecutable PHP, su `php.ini`, el puerto HTTP libre
y las credenciales exclusivas de la instancia ficticia. Mantén iguales
`DB_LOCAL_NAME`/`SMARTCELL_TEST_DB`, los usuarios/contraseñas de ambos conjuntos y el
puerto de `SMARTCELL_DB_HOST=127.0.0.1;port=<puerto>`. Si el PHP portable requiere
bibliotecas adicionales, agrega su `LD_LIBRARY_PATH` a `env`.

Genera el token sin imprimirlo y guárdalo en el archivo privado:

```sh
python3 - <<'PY'
import json, secrets
from pathlib import Path
path = Path('/tmp/nexus-e1-sandbox.json')
config = json.loads(path.read_text())
config['auth_token'] = secrets.token_hex(32)
path.write_text(json.dumps(config, indent=2) + '\n')
path.chmod(0o600)
PY
```

El `php.ini` de pruebas debe cargar las extensiones disponibles para ese mismo PHP
en este orden cuando sean compartidas: `pdo`, `mysqlnd`, `pdo_mysql`; también
`mbstring` y `ctype`. Adapta `extension_dir` y omite los módulos ya compilados en
el binario. No necesitas `mysqli`. Configura además:

```ini
output_buffering=4096
session.save_path=/tmp/nexus-e1-sessions
display_errors=Off
log_errors=On
error_log=/tmp/nexus-e1-php-errors.log
```

El siguiente lanzador verifica el aislamiento, crea datos ficticios, guarda los
identificadores reales en `config.fixtures` y arranca el servidor en loopback. Lee
las credenciales desde el JSON y las transmite como entorno, nunca como argumentos.
El router rechaza un archivo de configuración dentro del repositorio, permisos
públicos, tokens de ejemplo, discrepancias de identidad o usuarios ajenos al fixture.

```sh
SMARTCELL_NEXUS_TEST_CONFIG=/tmp/nexus-e1-sandbox.json python3 - <<'PY'
import json, os, subprocess
from pathlib import Path
from urllib.parse import urlsplit

root = Path.cwd()
path = Path(os.environ['SMARTCELL_NEXUS_TEST_CONFIG']).resolve()
assert path.stat().st_mode & 0o077 == 0
config = json.loads(path.read_text())
env = os.environ.copy()
env.update({str(k): str(v) for k, v in config['env'].items()})
env['SMARTCELL_NEXUS_TEST_CONFIG'] = str(path)
env['PHPRC'] = config['php_ini']
php = [config['php_binary'], '-c', config['php_ini']]
fixture = str(root / 'tests/nexus_inventory_fixture.php')
subprocess.run(php + [fixture, 'verify'], input='{}', text=True,
               stdout=subprocess.DEVNULL, env=env, check=True)
seed = subprocess.run(php + [fixture, 'seed'], input='{}', text=True,
                      capture_output=True, env=env, check=True)
config['fixtures'] = json.loads(seed.stdout)
path.write_text(json.dumps(config, indent=2) + '\n')
path.chmod(0o600)
url = urlsplit(config['base_url'])
assert url.scheme == 'http' and url.hostname == '127.0.0.1' and url.port
assert not url.path.strip('/') and not url.username and not url.password
os.execve(config['php_binary'], php + ['-S', f'127.0.0.1:{url.port}', '-t', str(root),
          str(root / 'tests/nexus_inventory_router.php')], env)
PY
```

En otra terminal, desde la raíz del repositorio:

```sh
python3 tests/nexus_inventory_api.py --config /tmp/nexus-e1-sandbox.json
```

La suite obtiene sus sesiones mediante `GET /__nexus_test_session?role=<rol>`,
protegido con `X-Nexus-Test-Token`, y conserva las cookies y el token CSRF. Los roles
admitidos son `admin`, `worker` y `tecnico_vendedor`. Los productos y operaciones
generados por las pruebas permanecen únicamente en la base ficticia. Detén PHP con
`Ctrl+C`; elimina después solo los recursos temporales de esta instancia aislada.

Las suites originales `tests/vouchers_test.php`, `tests/reparacion_qr_test.php` y
`tests/reparacion_tecnicos_test.php` pueden usar el mismo esquema ficticio y las
variables `SMARTCELL_*`; ejecútalas con el mismo PHP, `PHPRC` y entorno privado del
lanzador para que los subprocesos de concurrencia hereden extensiones y puerto.

## Navegador y continuidad

`tests/nexus_inventory_browser.cjs` usa Playwright/Chromium disponibles en el
entorno de QA. No se añadió una dependencia de ejecución al ERP. Señala un directorio
de evidencias fuera del repositorio y una caché local de las mismas bibliotecas
públicas originales: `tailwind.js`, `lucide.js`, `sweetalert2.js`, `chart.js`,
`jsbarcode.js`, `qrcode.js` y `jszip.js`. No son respuestas simuladas de las APIs.

```sh
NEXUS_SANDBOX_CONFIG=/tmp/nexus-e1-sandbox.json \
NEXUS_EVIDENCE_DIR=/tmp/nexus-e1-evidencias \
NEXUS_VENDOR_DIR=/tmp/smartcell-nexus-vendor \
NEXUS_CHECK_MODE=flows node tests/nexus_inventory_browser.cjs
```

Modos disponibles: `geometry`, `flows`, `failures`, `presentation`, `metrics` y
`all`. `geometry` comprueba pantallas, roles y anchos; `flows` realiza escrituras
ficticias. `metrics` necesita una segunda instancia de referencia en el puerto
34044. El modo `all` agrupa las comprobaciones salvo esa comparación de recursos.
Los archivos `*-progress.json` conservan avances con estado `PARTIAL`; no prueban
que el recorrido haya terminado. Solo el reporte final `*-browser.json` con
`PASS` acredita el modo ejecutado. Revisa su alcance, especialmente si se usó
`NEXUS_ONLY_MODULES` o `NEXUS_EXISTING_PRODUCT`.

La sesión interrumpida dejó aprobados APIs, regresiones, geometría, presentación,
fallas controladas y el tramo final Ubicaciones/Etiquetas. **No dejó un PASS
integral de los seis flujos**. Al retomar, ejecuta primero ese pendiente en una
base nuevamente aislada; no repitas las suites aprobadas salvo cambios o fallos
que lo justifiquen. La lectura Excel también queda pendiente por bloqueo del CDN.

El router reutilizable de este directorio recibió verificación de sintaxis y
guardas HTTP sin BD. Su sesión válida con el fixture debe comprobarse al recrear
el sandbox; las pruebas anteriores utilizaron el router efímero original.
