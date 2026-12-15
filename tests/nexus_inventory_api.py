#!/usr/bin/env python3
"""Pruebas reales de inventario contra una instalación local y ficticia.

Uso: python3 tests/nexus_inventory_api.py [--config /tmp/nexus-e1-sandbox.json]

Requiere el router temporal autenticado del sandbox y el fixture CLI protegido.
No importa datos del volcado, no modifica arquitectura ni accede a producción.
El archivo de configuración debe ser privado y señalar una base con el prefijo
smartcell_test_nexus_e1_ en 127.0.0.1, usando un puerto explícito.

Limitaciones previas del backend, fuera del alcance de esta entrega de interfaz:
reparacion_repuestos.php no valida CSRF; compras puede calcular incorrectamente
status al sumar stock y la anulación omite stock_resultante/reference_id.
No se afirman comportamientos corregidos para esos defectos conocidos.
"""

import argparse
import http.cookiejar
import json
import os
from pathlib import Path
import secrets
import stat
import subprocess
import sys
import unittest
import urllib.error
import urllib.parse
import urllib.request


ROOT = Path(__file__).resolve().parents[1]
CONFIG = None


def read_config(path):
    path = Path(path)
    if path.stat().st_mode & (stat.S_IRWXG | stat.S_IRWXO):
        raise ValueError("La configuración debe tener permisos privados (chmod 600).")
    config = json.loads(path.read_text(encoding="utf-8"))
    env = config.get("env", {})
    env = {**{k: v for k, v in config.items() if k.startswith(("DB_LOCAL_", "SMARTCELL_"))}, **env}
    if env.get("DB_LOCAL_HOST") != "127.0.0.1":
        raise ValueError("Solo se permite una BD aislada en 127.0.0.1.")
    if not str(env.get("DB_LOCAL_NAME", "")).startswith("smartcell_test_nexus_e1_"):
        raise ValueError("El nombre de la BD no tiene el prefijo obligatorio de pruebas.")
    if not 1024 < int(env.get("DB_LOCAL_PORT", 0)) < 65536:
        raise ValueError("La BD de pruebas necesita un puerto local explícito y no privilegiado.")
    url = urllib.parse.urlsplit(config.get("base_url", ""))
    if url.scheme != "http" or url.hostname != "127.0.0.1" or not url.port or url.username or url.password:
        raise ValueError("El servidor HTTP de pruebas debe estar en http://127.0.0.1:<puerto>.")
    if not config.get("auth_token") or not config.get("php_binary") or not config.get("php_ini"):
        raise ValueError("Falta la autenticación temporal o el ejecutable/configuración PHP.")
    config["env"] = env
    config["base_url"] = config["base_url"].rstrip("/")
    return config


def fixture(action, payload=None):
    env = os.environ.copy()
    env.update({str(k): str(v) for k, v in CONFIG["env"].items()})
    env["PHPRC"] = str(CONFIG["php_ini"])
    # No pasar secretos como argumentos del proceso ni imprimir su entorno.
    result = subprocess.run(
        [CONFIG["php_binary"], "-c", CONFIG["php_ini"],
         str(ROOT / "tests/nexus_inventory_fixture.php"), action],
        input=json.dumps(payload or {}), text=True, capture_output=True,
        env=env, cwd=ROOT, timeout=30,
    )
    if result.returncode:
        raise RuntimeError("El fixture protegido falló; revisar su registro local privado.")
    try:
        response = json.loads(result.stdout)
    except json.JSONDecodeError as exc:
        raise RuntimeError("El fixture no devolvió un documento JSON válido.") from exc
    if response.get("status") == "error":
        raise RuntimeError("El fixture rechazó la operación de pruebas.")
    return response


