"""Run 2FA end-to-end against a disposable local MySQL database and authenticated TLS SMTP.

Set VIORA_QA_PHP, VIORA_QA_MYSQL and VIORA_QA_DB_PORT for your local executables.
Requires pymysql, cryptography, aiosmtpd, requests and Playwright (Chromium).
"""
import asyncio
import base64
import concurrent.futures
import contextlib
import datetime
import email
import http.client
import http.server
import ipaddress
import json
import os
from pathlib import Path
import re
import secrets
import socket
import ssl
import subprocess
import threading
import time

from aiosmtpd.controller import Controller
from aiosmtpd.smtp import AuthResult
from cryptography import x509
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import rsa
from cryptography.x509.oid import NameOID
from playwright.sync_api import sync_playwright
import pymysql
import requests

ROOT = Path(__file__).resolve().parents[1]
ART = ROOT / "deployment" / "2fa-evidencias"
ART.mkdir(exist_ok=True)
WORK = ROOT / ".cache" / "2fa-qa"
WORK.mkdir(parents=True, exist_ok=True)
DB_PORT = int(os.environ.get("VIORA_QA_DB_PORT", "13318"))
DB = "viora_2fa_qa_" + secrets.token_hex(4)
PHP = Path(os.environ.get("VIORA_QA_PHP", ROOT / ".cache/php83/php.exe"))
MYSQL = Path(os.environ.get("VIORA_QA_MYSQL", ROOT / ".cache/mysql8046/mysql-8.0.46-winx64/bin/mysql.exe"))
PHP_ARGS = [str(PHP), "-n", "-d", f"extension_dir={PHP.parent / 'ext'}"]
for extension in ("mysqli", "mbstring", "openssl", "curl", "fileinfo", "zip", "gd"):
    PHP_ARGS += ["-d", f"extension={extension}"]
ENV = dict(os.environ, DB_HOST="127.0.0.1", DB_PORT=str(DB_PORT), DB_USER="root",
           DB_PASSWORD="", DB_SOCKET="", DB_NAME=DB, DB_SESSION_ENABLED="true",
           ECF_ENABLED="false", VIORA_2FA_KEY=base64.b64encode(secrets.token_bytes(32)).decode(),
           VIORA_SMTP_HOST="127.0.0.1", VIORA_SMTP_PORT="587", VIORA_SMTP_USER="viora-qa",
           VIORA_SMTP_PASSWORD=secrets.token_hex(18), VIORA_SMTP_FROM="viora@example.test")
PASSWORD = secrets.token_urlsafe(18)
RESULTS = []
MESSAGES = {}
FAIL = set()


def check(name, condition):
    assert condition, name
    RESULTS.append(name)
    print(f"OK {name}", flush=True)


def mysql(source):
    subprocess.run([str(MYSQL), "-h", "127.0.0.1", "-P", str(DB_PORT), "-uroot",
                    "--default-character-set=utf8mb4", DB], input=source, check=True)


def php(script, *args):
    return subprocess.check_output([*PHP_ARGS, script, *args], env=ENV, cwd=ROOT)


def certificate():
    key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
    name = x509.Name([x509.NameAttribute(NameOID.COMMON_NAME, "localhost")])
    now = datetime.datetime.now(datetime.timezone.utc)
    cert = (x509.CertificateBuilder().subject_name(name).issuer_name(name)
            .public_key(key.public_key()).serial_number(x509.random_serial_number())
            .not_valid_before(now - datetime.timedelta(minutes=5)).not_valid_after(now + datetime.timedelta(days=1))
            .add_extension(x509.SubjectAlternativeName([x509.IPAddress(ipaddress.ip_address("127.0.0.1"))]), critical=False)
            .add_extension(x509.BasicConstraints(ca=True, path_length=0), critical=True)
            .sign(key, hashes.SHA256()))
    cert_path = WORK / "cert.pem"
    key_path = WORK / "key.pem"
    cert_path.write_bytes(cert.public_bytes(serialization.Encoding.PEM))
    key_path.write_bytes(key.private_bytes(serialization.Encoding.PEM, serialization.PrivateFormat.PKCS8,
                                           serialization.NoEncryption()))
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.load_cert_chain(cert_path, key_path)
    return cert_path, context


