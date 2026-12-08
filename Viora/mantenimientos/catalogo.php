<?php

session_start();

require_once '../conf/conexion.php';

if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {

    header('Location: ../login/login.php');

    exit;

}

$nombre = $_SESSION['nombre_usuario'] ?? 'Usuario';
require_once __DIR__ . '/../conf/subscription_access.php';
if (!viora_subscription_access($conexion, (int)($_SESSION['id_usuario'] ?? $_SESSION['id_usuarios'] ?? 0))) {
    unset($_SESSION['logged_in']);
    header('Location: ../login/login.php?error=subscription_required');
    exit;
}

$usuario = $_SESSION['usuario'] ?? '';

$menuActivo = 'catalogo';

if (empty($_SESSION['csrf_catalogo'])) {
    $_SESSION['csrf_catalogo'] = bin2hex(random_bytes(32));
}

function esc($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

function fotoApartamento($archivo) {

    if (!is_string($archivo) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/i', $archivo)) return '';

    return '../uploads/apartamentos/' . rawurlencode($archivo);

}

// Identificar al cliente autenticado desde la tabla usuario.

// La relación con persona se obtiene en el servidor, nunca desde el formulario.

$clienteActual = null;

$idSesion = (int)($_SESSION['id_usuarios'] ?? $_SESSION['id_usuario'] ?? 0);

if ($idSesion > 0) {

    $stmtCliente = $conexion->prepare(

        'SELECT p.id_personas, p.nombres, p.apellidos

         FROM usuario u INNER JOIN persona p ON p.id_personas = u.persona_id

         WHERE u.id_usuarios = ? AND u.activo = 1 AND p.activo = 1 LIMIT 1'

    );

    $stmtCliente->bind_param('i', $idSesion);

    $stmtCliente->execute();

    $clienteActual = $stmtCliente->get_result()->fetch_assoc();

} else if ($usuario !== '') {

    $stmtCliente = $conexion->prepare(

        'SELECT p.id_personas, p.nombres, p.apellidos

         FROM usuario u INNER JOIN persona p ON p.id_personas = u.persona_id

         WHERE u.usuario = ? AND u.activo = 1 AND p.activo = 1 LIMIT 1'

    );

    $stmtCliente->bind_param('s', $usuario);

    $stmtCliente->execute();

    $clienteActual = $stmtCliente->get_result()->fetch_assoc();

}

// El permiso se obtiene de la BD, no de un parámetro enviado por el navegador.
$esAdministrador = false;
if ($idSesion > 0) {
    $stRol = $conexion->prepare("SELECT r.nombre FROM usuario u INNER JOIN role r ON r.id_roles=u.id_rol WHERE u.id_usuarios=? AND u.activo=1 LIMIT 1");
    $stRol->bind_param('i', $idSesion);
    $stRol->execute();
    $rolActual = $stRol->get_result()->fetch_assoc();
    $esAdministrador = in_array(mb_strtolower(trim($rolActual['nombre'] ?? '')), ['admin','administrador'], true);
}

// Registrar solicitudes desde la ficha del catálogo.

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'solicitud') {

    header('Content-Type: application/json; charset=utf-8');

    try {

        if (!hash_equals($_SESSION['csrf_catalogo'], (string)($_POST['csrf_token'] ?? ''))) {
            throw new Exception('La sesión del formulario ha expirado. Actualiza la página.');
        }
        $tipoSolicitud = $_POST['tipo_solicitud'] ?? '';

        $apartamentoId = filter_var($_POST['apartamento_id'] ?? null, FILTER_VALIDATE_INT);

        $personaId = (int)($clienteActual['id_personas'] ?? 0);

        $operacion = $_POST['operacion'] ?? '';

        $fecha = trim($_POST['fecha_visita'] ?? '');

        $hora = trim($_POST['hora_visita'] ?? '');

        $observaciones = trim($_POST['observaciones'] ?? '');

        if (!$personaId) throw new Exception('Tu cuenta no está vinculada a un cliente activo. Contacta al administrador.');

        if (!in_array($tipoSolicitud, ['visita', 'operacion'], true) || !$apartamentoId) {

            throw new Exception('Completa los datos obligatorios.');

        }

        if (mb_strlen($observaciones) > 500) throw new Exception('Las observaciones son demasiado largas.');

        $check = $conexion->prepare("SELECT tipo_operacion FROM apartamento WHERE id_apartamentos = ? AND activo = 1 AND disponible = 1 AND estado = 'Disponible' AND NOT EXISTS (SELECT 1 FROM solicitud_propiedad sp WHERE sp.apartamento_id = apartamento.id_apartamentos AND sp.estado = 'Aprobada') LIMIT 1");

        $check->bind_param('i', $apartamentoId);

        $check->execute();

        $apartamento = $check->get_result()->fetch_assoc();

        if (!$apartamento) throw new Exception('El apartamento ya no está disponible.');

        $check = $conexion->prepare('SELECT id_personas FROM persona WHERE id_personas = ? AND activo = 1 LIMIT 1');

        $check->bind_param('i', $personaId);

        $check->execute();

        if (!$check->get_result()->fetch_assoc()) throw new Exception('Selecciona un cliente activo.');

        if ($tipoSolicitud === 'visita') {

            $fechaHora = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $fecha . ' ' . $hora);

            if (!$fechaHora || $fechaHora->format('Y-m-d H:i') !== $fecha . ' ' . $hora || $fechaHora <= new DateTimeImmutable()) {

                throw new Exception('Selecciona una fecha y hora futura válida.');

            }

            $stmt = $conexion->prepare('INSERT INTO visita_propiedad (apartamento_id, persona_id, fecha_visita, observaciones) VALUES (?, ?, ?, ?)');

            $fechaSQL = $fechaHora->format('Y-m-d H:i:s');

            $stmt->bind_param('iiss', $apartamentoId, $personaId, $fechaSQL, $observaciones);

        } else {

            if (!in_array($operacion, ['Alquiler', 'Venta'], true) || !in_array($apartamento['tipo_operacion'], [$operacion, 'Ambos'], true)) {

                throw new Exception('La operación seleccionada no está disponible para esta propiedad.');

            }

            $stmt = $conexion->prepare('INSERT INTO solicitud_propiedad (apartamento_id, persona_id, tipo_operacion, observaciones) VALUES (?, ?, ?, ?)');

            $stmt->bind_param('iiss', $apartamentoId, $personaId, $operacion, $observaciones);

        }

        $stmt->execute();

        echo json_encode([
            'ok' => true,
            'msg' => 'Solicitud enviada correctamente.',
            'tipo' => $tipoSolicitud,
            'operacion' => $tipoSolicitud === 'operacion' ? $operacion : ''
        ], JSON_UNESCAPED_UNICODE);

    } catch (Throwable $e) {

        http_response_code($e instanceof mysqli_sql_exception ? 500 : 400);
        $mensaje = $e instanceof mysqli_sql_exception ? 'No se pudo registrar la solicitud. Verifica que hayas creado las tablas SQL.' : $e->getMessage();

        echo json_encode(['ok' => false, 'error' => $mensaje], JSON_UNESCAPED_UNICODE);

    }

    exit;

}