class Client:
    def __init__(self, role=None):
        self.cookies = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(self.cookies)
        )
        self.csrf = None
        if role:
            status, result, _ = self.request(
                "GET", "/__nexus_test_session?role=" + role,
                headers={"X-Nexus-Test-Token": CONFIG["auth_token"]},
            )
            if status != 200 or not result.get("csrf_token"):
                raise RuntimeError("No se pudo iniciar la sesión ficticia protegida.")
            self.csrf = result["csrf_token"]

    def request(self, method, path, data=None, csrf=True, headers=None):
        request_headers = {"Accept": "application/json"}
        if headers:
            request_headers.update(headers)
        if self.csrf and csrf:
            request_headers["X-CSRF-Token"] = self.csrf
        body = None
        if data is not None:
            body = json.dumps(data).encode("utf-8")
            request_headers["Content-Type"] = "application/json"
        request = urllib.request.Request(
            CONFIG["base_url"] + path, data=body, headers=request_headers, method=method
        )
        try:
            response = self.opener.open(request, timeout=20)
        except urllib.error.HTTPError as exc:
            response = exc
        with response:
            raw = response.read()
            try:
                result = json.loads(raw)
            except (json.JSONDecodeError, UnicodeDecodeError) as exc:
                raise AssertionError(f"{method} {path}: respuesta HTTP {response.code} sin JSON válido") from exc
            return response.code, result, response.headers