class Inbox:
    async def handle_DATA(self, server, session, envelope):
        address = envelope.rcpt_tos[0]
        if address in FAIL:
            return "451 Servicio de prueba no disponible"
        msg = email.message_from_bytes(envelope.original_content)
        body = msg.get_payload(decode=True).decode("utf-8")
        code = re.search(r"(?<!\d)\d{6}(?!\d)", body).group()
        MESSAGES.setdefault(address, []).append((code, msg["Subject"], body))
        return "250 Entrega de prueba aceptada"


class Proxy(http.server.BaseHTTPRequestHandler):
    def do_GET(self):
        self.forward()

    def do_POST(self):
        self.forward()

    def log_message(self, *args):
        pass

    def forward(self):
        size = int(self.headers.get("Content-Length", 0))
        connection = http.client.HTTPConnection("127.0.0.1", self.server.backend, timeout=25)
        connection.request(self.command, self.path, self.rfile.read(size),
                           {key: val for key, val in self.headers.items() if key.lower() != "connection"})
        response = connection.getresponse()
        data = response.read()
        self.send_response(response.status)
        for name, value in response.getheaders():
            if name.lower() not in ("connection", "server", "date", "content-length", "transfer-encoding"):
                self.send_header(name, value)
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)
        connection.close()


def wait_for(port):
    for _ in range(80):
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=.25):
                return
        except OSError:
            time.sleep(.1)
    raise RuntimeError(f"Puerto QA no disponible: {port}")


def request(browser, path, form=None, instance=0):
    url = f"https://127.0.0.1:{8447 + instance}{path}"
    response = (browser.get(url, allow_redirects=False, timeout=45) if form is None
                else browser.post(url, data=form, allow_redirects=False, timeout=45))
    assert response.status_code < 500, f"Respuesta {response.status_code} en {path}: {response.text[:150]}"
    return response


def token(response):
    return re.search(r'name="csrf_2fa" value="([a-f0-9]{64})"', response.text).group(1)


def login(browser, username, password=PASSWORD):
    csrf = token(request(browser, LOGIN))
    return request(browser, "/login/procesar_login.php", dict(username=username, password=password, csrf_2fa=csrf))


def form(browser, path, action, instance=0, **fields):
    csrf = token(request(browser, path, instance=instance))
    return request(browser, path, dict(csrf_2fa=csrf, accion=action, **fields), instance=instance)


def code(address):
    return MESSAGES[address][-1][0]


def wrong(address):
    return "000000" if code(address) != "000000" else "111111"


def query(sql, params=()):
    with CONN.cursor() as cursor:
        cursor.execute(sql, params)
        if cursor.description:
            return cursor.fetchall()
        return cursor.lastrowid


def move_clock(uid, seconds):
    query("UPDATE usuario_2fa_desafio SET generado_en=generado_en-%s, vence_en=vence_en-%s WHERE usuario_id=%s",
          (seconds, seconds, uid))


def seed_user(role, username, address, pending=False):
    rid = query("SELECT id_roles FROM role WHERE nombre=%s", (role,))[0][0]
    pid = query("INSERT INTO persona(nombres,apellidos,cedula,correo) VALUES ('Cuenta','QA',%s,%s)",
                (username, address))
    state = "Pendiente de pago" if pending else "Activo"
    uid = query("INSERT INTO usuario(nombre,usuario,clave,id_rol,persona_id,estado_cuenta,activo) "
                "VALUES (%s,%s,%s,%s,%s,%s,%s)", (f"{role} QA", username, HASH, rid, pid, state, not pending))
    if role == "Cliente" and not pending:
        query("INSERT INTO suscripcion(usuario_id,estado,paypal_subscription_id) VALUES (%s,'Activo',%s)",
              (uid, f"I-2FA-{uid}"))
    return uid


def capture(path, browser, filename, width, height):
    args = {}
    if executable := os.environ.get("VIORA_QA_CHROMIUM"):
        args["executable_path"] = executable
    with sync_playwright() as pw:
        chromium = pw.chromium.launch(**args)
        context = chromium.new_context(ignore_https_errors=True, viewport={"width": width, "height": height})
        context.add_cookies([dict(name=c.name, value=c.value, domain="127.0.0.1", path="/", secure=True)
                             for c in browser.cookies])
        page = context.new_page()
        response = page.goto(f"https://127.0.0.1:8447{path}", wait_until="load")
        assert response.ok and page.locator("h1").count() > 0
        if path == VERIFY:
            page.locator("#codigo").wait_for()
        # Avoid consuming transient UI messages in functional assertions.
        page.screenshot(path=ART / filename, full_page=True)
        chromium.close()