$sql = "SELECT a.id_apartamentos, a.numero, a.piso, a.habitaciones, a.banos,

               a.metros_cuadrados, a.descripcion, a.precio_alquiler, a.precio_venta, a.tipo_operacion, a.imagen,

               e.nombre AS edificio, c.nombre AS condominio

        FROM apartamento a

        INNER JOIN edificio e ON e.id_edificios = a.edificio_id

        INNER JOIN condominio c ON c.id_condominios = e.condominio_id

        WHERE a.activo = 1 AND a.disponible = 1 AND a.estado = 'Disponible'
          AND NOT EXISTS (SELECT 1 FROM solicitud_propiedad sp WHERE sp.apartamento_id = a.id_apartamentos AND sp.estado = 'Aprobada')

        ORDER BY a.id_apartamentos DESC";

$resultado = $conexion->query($sql);

$apartamentos = $resultado ? $resultado->fetch_all(MYSQLI_ASSOC) : [];

$condominios = [];

foreach ($apartamentos as $ap) $condominios[$ap['condominio']] = true;

$condominios = array_keys($condominios);

sort($condominios, SORT_NATURAL | SORT_FLAG_CASE);

?>

<!DOCTYPE html>

<html lang="es">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Catálogo de Propiedades | VIORA</title>

<link rel="stylesheet" href="../estilos/styleP.css?v=3">