class InventoryAPI(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        fixture("verify")
        seeded = fixture("seed")
        cls.ids = seeded.get("ids", seeded.get("data", seeded))
        cls.admin = Client("admin")
        cls.worker = Client("worker")
        cls.technician = Client("tecnico_vendedor")
        cls.anonymous = Client()

    def call(self, method, path, data=None, expected=200, client=None, **kwargs):
        status, result, headers = (client or self.admin).request(method, path, data, **kwargs)
        self.assertEqual(status, expected, f"{method} {path}: código HTTP inesperado")
        self.assertEqual(result.get("status"), "ok" if expected < 400 else "error")
        return result, headers

    def inspect(self, product_ids=(), purchase_ids=()):
        return fixture("inspect", {"product_ids": list(product_ids), "purchase_ids": list(purchase_ids)})

    def product(self, quantity=10, category="Accesorios", **extra):
        code = "TSTNEX-" + secrets.token_hex(6).upper()
        payload = dict(code=code, name="Producto ficticio " + code, category=category,
                       quantity=quantity, cost_price=20, sale_price=35)
        payload.update(extra)
        self.call("POST", "/api/productos.php", payload)
        rows = self.call("GET", "/api/productos.php")[0]["data"]
        return next(row for row in rows if row["code"] == code)

    def spare(self, quantity=8, minimum=3):
        payload = dict(action="crear", code="TSTNEX-RP-" + secrets.token_hex(5).upper(),
                       name="Pantalla ficticia", quantity=quantity, min_stock=minimum,
                       cost_price=10, sale_price=20)
        result, _ = self.call("POST", "/api/reparacion_repuestos.php", payload)
        return int(result["id"]), payload

    def state(self, product_id):
        snapshot = self.inspect([product_id])
        product = next(p for p in snapshot["products"] if int(p["id"]) == product_id)
        moves = [m for m in snapshot["movements"] if int(m["product_id"]) == product_id]
        return product, moves

    def test_01_authentication_permissions_and_csrf(self):
        for path in ("productos", "kardex", "compras", "locations", "reparacion_repuestos"):
            with self.subTest(anonymous=path):
                self.call("GET", f"/api/{path}.php", expected=401, client=self.anonymous)
        for path in ("productos", "kardex", "compras", "locations"):
            with self.subTest(worker_write=path):
                self.call("POST", f"/api/{path}.php", {}, expected=403, client=self.worker)
            with self.subTest(csrf=path):
                self.call("POST", f"/api/{path}.php", {}, expected=403, csrf=False)
        self.call("GET", "/api/reparacion_repuestos.php", expected=403, client=self.worker)
        product = self.product()
        worker_rows = self.call("GET", "/api/productos.php", client=self.worker)[0]["data"]
        row = next(row for row in worker_rows if int(row["id"]) == int(product["id"]))
        self.assertNotIn("cost_price", row)

    def test_02_product_create_edit_history_and_soft_delete(self):
        product = self.product(quantity=10)
        pid = int(product["id"])
        state, moves = self.state(pid)
        self.assertEqual(int(state["quantity"]), 10)
        self.assertEqual(len(moves), 1)
        self.assertEqual((moves[0]["reason"], int(moves[0]["quantity"])), ("stock_inicial", 10))
        self.call("PUT", "/api/productos.php", dict(
            id=pid, name="Producto ficticio editado", category="Accesorios",
            cost_price=21, sale_price=36, min_stock=3))
        history = self.call("GET", f"/api/producto_precios.php?product_id={pid}")[0]["data"]
        self.assertEqual(len(history), 1)
        for key, expected in (("old_cost", 20), ("new_cost", 21), ("old_sale", 35), ("new_sale", 36)):
            self.assertEqual(float(history[0][key]), expected)
        minimums = self.call("GET", "/api/producto_stock_minimo.php")[0]["data"]
        self.assertEqual(minimums[str(pid)], 3)
        self.call("DELETE", f"/api/productos.php?id={pid}")
        rows = self.call("GET", "/api/productos.php")[0]["data"]
        self.assertNotIn(pid, [int(row["id"]) for row in rows])
        state, after_moves = self.state(pid)
        self.assertIsNotNone(state["deleted_at"])
        self.assertEqual(len(after_moves), len(moves))

    def test_03_invalid_products_do_not_create_rows(self):
        for payload in (
            dict(name="", sale_price=10),
            dict(name="Producto ficticio inválido", sale_price=0),
            dict(name="Producto ficticio inválido", sale_price=10, image_url="javascript:alert(1)"),
        ):
            with self.subTest(validation=tuple(payload)):
                self.call("POST", "/api/productos.php", payload, expected=422)

    def test_04_kardex_stock_and_failed_movements_are_atomic(self):
        pid = int(self.product(quantity=10)["id"])
        for movement, quantity, reason, expected_stock in (
            ("entrada", 2, "ajuste_positivo", 12),
            ("salida", 8, "ajuste_negativo", 4),
        ):
            result, _ = self.call("POST", "/api/kardex.php", dict(
                product_id=pid, type=movement, quantity=quantity, reason=reason))
            self.assertEqual(int(result["new_stock"]), expected_stock)
        before, before_moves = self.state(pid)
        self.assertEqual(before["status"], "STOCK_BAJO")
        self.call("POST", "/api/kardex.php", dict(
            product_id=pid, type="salida", quantity=5, reason="ajuste_negativo"), expected=422)
        self.call("POST", "/api/kardex.php", dict(
            product_id=pid, type="entrada", quantity=1, reason="uso_tecnico"), expected=422)
        self.call("POST", "/api/kardex.php", dict(
            product_id=999999999, type="entrada", quantity=1, reason="ajuste_positivo"), expected=404)
        after, after_moves = self.state(pid)
        self.assertEqual(int(after["quantity"]), int(before["quantity"]))
        self.assertEqual([m["id"] for m in after_moves], [m["id"] for m in before_moves])
        self.assertEqual(sorted(int(m["stock_resultante"]) for m in after_moves), [4, 10, 12])

    def test_05_spares_validation_low_stock_and_audit(self):
        pid, payload = self.spare()
        self.call("POST", "/api/reparacion_repuestos.php", payload, expected=422)
        for quantity in (9, 1.5, "2abc", 0):
            with self.subTest(quantity=quantity):
                self.call("POST", "/api/reparacion_repuestos.php", dict(
                    action="salida", product_id=pid, quantity=quantity, reason="ajuste_negativo"), expected=422)
        self.assertEqual(int(self.state(pid)[0]["quantity"]), 8)
        self.call("POST", "/api/reparacion_repuestos.php", dict(
            action="entrada", product_id=pid, quantity=2, reason="ajuste_positivo"))
        self.call("POST", "/api/reparacion_repuestos.php", dict(
            action="salida", product_id=pid, quantity=7, reason="ajuste_negativo"))
        rows = self.call("GET", "/api/reparacion_repuestos.php?action=repuestos")[0]["data"]
        row = next(row for row in rows if int(row["id"]) == pid)
        self.assertTrue(row["bajo"])
        self.assertEqual(int(row["quantity"]), 3)
        tech_rows = self.call("GET", "/api/reparacion_repuestos.php", client=self.technician)[0]["data"]
        self.assertNotIn("cost_price", next(row for row in tech_rows if int(row["id"]) == pid))
        moves = self.call("GET", f"/api/reparacion_repuestos.php?action=movimientos&product_id={pid}")[0]["data"]
        self.assertEqual(len(moves), 3)
        self.assertEqual(sorted(int(m["stock_resultante"]) for m in moves), [3, 8, 10])

    def test_06_repair_spare_consumption_return_and_closed_order(self):
        pid, _ = self.spare(quantity=6)
        repair = int(self.ids["repair_id"])
        delivered = int(self.ids["delivered_repair_id"])
        result, _ = self.call("POST", "/api/reparacion_repuestos.php", dict(
            action="usar", repair_id=repair, product_id=pid, quantity=2))
        self.assertEqual(int(result["stock"]), 4)
        order = self.call("GET", f"/api/reparacion_repuestos.php?action=orden&repair_id={repair}")[0]["data"]
        part = next(p for p in order["repuestos"] if int(p["product_id"]) == pid)
        self.assertEqual(float(part["unit_cost"]), 10)
        tech_order = self.call("GET", f"/api/reparacion_repuestos.php?action=orden&repair_id={repair}",
                               client=self.technician)[0]["data"]
        self.assertNotIn("unit_cost", next(p for p in tech_order["repuestos"] if int(p["product_id"]) == pid))
        result, _ = self.call("POST", "/api/reparacion_repuestos.php", dict(action="quitar", part_id=int(part["id"])))
        self.assertEqual(int(result["stock"]), 6)
        self.call("POST", "/api/reparacion_repuestos.php", dict(action="quitar", part_id=int(part["id"])), expected=404)
        self.call("POST", "/api/reparacion_repuestos.php", dict(
            action="usar", repair_id=delivered, product_id=pid, quantity=1), expected=422)
        state, moves = self.state(pid)
        self.assertEqual(int(state["quantity"]), 6)
        self.assertEqual(len(moves), 3)
        self.assertTrue(any(m["reason"] == "uso_tecnico" and int(m["reference_id"]) == repair for m in moves))

    def test_07_purchase_idempotency_and_annulment(self):
        pid = int(self.product(quantity=6)["id"])
        data = dict(supplier_name="Proveedor ficticio NEXUS", items=[dict(product_id=pid, quantity=4, unit_price=22)])
        headers = {"X-Idempotency-Key": "nexus-" + secrets.token_hex(12)}
        first, _ = self.call("POST", "/api/compras.php", data, headers=headers)
        purchase = int(first["purchase_id"])
        second, response_headers = self.call("POST", "/api/compras.php", data, headers=headers)
        self.assertEqual(int(second["purchase_id"]), purchase)
        self.assertEqual(response_headers.get("X-Idempotency-Cache"), "HIT")
        state, moves = self.state(pid)
        self.assertEqual(int(state["quantity"]), 10)
        self.assertEqual(float(state["cost_price"]), 22)
        purchase_moves = [m for m in moves if m["reason"] == "compra"]
        self.assertEqual(len(purchase_moves), 1)
        self.assertEqual(int(purchase_moves[0]["reference_id"]), purchase)
        self.assertEqual(int(purchase_moves[0]["stock_resultante"]), 10)
        self.call("DELETE", f"/api/compras.php?id={purchase}")
        self.assertEqual(int(self.state(pid)[0]["quantity"]), 6)
        self.call("DELETE", f"/api/compras.php?id={purchase}", expected=404)
        self.assertEqual(int(self.state(pid)[0]["quantity"]), 6)
        listed = self.call("GET", "/api/compras.php")[0]["data"]
        self.assertNotIn(purchase, [int(p["id"]) for p in listed])

    def test_08_purchase_partial_failure_rolls_back_and_releases_lock(self):
        pid = int(self.product(quantity=7)["id"])
        before = self.inspect([pid])
        headers = {"X-Idempotency-Key": "nexus-rollback-" + secrets.token_hex(10)}
        data = dict(supplier_name="Proveedor ficticio rollback", items=[
            dict(product_id=pid, quantity=2, unit_price=15),
            dict(product_id=999999999, quantity=1, unit_price=1)])
        self.call("POST", "/api/compras.php", data, expected=422, headers=headers)
        after = self.inspect([pid])
        self.assertEqual(after["purchase_count"], before["purchase_count"])
        self.assertEqual(int(after["products"][0]["quantity"]), 7)
        self.assertEqual(after["movements"], before["movements"])
        data["items"].pop()
        purchase = self.call("POST", "/api/compras.php", data, headers=headers)[0]["purchase_id"]
        self.assertEqual(int(self.state(pid)[0]["quantity"]), 9)
        self.call("DELETE", f"/api/compras.php?id={purchase}")
        self.assertEqual(int(self.state(pid)[0]["quantity"]), 7)

    def test_09_purchase_annulment_insufficient_stock_is_atomic(self):
        first = int(self.product(quantity=1)["id"])
        second = int(self.product(quantity=0)["id"])
        purchase = self.call("POST", "/api/compras.php", dict(
            supplier_name="Proveedor ficticio anulación", items=[
                dict(product_id=first, quantity=3, unit_price=12),
                dict(product_id=second, quantity=3, unit_price=12)]),
            headers={"X-Idempotency-Key": "nexus-annul-" + secrets.token_hex(10)})[0]["purchase_id"]
        self.call("POST", "/api/kardex.php", dict(
            product_id=second, type="salida", quantity=2, reason="ajuste_negativo"))
        before = self.inspect([first, second], [purchase])
        self.call("DELETE", f"/api/compras.php?id={purchase}", expected=409)
        after = self.inspect([first, second], [purchase])
        self.assertEqual(after["products"], before["products"])
        self.assertEqual(after["movements"], before["movements"])
        self.assertEqual(after["purchases"], before["purchases"])
        self.call("POST", "/api/kardex.php", dict(
            product_id=second, type="entrada", quantity=2, reason="ajuste_positivo"))
        self.call("DELETE", f"/api/compras.php?id={purchase}")
        self.assertEqual(int(self.state(first)[0]["quantity"]), 1)
        self.assertEqual(int(self.state(second)[0]["quantity"]), 0)

    def test_10_locations_lifecycle_and_active_filter(self):
        name = "Almacén ficticio " + secrets.token_hex(6)
        location = int(self.call("POST", "/api/locations.php", dict(
            name=name, address="Dirección ficticia", contact_name="Contacto de prueba", is_active=1))[0]["id"])
        rows = self.call("GET", "/api/locations.php")[0]["data"]
        self.assertIn(location, [int(row["id"]) for row in rows])
        self.call("PUT", "/api/locations.php", dict(id=location, is_active=0))
        active = self.call("GET", "/api/locations.php")[0]["data"]
        self.assertNotIn(location, [int(row["id"]) for row in active])
        all_rows = self.call("GET", "/api/locations.php?all=1")[0]["data"]
        self.assertEqual(next(row for row in all_rows if int(row["id"]) == location)["status"], "inactivo")
        self.call("PUT", "/api/locations.php", dict(id=location, status="activo"))
        self.call("DELETE", f"/api/locations.php?id={location}")
        all_rows = self.call("GET", "/api/locations.php?all=1")[0]["data"]
        self.assertNotIn(location, [int(row["id"]) for row in all_rows])


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--config", default="/tmp/nexus-e1-sandbox.json")
    args, unittest_args = parser.parse_known_args()
    try:
        CONFIG = read_config(args.config)
    except (OSError, ValueError, TypeError) as exc:
        # No volcar el JSON, sus valores de entorno ni tokens.
        print("Configuración de sandbox ausente, inválida o insegura.", file=sys.stderr)
        sys.exit(2)
    unittest.main(argv=[sys.argv[0], "-v", *unittest_args])