LOGIN = "/login/login.php"
VERIFY = "/login/verificar_2fa.php"
SECURITY = "/configuracion/seguridad.php"
ADMIN = "/login/principal.php"
CLIENT = "/mantenimientos/catalogo.php"
AUDIT = "/configuracion/auditoria.php"
ADMIN_EMAIL = "admin.qa@example.test"
CLIENT_EMAIL = "cliente.qa@example.test"


def run(cert_path):
    def browser():
        session = requests.Session()
        session.verify = str(cert_path)
        session.trust_env = False
        return session

    admin, client, guest = browser(), browser(), browser()
    check("Configuración y verificación exigen la sesión correspondiente",
          request(guest, SECURITY).status_code == 302 and request(guest, VERIFY).status_code == 302)
    check("Se rechazan credenciales inválidas",
          "invalid_credentials" in login(guest, "admin-qa", "incorrecta").headers["Location"])
    check("Administrador sin 2FA llega al panel",
          login(admin, "admin-qa").headers["Location"] == "principal.php" and request(admin, ADMIN).ok)
    check("Cliente sin 2FA accede con su correo registrado",
          login(client, CLIENT_EMAIL).headers["Location"].endswith("catalogo.php") and request(client, CLIENT).ok)
    check("La cuenta pendiente sigue hacia el flujo de PayPal",
          login(guest, "paypal-qa").headers["Location"] == "suscripcion.php")
    registration = browser()
    register_page = request(registration, "/login/registro.php")
    register_token = re.search(r'name="csrf"\s+value="([^"]+)"', register_page.text).group(1)
    registered = request(registration, "/login/guardar_registro.php", dict(
        csrf=register_token, nombres="Registro", apellidos="QA", cedula="997-0000051-0",
        correo="registro.qa@example.test", telefono="809-000-0000", direccion="Prueba VIORA",
        usuario="registro-qa", clave=PASSWORD, confirmar_clave=PASSWORD, terminos="on"))
    check("Registro real crea una cuenta pendiente y conserva el flujo PayPal",
          registered.headers.get("Location") == "suscripcion.php"
          and query("SELECT estado_cuenta FROM usuario WHERE usuario='registro-qa'") == (("Pendiente de pago",),)
          and request(registration, "/login/verificar_suscripcion.php", dict(subscriptionID="I-QA")).status_code == 403)
    check("Cliente sin acceso al historial de auditoría", request(client, AUDIT).status_code == 403)
    check("Cookie segura en HTTPS", all(option in request(browser(), LOGIN).headers["Set-Cookie"].lower()
          for option in ("secure", "httponly", "samesite=lax")))
    capture(SECURITY, admin, "configuracion-administrador.png", 1280, 800)
    check("Configuración rechaza solicitudes sin CSRF",
          request(admin, SECURITY, dict(accion="iniciar", clave=PASSWORD)).status_code == 403)
    form(admin, SECURITY, "iniciar", clave="incorrecta")
    check("Activación exige contraseña vigente", "contraseña no coincide" in request(admin, SECURITY).text)
    form(admin, SECURITY, "iniciar", clave=PASSWORD)
    msg = MESSAGES[ADMIN_EMAIL][-1]
    check("PHPMailer entrega código por SMTP autenticado con TLS",
          "VIORA" in msg[1] and "Administrador QA" in msg[2] and "cinco minutos" in msg[2] and "Si no solicitaste" in msg[2])
    check("La preferencia sigue desactivada al pedir el código",
          not query("SELECT habilitado FROM usuario_2fa WHERE usuario_id=%s", (ADMIN_ID,)))
    check("Activación válida desde el segundo proceso",
          form(admin, SECURITY, "verificar", instance=1, codigo=code(ADMIN_EMAIL)).status_code == 303
          and query("SELECT habilitado FROM usuario_2fa WHERE usuario_id=%s", (ADMIN_ID,)) == ((1,),))
    check("Se muestra el estado activo y la fecha",
          "Activada" in request(admin, SECURITY).text and "República Dominicana" in request(admin, SECURITY).text)
    form(client, SECURITY, "iniciar", clave=PASSWORD)
    form(client, SECURITY, "verificar", instance=1, codigo=code(CLIENT_EMAIL))
    check("Cliente puede activar la verificación",
          query("SELECT habilitado FROM usuario_2fa WHERE usuario_id=%s", (CLIENT_ID,)) == ((1,),))
    capture(SECURITY, client, "configuracion-cliente.png", 1280, 800)
    request(admin, "/login/logout.php")
    request(client, "/login/logout.php")

    move_clock(ADMIN_ID, 61)
    no_csrf = request(guest, "/login/procesar_login.php", dict(username="admin-qa", password=PASSWORD))
    check("Primer envío protegido por CSRF cuando la cuenta usa 2FA", no_csrf.status_code == 403)
    start = login(admin, ADMIN_EMAIL)
    check("2FA exige segundo paso y deja los módulos protegidos inaccesibles",
          start.headers["Location"] == "verificar_2fa.php"
          and all(request(admin, path, instance=1).status_code == 302 for path in (ADMIN, CLIENT, AUDIT, SECURITY)))
    pending_sid = admin.cookies["VIORASID"]
    page = request(admin, VERIFY, instance=1)
    current = code(ADMIN_EMAIL)
    check("Correo enmascarado, contador y código ausente en HTML",
          "a•••@example.test" in page.text and "Tiempo restante" in page.text and current not in page.text)
    capture(VERIFY, admin, "verificacion-movil.png", 390, 844)
    capture(VERIFY, admin, "verificacion-escritorio.png", 1280, 800)
    check("Reenvío bloqueado durante la espera",
          form(admin, VERIFY, "reenviar", instance=1).status_code == 303
          and "Espera 60 segundos" in request(admin, VERIFY).text and code(ADMIN_EMAIL) == current)
    check("Verificación rechaza solicitudes sin CSRF",
          request(admin, VERIFY, dict(accion="verificar", codigo=current)).status_code == 403)
    form(admin, VERIFY, "verificar", codigo=wrong(ADMIN_EMAIL))
    check("Mensaje de código incorrecto", "código es incorrecto" in request(admin, VERIFY).text)
    move_clock(ADMIN_ID, 301)
    form(admin, VERIFY, "verificar", instance=1, codigo=current)
    check("Código vencido se rechaza", "código venció" in request(admin, VERIFY).text)
    form(admin, VERIFY, "reenviar", instance=1)
    new = code(ADMIN_EMAIL)
    check("Reenvío produce otro código e invalida el anterior",
          new != current and query("SELECT estado FROM usuario_2fa_desafio WHERE usuario_id=%s "
                                   "AND proposito='login' ORDER BY generado_en", (ADMIN_ID,))[0][0] == "invalidado")
    form(admin, VERIFY, "verificar", codigo=current)
    check("El código anterior se rechaza tras reenviar", "código es incorrecto" in request(admin, VERIFY).text)
    csrf = token(request(admin, VERIFY))

    def verify_simultaneously(instance):
        peer = browser()
        peer.cookies.set("VIORASID", pending_sid, domain="127.0.0.1", path="/")
        return request(peer, VERIFY, dict(accion="verificar", codigo=new, csrf_2fa=csrf), instance), peer

    with concurrent.futures.ThreadPoolExecutor() as pool:
        submitted = list(pool.map(verify_simultaneously, (0, 1)))
    winners = [peer for response, peer in submitted if response.headers.get("Location") == "principal.php"]
    check("El mismo código simultáneo en dos procesos concede una sola sesión", len(winners) == 1)
    admin = winners[0]
    check("Se regenera la sesión y se invalida el ID previo",
          admin.cookies["VIORASID"] != pending_sid and request(admin, ADMIN, instance=1).ok
          and query("SELECT id FROM viora_runtime_sessions WHERE id=%s", (pending_sid,)) == ())
    check("Desafío usado guarda fecha y HMAC sin código en claro",
          len(query("SELECT id FROM usuario_2fa_desafio WHERE usuario_id=%s AND proposito='login' "
                    "AND estado='usado' AND usado_en IS NOT NULL AND LENGTH(codigo_hmac)=64 AND codigo_hmac<>%s",
                    (ADMIN_ID, new))) == 1)
    check("El reenvío de un código ya usado no concede otro acceso",
          request(admin, VERIFY, dict(accion="verificar", codigo=new, csrf_2fa=csrf)).headers["Location"] == "login.php")
    move_clock(CLIENT_ID, 61)
    login(client, "cliente-qa")
    for _ in range(5):
        form(client, VERIFY, "verificar", instance=1, codigo=wrong(CLIENT_EMAIL))
    locked = code(CLIENT_EMAIL)
    form(client, VERIFY, "verificar", codigo=locked)
    check("Cinco fallos bloquean el desafío incluso si luego llega el código correcto",
          "bloqueó" in request(client, VERIFY).text and request(client, CLIENT).status_code == 302
          and query("SELECT intentos FROM usuario_2fa_desafio WHERE usuario_id=%s AND estado='bloqueado'", (CLIENT_ID,)) == ((5,),))
    canceled = browser()
    login(canceled, "cliente-qa")
    check("Cancelar el desafío vuelve al inicio y mantiene el acceso cerrado",
          form(canceled, VERIFY, "cancelar").headers["Location"] == "login.php"
          and request(canceled, VERIFY).headers["Location"] == "login.php"
          and request(canceled, CLIENT).status_code == 302)
    move_clock(CLIENT_ID, 61)
    FAIL.add(CLIENT_EMAIL)
    form(client, VERIFY, "reenviar", instance=1)
    check("Fallo SMTP mantiene el acceso bloqueado y permite retomar",
          "No pudimos enviar" in request(client, VERIFY).text
          and request(client, CLIENT).status_code == 302 and code(CLIENT_EMAIL) == locked
          and query("SELECT estado FROM usuario_2fa_desafio WHERE usuario_id=%s AND estado='fallo_envio'", (CLIENT_ID,)) == (("fallo_envio",),))
    FAIL.remove(CLIENT_EMAIL)
    move_clock(CLIENT_ID, 61)
    form(client, VERIFY, "reenviar")
    check("Cliente completa 2FA en el segundo proceso",
          form(client, VERIFY, "verificar", instance=1, codigo=code(CLIENT_EMAIL)).headers["Location"].endswith("catalogo.php")
          and request(client, CLIENT).ok)
    for active_browser, paths in ((admin, (AUDIT, "/mantenimientos/reportes.php", "/mantenimientos/consulta_facturas.php",
                                          "/mantenimientos/consulta_cobros.php", "/mantenimientos/solicitudes.php",
                                          "/mantenimientos/contratos.php", "/mantenimientos/reparaciones.php")),
                                  (client, ("/mantenimientos/administrar_solicitudes.php", "/mantenimientos/mis_facturas.php",
                                            "/mantenimientos/administrar_propiedad.php", "/mantenimientos/solicitar_reparacion.php"))):
        for path in paths:
            check(f"Módulo responde después de 2FA {path}", request(active_browser, path).status_code == 200)
    for active_browser, path in ((admin, ADMIN), (client, CLIENT)):
        chatbot_token = re.search(r'data-csrf="([a-f0-9]{64})"', request(active_browser, path).text).group(1)
        chatbot = active_browser.post("https://127.0.0.1:8448/mantenimientos/chatbot_api.php",
                                      headers={"X-CSRF-Token": chatbot_token}, json={"accion": "historial"}, timeout=30)
        check(f"Historial del chatbot con sesión 2FA en {path}", chatbot.ok and isinstance(chatbot.json()["historial"], list))
    person = query("SELECT persona_id FROM usuario WHERE id_usuarios=%s", (CLIENT_ID,))[0][0]
    condo = query("INSERT INTO condominio(nombre,direccion) VALUES ('2FA QA','Prueba')")
    building = query("INSERT INTO edificio(nombre,condominio_id) VALUES ('2FA QA',%s)", (condo,))
    apartment = query("INSERT INTO apartamento(edificio_id,numero,precio_alquiler) VALUES (%s,'2FA',15000)", (building,))
    contract = query("INSERT INTO contrato(apartamento_id,persona_id,numero_contrato,fecha_inicio,monto_alquiler) "
                     "VALUES (%s,%s,'QA-2FA',UTC_DATE(),15000)", (apartment, person))
    invoice = query("INSERT INTO factura(numero_documento,contrato_id,persona_id,periodo,fecha,total,saldo_pendiente,estado) "
                    "VALUES ('QA-2FA',%s,%s,'2026-12',UTC_DATE(),15000,15000,'Pendiente')", (contract, person))
    query("INSERT INTO factura_ecf(factura_id,tipo_ecf,estado) VALUES (%s,'E32','Pendiente')", (invoice,))
    fiscal_path = f"/mantenimientos/ecf_consultar.php?factura_id={invoice}"
    check("Consulta e-CF requiere sesión y devuelve el estado fiscal local al administrador",
          request(guest, fiscal_path).status_code == 401
          and request(admin, fiscal_path, instance=1).json()["ecf"]["estado"] == "Pendiente")
    move_clock(ADMIN_ID, 61)
    form(admin, SECURITY, "iniciar", clave=PASSWORD)
    check("No se desactiva antes del correo",
          query("SELECT habilitado FROM usuario_2fa WHERE usuario_id=%s", (ADMIN_ID,)) == ((1,),))
    form(admin, SECURITY, "verificar", codigo=code(ADMIN_EMAIL))
    check("Administrador desactiva con contraseña y código",
          query("SELECT habilitado FROM usuario_2fa WHERE usuario_id=%s", (ADMIN_ID,)) == ((0,),))
    request(admin, "/login/logout.php")
    check("Tras desactivar, acceso directo con contraseña",
          login(admin, "admin-qa").headers["Location"] == "principal.php")
    move_clock(CLIENT_ID, 61)
    form(client, SECURITY, "iniciar", clave=PASSWORD)
    check("Cliente alcanzó cinco emisiones dentro de la última hora",
          len(MESSAGES[CLIENT_EMAIL]) == 4 and "límite de envíos" not in request(client, SECURITY).text)
    form(client, SECURITY, "cancelar")
    move_clock(CLIENT_ID, 61)
    form(client, SECURITY, "iniciar", clave=PASSWORD)
    check("La sexta emisión por usuario en una hora queda bloqueada", "límite de envíos" in request(client, SECURITY).text)
    events = {row[0] for row in query("SELECT DISTINCT accion FROM auditoria WHERE modulo='Seguridad'")}
    check("Auditoría atribuye solicitudes, reenvíos, resultados, bloqueos y cambios",
          {"Solicitar código 2FA", "Reenviar código 2FA", "Verificar código 2FA", "Bloquear código 2FA",
           "Activar 2FA", "Desactivar 2FA"}.issubset(events)
          and not query("SELECT id FROM auditoria WHERE modulo='Seguridad' AND accion LIKE %s "
                        "AND (actor_id IS NULL OR descripcion REGEXP '[0-9]{6}')", ("%2FA",)))
    # Populate the per-IP window without delivering 30 extra messages.
    form(client, SECURITY, "cancelar")
    move_clock(CLIENT_ID, 3601)
    fixtures = []
    for i in range(6):
        user = seed_user("Administrador", f"ip-qa-{i}", f"ip-qa-{i}@example.test")
        fixtures.append(user)
        for _ in range(5):
            query("INSERT INTO usuario_2fa_desafio(id,usuario_id,proposito,ip,codigo_hmac,generado_en,vence_en,estado) "
                  "VALUES (%s,%s,'login',INET6_ATON('127.0.0.1'),%s,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()+300,'usado')",
                  (secrets.token_hex(32), user, secrets.token_hex(32)))
    form(client, SECURITY, "iniciar", clave=PASSWORD)
    check("Límite IP compartido por las dos instancias", "límite de envíos" in request(client, SECURITY, instance=1).text)
    for user in fixtures:
        query("DELETE FROM usuario_2fa_desafio WHERE usuario_id=%s", (user,))
    form(client, SECURITY, "reenviar", instance=1)
    form(client, SECURITY, "verificar", codigo=code(CLIENT_EMAIL))
    check("Cliente también puede desactivar 2FA",
          query("SELECT habilitado FROM usuario_2fa WHERE usuario_id=%s", (CLIENT_ID,)) == ((0,),))