<style>
:root{--verde:#0F382B;--verde-claro:#1b5542;--verde-medio:#2A7D68;--fondo:#f4f6f5;--borde:#e3ebe7;--gris:#64756f;--gris-claro:#8fa39e;--blanco:#fff}

.catalogo{padding-bottom:40px}

.catalogo h1,.catalogo h2,.catalogo h3{color:#1A1A1A;font-weight:600}

.catalogo-encabezado{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:30px}

.catalogo-encabezado h1{font-size:32px;margin:0 0 8px;font-weight:800;background:linear-gradient(135deg,var(--verde) 0%,var(--verde-medio) 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}

.catalogo-encabezado p{margin:0;color:var(--gris);font-size:14px;font-weight:500}

.catalogo-usuario{font-size:13px;color:var(--gris-claro);background:#f8fafb;padding:8px 14px;border-radius:8px;border:1px solid #e3ebe7}

.catalogo-panel{background:var(--blanco);border:1px solid var(--borde);border-radius:14px;padding:22px;margin-bottom:24px;box-shadow:0 2px 8px rgba(15,56,43,.06);backdrop-filter:blur(10px)}

.catalogo-filtros{display:flex;align-items:center;gap:12px;flex-wrap:wrap}

.catalogo-filtros input,.catalogo-filtros select{border:2px solid #e0e8e5;background:var(--blanco);border-radius:10px;padding:12px 14px;color:#243d35;font:inherit;font-size:14px;min-height:48px;transition:all 0.3s cubic-bezier(0.4,0,0.2,1);font-weight:500}

.catalogo-filtros input:focus,.catalogo-filtros select:focus{outline:none;border-color:var(--verde);box-shadow:0 0 0 4px rgba(15,56,43,0.08),inset 0 0 0 1px rgba(15,56,43,0.05);transform:translateY(-1px)}

.catalogo-filtros input::placeholder{color:#a0aba5}

.catalogo-filtros input{flex:2;min-width:220px}

.catalogo-filtros select{flex:1;min-width:140px}

.catalogo-boton{display:inline-flex;justify-content:center;align-items:center;gap:8px;padding:12px 22px;border-radius:10px;background:linear-gradient(135deg,var(--verde) 0%,var(--verde-claro) 100%);color:var(--blanco);text-decoration:none;font-size:14px;font-weight:700;border:0;cursor:pointer;white-space:nowrap;box-shadow:0 4px 15px rgba(15,56,43,0.2);transition:all 0.3s cubic-bezier(0.4,0,0.2,1);text-transform:uppercase;letter-spacing:0.5px}

.catalogo-boton:hover{background:linear-gradient(135deg,var(--verde-claro) 0%,var(--verde-medio) 100%);box-shadow:0 8px 25px rgba(15,56,43,0.3);transform:translateY(-3px)}

.catalogo-boton:active{transform:translateY(-1px)}

.catalogo-aviso{background:linear-gradient(135deg,rgba(42,125,104,0.1) 0%,rgba(27,85,66,0.08) 100%);border:1.5px solid var(--verde-medio);border-radius:10px;padding:14px 18px;color:var(--verde);font-size:13px;margin-bottom:20px;font-weight:600;display:flex;align-items:center;gap:10px}

.catalogo-aviso::before{content:'✓';font-weight:900;font-size:16px}

.catalogo-resumen{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:24px 0 20px;color:var(--gris);font-size:14px;flex-wrap:wrap}

.catalogo-resumen strong{color:var(--verde);font-size:18px;font-weight:800}

.catalogo-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:22px}

.propiedad{background:var(--blanco);border:1px solid var(--borde);border-radius:14px;overflow:hidden;box-shadow:0 4px 12px rgba(15,56,43,.08);min-width:0;transition:all 0.4s cubic-bezier(0.4,0,0.2,1);position:relative}

.propiedad::before{content:'';position:absolute;top:0;left:0;right:0;height:4px;background:linear-gradient(90deg,var(--verde) 0%,var(--verde-medio) 100%);opacity:0;transition:opacity 0.3s}

.propiedad:hover{box-shadow:0 12px 32px rgba(15,56,43,.18);transform:translateY(-6px);border-color:var(--verde-claro)}

.propiedad:hover::before{opacity:1}

.propiedad-foto{height:260px;position:relative;background:linear-gradient(135deg,#e8eeea 0%,#dce8e1 100%);overflow:hidden}

.propiedad-foto img{width:100%;height:100%;object-fit:cover;display:block;transition:transform 0.4s cubic-bezier(0.4,0,0.2,1)}

.propiedad:hover .propiedad-foto img{transform:scale(1.12) rotate(0.5deg)}

.propiedad-sin-foto{height:100%;display:flex;align-items:center;justify-content:center;flex-direction:column;gap:8px;color:var(--gris-claro);font-size:14px;font-weight:500}

.propiedad-etiqueta{position:absolute;top:14px;left:14px;background:var(--blanco);padding:8px 14px;border-radius:8px;color:var(--verde);font-weight:800;font-size:11px;box-shadow:0 4px 12px rgba(0,0,0,0.12);text-transform:uppercase;letter-spacing:0.8px}

.propiedad-disponible{position:absolute;top:14px;right:14px;background:linear-gradient(135deg,#2ecc71 0%,#27ae60 100%);padding:8px 12px;border-radius:8px;color:var(--blanco);font-weight:700;font-size:11px;box-shadow:0 4px 12px rgba(46,204,113,0.3);text-transform:uppercase;letter-spacing:0.5px;display:flex;align-items:center;gap:5px}

.propiedad-cuerpo{padding:20px}

.propiedad-codigo{font-size:11px;color:var(--gris-claro);margin-bottom:10px;text-transform:uppercase;letter-spacing:1px;font-weight:700}

.propiedad-titulo{font-size:17px;line-height:1.4;margin:0 0 12px;font-weight:800;color:#1A1A1A}

.propiedad-ubicacion{font-size:13px;color:var(--gris);margin:8px 0;line-height:1.6;display:flex;align-items:center;gap:5px}

.propiedad-datos{font-size:13px;color:var(--gris);margin:10px 0;line-height:1.6;display:flex;flex-wrap:wrap;gap:12px}

.propiedad-datos span{display:flex;align-items:center;gap:4px}

.propiedad-precio{font-size:28px;font-weight:900;background:linear-gradient(135deg,var(--verde) 0%,var(--verde-medio) 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;margin:16px 0;line-height:1.2}

.propiedad-precio small{font-size:12px;color:var(--gris-claro);font-weight:600;-webkit-text-fill-color:unset;background:none}

.propiedad-ver{display:block;width:100%;padding:12px 14px;text-align:center;background:linear-gradient(135deg,var(--verde) 0%,var(--verde-claro) 100%);color:var(--blanco);border:0;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer;transition:all 0.3s cubic-bezier(0.4,0,0.2,1);text-transform:uppercase;letter-spacing:0.5px;margin-top:12px;box-shadow:0 4px 12px rgba(15,56,43,0.15)}

.propiedad-ver:hover{box-shadow:0 8px 20px rgba(15,56,43,0.25);transform:translateY(-2px)}

.catalogo-vacio{text-align:center;padding:70px 30px;background:var(--blanco);border:2px dashed var(--borde);border-radius:14px;color:var(--gris);font-size:16px;font-weight:500}

.ficha-fondo{display:none;position:fixed;inset:0;background:rgba(15,56,43,.8);z-index:9999;align-items:center;justify-content:center;padding:20px;animation:fadeIn 0.3s cubic-bezier(0.4,0,0.2,1);backdrop-filter:blur(5px)}

@keyframes fadeIn{from{opacity:0;transform:scale(0.95)}to{opacity:1;transform:scale(1)}}

.ficha-fondo.abierto{display:flex}

.ficha{background:var(--blanco);border-radius:16px;width:min(680px,100%);max-height:90vh;overflow-y:auto;position:relative;box-shadow:0 25px 50px rgba(0,0,0,0.35)}

.ficha img{width:100%;height:300px;object-fit:cover;background:linear-gradient(135deg,#e8eeea 0%,#dce8e1 100%)}

.ficha-cuerpo{padding:32px}

.ficha-cuerpo h2{margin:0 0 12px;font-size:24px;font-weight:800;background:linear-gradient(135deg,var(--verde) 0%,var(--verde-medio) 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}

.ficha-cuerpo p{color:var(--gris);line-height:1.8;margin:10px 0;font-size:15px}

.ficha-cerrar{position:absolute;top:16px;right:16px;background:var(--blanco);border:0;border-radius:50%;width:44px;height:44px;cursor:pointer;font-size:24px;box-shadow:0 4px 12px rgba(0,0,0,0.15);transition:all 0.3s cubic-bezier(0.4,0,0.2,1);display:flex;align-items:center;justify-content:center;color:#333;font-weight:300}

.ficha-cerrar:hover{background:var(--fondo);transform:scale(1.15);box-shadow:0 8px 20px rgba(0,0,0,0.2)}

.ficha-detalles{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin:22px 0;padding:20px;background:linear-gradient(135deg,rgba(15,56,43,0.03) 0%,rgba(42,125,104,0.03) 100%);border-radius:12px;border:1px solid #e8efe9}

.ficha-detalles div{padding:12px;border-radius:8px;font-size:14px;color:#1A1A1A;border-left:4px solid var(--verde);font-weight:500;background:var(--blanco)}

.ficha-detalles div strong{color:var(--verde);display:block;font-size:11px;text-transform:uppercase;letter-spacing:0.8px;margin-bottom:6px;font-weight:700}

@media(max-width:1150px){.catalogo-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}

@media(max-width:700px){.catalogo-grid{grid-template-columns:1fr}.catalogo-encabezado{flex-direction:column;align-items:flex-start}.catalogo-filtros{flex-direction:column}.catalogo-filtros>*{width:100%;flex:auto}.propiedad-foto{height:240px}.ficha img{height:220px}.ficha-cuerpo{padding:24px}.ficha-detalles{grid-template-columns:1fr}}

.ficha-acciones{display:flex;flex-wrap:wrap;gap:12px;margin-top:24px;padding-top:20px;border-top:2px solid #e3ebe7}

.ficha-acciones button{flex:1;min-width:140px;padding:14px 16px;border:0;border-radius:10px;background:linear-gradient(135deg,var(--verde) 0%,var(--verde-claro) 100%);color:var(--blanco);font-weight:700;cursor:pointer;font-size:14px;transition:all 0.3s cubic-bezier(0.4,0,0.2,1);text-transform:uppercase;letter-spacing:0.5px;box-shadow:0 4px 12px rgba(15,56,43,0.15)}

.ficha-acciones button:hover{box-shadow:0 8px 20px rgba(15,56,43,0.25);transform:translateY(-3px)}

.ficha-acciones button.secundario{background:var(--blanco);color:var(--verde);border:2px solid var(--verde);box-shadow:0 4px 12px rgba(15,56,43,0.08)}

.ficha-acciones button.secundario:hover{background:linear-gradient(135deg,rgba(15,56,43,0.05) 0%,rgba(42,125,104,0.03) 100%);border-color:var(--verde-claro)}

.solicitud-fondo{display:none;position:fixed;inset:0;background:rgba(15,56,43,.8);z-index:10001;align-items:center;justify-content:center;padding:15px;animation:fadeIn 0.3s cubic-bezier(0.4,0,0.2,1);backdrop-filter:blur(5px)}

.solicitud-fondo.abierto{display:flex}

.solicitud-caja{width:min(500px,100%);max-height:90vh;overflow:auto;background:var(--blanco);border-radius:16px;padding:32px;position:relative;box-shadow:0 25px 50px rgba(0,0,0,0.35)}

.solicitud-caja h2{margin:0 0 20px;color:#1A1A1A;font-size:20px;font-weight:800;background:linear-gradient(135deg,var(--verde) 0%,var(--verde-medio) 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}

.solicitud-caja label{display:block;margin:16px 0 8px;font-weight:700;font-size:13px;color:#1A1A1A;text-transform:uppercase;letter-spacing:0.5px}

.solicitud-caja input,.solicitud-caja select,.solicitud-caja textarea{width:100%;padding:12px 14px;border:2px solid #e0e8e5;border-radius:10px;font:inherit;box-sizing:border-box;font-size:14px;transition:all 0.3s cubic-bezier(0.4,0,0.2,1);background:var(--blanco);color:#1A1A1A;font-weight:500}

.solicitud-caja input:focus,.solicitud-caja select:focus,.solicitud-caja textarea:focus{outline:none;border-color:var(--verde);box-shadow:0 0 0 4px rgba(15,56,43,0.08),inset 0 0 0 1px rgba(15,56,43,0.05);transform:translateY(-1px)}

.solicitud-caja .catalogo-boton{width:100%;margin-top:22px}

.solicitud-cliente{background:linear-gradient(135deg,rgba(15,56,43,0.05) 0%,rgba(42,125,104,0.03) 100%);border:2px solid var(--verde-medio);border-radius:10px;padding:14px 16px;color:#1A1A1A;font-weight:700;font-size:14px;text-transform:uppercase;letter-spacing:0.5px}

.solicitud-error{color:#C0392B;font-size:13px;margin-top:12px;font-weight:700;padding:10px 12px;background:#fff5f5;border-radius:8px;border-left:4px solid #C0392B}

</style>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body>

<div class="diseño">

<?php include 'menu_lateral.php'; ?>

<main class="contenido catalogo">

  <header class="catalogo-encabezado">

    <div><h1>Propiedades Disponibles</h1><p>Catálogo de apartamentos disponibles para alquiler y venta en VIORA</p></div>

    <div class="catalogo-usuario"><?= esc($nombre) ?> · <?= esc($usuario) ?></div>

  </header>

  <section class="catalogo-panel" aria-label="Filtros de propiedades">

    <div class="catalogo-filtros">

      <input id="buscar" type="search" placeholder="Buscar apartamento, edificio o ubicación..." aria-label="Buscar propiedades">

      <select id="filtroOperacion" aria-label="Tipo de operación"><option value="">Alquiler y venta</option><option value="Alquiler">Alquiler</option><option value="Venta">Venta</option></select>

      <select id="filtroCondominio" aria-label="Filtrar por condominio"><option value="">Todos los condominios</option><?php foreach($condominios as $c): ?><option value="<?= esc($c) ?>"><?= esc($c) ?></option><?php endforeach; ?></select>

      <select id="orden" aria-label="Ordenar propiedades"><option value="recientes">Más recientes</option><option value="precio_asc">Menor precio</option><option value="precio_desc">Mayor precio</option></select>

      <?php if ($esAdministrador): ?>
      <a class="catalogo-boton" href="apartamento.php">+ Añadir apartamento</a>
      <?php endif; ?>


    </div>

  </section>

  <div class="catalogo-aviso">✓ Este catálogo se actualiza con los registros de Mantenimiento de Apartamentos. Solo muestra apartamentos activos, disponibles y con estado «Disponible».</div>

  <div class="catalogo-resumen"><strong id="contador"><?= count($apartamentos) ?> propiedades disponibles</strong><span>Precios en pesos dominicanos (RD$)</span></div>

  <section id="tarjetas" class="catalogo-grid" aria-label="Listado de apartamentos">

  <?php foreach($apartamentos as $ap):

    $foto = fotoApartamento($ap['imagen']);

    $precioAlquiler = $ap['precio_alquiler'] === null ? null : (float)$ap['precio_alquiler'];

    $precioVenta = $ap['precio_venta'] === null ? null : (float)$ap['precio_venta'];

    $tipo = $ap['tipo_operacion'];

    $precio = $tipo === 'Venta' ? $precioVenta : $precioAlquiler;

    $busqueda = $ap['numero'].' '.$ap['edificio'].' '.$ap['condominio'].' '.($ap['descripcion'] ?? '');

  ?>

  <article class="propiedad" data-id="<?= (int)$ap['id_apartamentos'] ?>" data-busqueda="<?= esc($busqueda) ?>" data-operacion="<?= esc($tipo) ?>" data-condominio="<?= esc($ap['condominio']) ?>" data-precio="<?= $precio === null ? '' : esc($precio) ?>">

    <div class="propiedad-foto">

      <?php if($foto): ?><img src="<?= esc($foto) ?>" alt="Apartamento <?= esc($ap['numero']) ?>" loading="lazy" onerror="this.hidden=true;this.nextElementSibling.hidden=false"><div class="propiedad-sin-foto" hidden>⌂<span>Imagen no disponible</span></div>

      <?php else: ?><div class="propiedad-sin-foto">⌂<span>Sin fotografía</span></div><?php endif; ?>

      <span class="propiedad-etiqueta"><?= esc($tipo === 'Ambos' ? 'Alquiler y venta' : $tipo) ?></span><span class="propiedad-disponible">● Disponible</span>

    </div>

    <div class="propiedad-cuerpo">

      <div class="propiedad-codigo">APT-<?= str_pad((string)$ap['id_apartamentos'],3,'0',STR_PAD_LEFT) ?></div>

      <h3 class="propiedad-titulo"><?= esc($ap['edificio']) ?> · Apartamento <?= esc($ap['numero']) ?></h3>

      <p class="propiedad-ubicacion">⌖ <?= esc($ap['condominio']) ?></p>

      <p class="propiedad-datos"><?= esc($ap['habitaciones'] ?? '—') ?> hab. · <?= esc($ap['banos'] ?? '—') ?> baños · <?= esc($ap['metros_cuadrados'] ?? '—') ?> m² · Piso <?= esc($ap['piso'] ?? '—') ?></p>

      <div class="propiedad-precio"><?php if($tipo !== 'Venta'): ?>

        <div><?= $precioAlquiler === null ? 'Alquiler a consultar' : 'RD$ '.number_format($precioAlquiler,2) ?> <small>/ mes</small></div>

      <?php endif; ?>

      <?php if($tipo !== 'Alquiler'): ?>

        <div><?= $precioVenta === null ? 'Venta a consultar' : 'RD$ '.number_format($precioVenta,2) ?> <small>venta</small></div>

      <?php endif; ?></div>

      <button type="button" class="propiedad-ver" data-ficha="<?= (int)$ap['id_apartamentos'] ?>">Ver ficha completa ↗</button>

    </div>

  </article>

  <?php endforeach; ?>

  </section>

  <div id="sinResultados" class="catalogo-vacio" <?= count($apartamentos) ? 'hidden' : '' ?>>No hay apartamentos disponibles que coincidan con los filtros.</div>

</main>

</div>

<div id="fichaFondo" class="ficha-fondo" role="presentation">

  <section class="ficha" role="dialog" aria-modal="true" aria-labelledby="fichaTitulo">

    <button type="button" id="cerrarFicha" class="ficha-cerrar" aria-label="Cerrar ficha">×</button>

    <div id="fichaImagen"></div>

    <div class="ficha-cuerpo"><h2 id="fichaTitulo"></h2><p id="fichaLugar"></p><div id="fichaPrecio" class="propiedad-precio"></div><div id="fichaDetalles" class="ficha-detalles"></div><p id="fichaDescripcion"></p><div class="ficha-acciones" id="fichaAcciones"></div></div>

  </section>

</div>

<div id="solicitudFondo" class="solicitud-fondo">

  <section class="solicitud-caja" role="dialog" aria-modal="true" aria-labelledby="solicitudTitulo">

    <button type="button" id="cerrarSolicitud" class="ficha-cerrar" aria-label="Cerrar">×</button>

    <h2 id="solicitudTitulo">Nueva solicitud</h2>

    <form id="formSolicitud">

      <input type="hidden" name="ajax" value="solicitud">
        <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_catalogo']) ?>">

      <input type="hidden" name="apartamento_id" id="solApartamento">

      <input type="hidden" name="tipo_solicitud" id="solTipo">

      <input type="hidden" name="operacion" id="solOperacion">

      <label>Cliente que solicita</label>

      <div class="solicitud-cliente" aria-live="polite">

        <?= $clienteActual ? esc($clienteActual['nombres'] . ' ' . $clienteActual['apellidos']) : 'Tu cuenta no tiene una persona activa asociada' ?>

      </div>

      <div id="camposVisita">

        <label for="solFecha">Fecha de visita *</label>

        <input id="solFecha" type="date" name="fecha_visita">

        <label for="solHora">Hora de visita *</label>

        <input id="solHora" type="time" name="hora_visita">

      </div>

      <label for="solObservaciones">Observaciones (opcional)</label>

      <textarea id="solObservaciones" name="observaciones" rows="3" maxlength="500" placeholder="Escribe algún detalle de la solicitud"></textarea>

      <p class="solicitud-error" id="solError" role="alert" hidden></p>

      <button type="submit" class="catalogo-boton" id="solGuardar" <?= $clienteActual ? '' : 'disabled' ?>>Enviar solicitud</button>

    </form>

  </section>

</div>

<script>

const propiedades = <?= json_encode(array_map(static function($a){

  return [

    'id'=>(int)$a['id_apartamentos'], 'numero'=>$a['numero'], 'edificio'=>$a['edificio'],

    'condominio'=>$a['condominio'], 'piso'=>$a['piso'], 'habitaciones'=>$a['habitaciones'],

    'banos'=>$a['banos'], 'metros'=>$a['metros_cuadrados'], 'descripcion'=>$a['descripcion'],

    'precioAlquiler'=>$a['precio_alquiler'] === null ? null : (float)$a['precio_alquiler'],

    'precioVenta'=>$a['precio_venta'] === null ? null : (float)$a['precio_venta'], 'tipo'=>$a['tipo_operacion'],

    'imagen'=>fotoApartamento($a['imagen'])

  ];

}, $apartamentos), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

const filtroOperacion=document.getElementById('filtroOperacion');

const buscar=document.getElementById('buscar'), filtro=document.getElementById('filtroCondominio'), orden=document.getElementById('orden');

const tarjetas=document.getElementById('tarjetas'), contador=document.getElementById('contador'), vacio=document.getElementById('sinResultados');

const normalizar=t=>(t||'').toString().normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();

function aplicarFiltros(){

  const q=normalizar(buscar.value.trim()), c=filtro.value;

  const items=Array.from(tarjetas.querySelectorAll('.propiedad'));

  items.sort((a,b)=>{

    if(orden.value==='precio_asc')return ((a.dataset.precio===''?Infinity:Number(a.dataset.precio))-(b.dataset.precio===''?Infinity:Number(b.dataset.precio)));

    if(orden.value==='precio_desc')return (Number(b.dataset.precio||-1)-Number(a.dataset.precio||-1));

    return Number(b.dataset.id)-Number(a.dataset.id);

  });

  let visibles=0;

  for(const item of items){

    const mostrar=normalizar(item.dataset.busqueda).includes(q)&&(!c||item.dataset.condominio===c)&&(!filtroOperacion.value||item.dataset.operacion===filtroOperacion.value||item.dataset.operacion==='Ambos');

    item.hidden=!mostrar;

    if(mostrar)visibles++;

    tarjetas.appendChild(item);

  }

  contador.textContent=visibles+' '+(visibles===1?'propiedad disponible':'propiedades disponibles');

  vacio.hidden=visibles!==0;

}

[buscar,filtro,orden,filtroOperacion].forEach(el=>el.addEventListener(el===buscar?'input':'change',aplicarFiltros));

const fondo=document.getElementById('fichaFondo'), cerrar=document.getElementById('cerrarFicha');

function colocarTexto(id,texto){document.getElementById(id).textContent=texto;}

const moneda=n=>'RD$ '+Number(n).toLocaleString('es-DO',{minimumFractionDigits:2,maximumFractionDigits:2});

document.querySelectorAll('[data-ficha]').forEach(btn=>btn.addEventListener('click',()=>{

  const p=propiedades.find(x=>x.id===Number(btn.dataset.ficha)); if(!p)return;

  colocarTexto('fichaTitulo',p.edificio+' · Apartamento '+p.numero);

  colocarTexto('fichaLugar',p.condominio);

  const precios=[];

  if(p.tipo!=='Venta') precios.push('Alquiler: '+(p.precioAlquiler===null?'A consultar':moneda(p.precioAlquiler)+' / mes'));

  if(p.tipo!=='Alquiler') precios.push('Venta: '+(p.precioVenta===null?'A consultar':moneda(p.precioVenta)));

  colocarTexto('fichaPrecio',precios.join(' · '));

  colocarTexto('fichaDescripcion',p.descripcion||'Sin descripción adicional.');

  const detalles=document.getElementById('fichaDetalles'); detalles.replaceChildren();

  for(const [etiqueta,valor] of [['Piso',p.piso],['Habitaciones',p.habitaciones],['Baños',p.banos],['Superficie',p.metros===null?null:p.metros+' m²']]){

    const celda=document.createElement('div');celda.textContent=etiqueta+': '+(valor??'No indicado');detalles.appendChild(celda);

  }

  const imgCont=document.getElementById('fichaImagen');imgCont.replaceChildren();

  if(p.imagen){const img=document.createElement('img');img.src=p.imagen;img.alt='Apartamento '+p.numero;imgCont.appendChild(img);}

  const acciones=document.getElementById('fichaAcciones');

  acciones.replaceChildren();

  const agregar=(texto,tipo,operacion,secundario=false)=>{

    const boton=document.createElement('button');boton.type='button';boton.textContent=texto;

    if(secundario)boton.className='secundario';

    boton.addEventListener('click',()=>abrirSolicitud(p.id,tipo,operacion));

    acciones.appendChild(boton);

  };

  agregar('📅 Agendar visita','visita','',true);

  if(p.tipo==='Alquiler'||p.tipo==='Ambos') agregar('Rentar','operacion','Alquiler');

  if(p.tipo==='Venta'||p.tipo==='Ambos') agregar('Comprar','operacion','Venta');

  fondo.classList.add('abierto');cerrar.focus();

}));

function cerrarModal(){fondo.classList.remove('abierto');}

cerrar.addEventListener('click',cerrarModal);

fondo.addEventListener('click',e=>{if(e.target===fondo)cerrarModal();});

document.addEventListener('keydown',e=>{if(e.key==='Escape')cerrarModal();});

const solicitudFondo=document.getElementById('solicitudFondo');

const formSolicitud=document.getElementById('formSolicitud');

function abrirSolicitud(id,tipo,operacion){

  formSolicitud.reset();

  document.getElementById('solApartamento').value=id;

  document.getElementById('solTipo').value=tipo;

  document.getElementById('solOperacion').value=operacion;

  const visita=tipo==='visita';

  document.getElementById('solicitudTitulo').textContent=visita?'Agendar visita':(operacion==='Venta'?'Solicitar compra':'Solicitar alquiler');

  document.getElementById('camposVisita').hidden=!visita;

  document.getElementById('solFecha').required=visita;

  document.getElementById('solHora').required=visita;

  document.getElementById('solFecha').min=new Date(Date.now()-new Date().getTimezoneOffset()*60000).toISOString().slice(0,10);

  document.getElementById('solError').hidden=true;

  solicitudFondo.classList.add('abierto');

  (visita ? document.getElementById('solFecha') : document.getElementById('solObservaciones')).focus();

}

function cerrarSolicitud(){solicitudFondo.classList.remove('abierto');}

document.getElementById('cerrarSolicitud').addEventListener('click',cerrarSolicitud);

solicitudFondo.addEventListener('click',e=>{if(e.target===solicitudFondo)cerrarSolicitud();});

document.addEventListener('keydown',e=>{if(e.key==='Escape')cerrarSolicitud();});

formSolicitud.addEventListener('submit', async e => {
    e.preventDefault();
    if (!formSolicitud.reportValidity()) return;

    const boton = document.getElementById('solGuardar');
    const error = document.getElementById('solError');
    boton.disabled = true;
    boton.textContent = 'Enviando...';
    error.hidden = true;

    try {
        const respuesta = await fetch(window.location.pathname, {
            method: 'POST',
            body: new FormData(formSolicitud),
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        });
        const datos = await respuesta.json();
        if (!respuesta.ok || !datos.ok) {
            throw new Error(datos.error || 'No se pudo enviar la solicitud.');
        }

        cerrarSolicitud();
        cerrarModal();
        const mensaje = datos.tipo === 'visita'
            ? 'Tu solicitud de visita ha sido enviada correctamente. Próximamente nos estaremos comunicando contigo.'
            : datos.operacion === 'Venta'
                ? 'Tu solicitud de compra ha sido enviada correctamente. Próximamente nos estaremos comunicando contigo.'
                : 'Tu solicitud de alquiler ha sido enviada correctamente. Próximamente nos estaremos comunicando contigo.';

        if (typeof Swal !== 'undefined') {
            await Swal.fire({
                icon: 'success',
                title: '¡Solicitud enviada!',
                text: mensaje,
                confirmButtonText: 'Aceptar',
                confirmButtonColor: '#0F382B',
                allowOutsideClick: false
            });
        } else {
            alert('¡Solicitud enviada!\n\n' + mensaje);
        }
        formSolicitud.reset();
    } catch (err) {
        error.textContent = err.message || 'No se pudo enviar la solicitud.';
        error.hidden = false;
    } finally {
        boton.disabled = false;
        boton.textContent = 'Enviar solicitud';
    }
});

</script>

</body>

</html>