CONN = pymysql.connect(host="127.0.0.1", port=DB_PORT, user="root", autocommit=True, charset="utf8mb4")
try:
    query(f"CREATE DATABASE {DB} CHARACTER SET utf8mb4")
    CONN.select_db(DB)
    base = next((ROOT / "bd").glob("*.sql")).read_text(encoding="utf-8")
    schema = re.sub(r"(?ms)^INSERT INTO .*?;\s*$", "", base)
    mysql(schema.encode())
    for path in ("Viora/conf/integraciones.sql", "Viora/conf/factura_documento.sql",
                 "Viora/conf/ecf_auditoria.sql", "deployment/staging-sessions.sql"):
        mysql((ROOT / path).read_bytes())
    query("INSERT INTO role(nombre,activo) VALUES ('Administrador',1),('Cliente',1)")
    php("deployment/migrate-reportes.php")
    php("deployment/migrate-auditoria.php", DB)
    HASH = php("-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);", PASSWORD).decode()
    ADMIN_ID = seed_user("Administrador", "admin-qa", ADMIN_EMAIL)
    CLIENT_ID = seed_user("Cliente", "cliente-qa", CLIENT_EMAIL)
    seed_user("Cliente", "paypal-qa", "paypal.qa@example.test", pending=True)
    original_count = query("SELECT COUNT(*) FROM usuario")
    dump = WORK / "antes-de-migracion.sql"
    with dump.open("wb") as output:
        subprocess.run([str(MYSQL.with_name("mysqldump.exe")), "-h", "127.0.0.1", "-P",
                        str(DB_PORT), "-uroot", "--single-transaction", DB], stdout=output, check=True)
    for migration in ["up", "up", "down", "up"]:
        mysql((ROOT / f"deployment/2fa-{migration}.sql").read_bytes())
    check("Respaldo previo, migración repetible y reversible conservan usuarios",
          dump.stat().st_size > 0 and query("SELECT COUNT(*) FROM usuario") == original_count)
    cert_path, tls = certificate()
    boot = WORK / "auto_prepend.php"
    boot.write_text("<?php $_SERVER['HTTPS']='on'; require " +
                    repr((ROOT / "deployment/mysql-session.php").as_posix()) + ";", encoding="utf-8")
    smtp = Controller(Inbox(), hostname="127.0.0.1", port=587, tls_context=tls, require_starttls=True,
                      loop=asyncio.SelectorEventLoop(),
                      auth_required=True,
                      authenticator=lambda server, session, envelope, method, data: AuthResult(
                              success=(data.login == ENV["VIORA_SMTP_USER"].encode()
                                       and data.password == ENV["VIORA_SMTP_PASSWORD"].encode()),
                              handled=False))
    with contextlib.ExitStack() as cleanup:
        smtp.start()
        cleanup.callback(smtp.stop)
        for i in range(2):
            internal, public = 8171 + i, 8447 + i
            log = cleanup.enter_context((WORK / f"php-{i}.log").open("wb"))
            process = subprocess.Popen([*PHP_ARGS, "-d", f"auto_prepend_file={boot}",
                                        "-d", f"openssl.cafile={cert_path}", "-d", "session.name=VIORASID",
                                        "-d", "session.cookie_secure=1", "-d", "session.cookie_httponly=1",
                                        "-d", "session.cookie_samesite=Lax", "-d", "session.use_strict_mode=1",
                                        "-d", "display_errors=0", "-d", "log_errors=1",
                                        "-S", f"127.0.0.1:{internal}", "-t", str(ROOT / "Viora")],
                                       cwd=ROOT, env=ENV, stdout=log, stderr=log)
            cleanup.callback(process.terminate)
            wait_for(internal)
            proxy = http.server.ThreadingHTTPServer(("127.0.0.1", public), Proxy)
            proxy.backend = internal
            proxy.socket = tls.wrap_socket(proxy.socket, server_side=True)
            threading.Thread(target=proxy.serve_forever, daemon=True).start()
            cleanup.callback(proxy.server_close)
            cleanup.callback(proxy.shutdown)
        run(cert_path)
finally:
    (ART / "resultados.json").write_text(json.dumps({"verificaciones": RESULTS}, ensure_ascii=False, indent=2),
                                        encoding="utf-8")
    CONN.close()
