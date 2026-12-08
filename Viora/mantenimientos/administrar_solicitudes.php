<?php
session_start();
require_once '../conf/conexion.php';

if (empty($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../login/login.php');
    exit;
}

function e($valor) {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$rol = mb_strtolower(trim((string)($_SESSION['rol'] ?? '')), 'UTF-8');
if ($rol !== 'cliente') {
    http_response_code(403);
    exit('Acceso exclusivo para clientes.');
}

$idUsuario = (int)($_SESSION['id_usuarios'] ?? $_SESSION['id_usuario'] ?? 0);
$usuarioSesion = (string)($_SESSION['usuario'] ?? '');
if ($idUsuario <= 0 && $usuarioSesion === '') {
    http_response_code(403);
    exit('No se pudo identificar la sesión. Vuelve a iniciar sesión.');
}

try {
    if ($idUsuario > 0) {
        $stmt = $conexion->prepare('SELECT p.id_personas, p.nombres, p.apellidos FROM usuario u JOIN persona p ON p.id_personas = u.persona_id WHERE u.id_usuarios = ? AND u.activo = 1 AND p.activo = 1 LIMIT 1');
        $stmt->bind_param('i', $idUsuario);
    } else {
        $stmt = $conexion->prepare('SELECT p.id_personas, p.nombres, p.apellidos FROM usuario u JOIN persona p ON p.id_personas = u.persona_id WHERE u.usuario = ? AND u.activo = 1 AND p.activo = 1 LIMIT 1');
        $stmt->bind_param('s', $usuarioSesion);
    }
    $stmt->execute();
    $cliente = $stmt->get_result()->fetch_assoc();
    if (!$cliente) {
        http_response_code(403);
        exit('Tu usuario no está vinculado a un cliente activo.');
    }
    $personaId = (int)$cliente['id_personas'];

    // Los nombres de columnas coinciden con la estructura real de phpMyAdmin.
    $sql = "SELECT 'propiedad' AS categoria, sp.id_solicitudes AS id,
                   sp.tipo_operacion AS tipo, sp.estado,
                   sp.fecha_solicitud AS fecha, sp.observaciones,
                   a.numero, ed.nombre AS edificio, co.nombre AS condominio
            FROM solicitud_propiedad sp
            JOIN apartamento a ON a.id_apartamentos = sp.apartamento_id
            JOIN edificio ed ON ed.id_edificios = a.edificio_id
            JOIN condominio co ON co.id_condominios = ed.condominio_id
            WHERE sp.persona_id = ?
            UNION ALL
            SELECT 'visita' AS categoria, v.id_visita AS id,
                   'Visita' AS tipo, v.estado,
                   v.fecha_solicitud AS fecha, v.observaciones,
                   a.numero, ed.nombre AS edificio, co.nombre AS condominio
            FROM visita_propiedad v
            JOIN apartamento a ON a.id_apartamentos = v.apartamento_id
            JOIN edificio ed ON ed.id_edificios = a.edificio_id
            JOIN condominio co ON co.id_condominios = ed.condominio_id
            WHERE v.persona_id = ?
            ORDER BY fecha DESC, id DESC";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param('ii', $personaId, $personaId);
    $stmt->execute();
    $solicitudes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $ex) {
    error_log('VIORA administrar_solicitudes: ' . $ex->getMessage());
    http_response_code(500);
    exit('No se pudieron consultar las solicitudes. Revisa el registro de errores de PHP.');
}

$estados = ['Todas', 'Pendiente', 'En revision', 'Aprobada', 'Rechazada', 'Cancelada'];
$totales = array_fill_keys($estados, 0);
$totales['Todas'] = count($solicitudes);
foreach ($solicitudes as $s) {
    if (isset($totales[$s['estado']])) {
        $totales[$s['estado']]++;
    }
}
function etiquetaEstado($estado) {
    return $estado === 'En revision' ? 'En revisión' : $estado;
}
function claseEstado($estado) {
    return match ($estado) {
        'Pendiente' => 'pendiente',
        'En revision' => 'revision',
        'Aprobada' => 'aprobada',
        'Rechazada' => 'rechazada',
        'Cancelada' => 'cancelada',
        default => ''
    };
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Administrar solicitudes | VIORA</title>
<link rel="stylesheet" href="../estilos/styleP.css?v=7">
<style>
:root{--verde:#0f382b;--verde-claro:#1b5542;--verde-medio:#2A7D68;--fondo:#f4f6f5;--borde:#e0e9e4;--gris:#64756f;--gris-claro:#8fa39e;--blanco:#fff}
*{box-sizing:border-box}
body{margin:0;background:var(--fondo);color:#1a1a1a;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI','Roboto','Oxygen','Ubuntu','Cantarell','Helvetica Neue',sans-serif}
.solicitudes-contenido{padding:32px;min-width:0;flex:1}
.cabecera{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap;margin-bottom:28px}
.solicitudes-contenido h1{font-size:32px;margin:0 0 8px;background:linear-gradient(135deg,var(--verde) 0%,var(--verde-medio) 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;font-weight:800}
.subtitulo{font-size:14px;color:var(--gris-claro);margin:0;font-weight:500}
.enlace{display:inline-flex;align-items:center;justify-content:center;text-decoration:none;background:linear-gradient(135deg,var(--verde) 0%,var(--verde-claro) 100%);color:var(--blanco);padding:12px 20px;border-radius:10px;font-size:13px;font-weight:700;box-shadow:0 4px 12px rgba(15,56,43,0.15);transition:all 0.3s cubic-bezier(0.4,0,0.2,1);text-transform:uppercase;letter-spacing:0.5px;gap:8px}
.enlace:hover{box-shadow:0 8px 20px rgba(15,56,43,0.25);transform:translateY(-2px)}
.resumen{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:28px}
.resumen-item{background:var(--blanco);border:1px solid var(--borde);border-radius:12px;padding:20px;box-shadow:0 2px 8px rgba(15,56,43,0.06);transition:all 0.3s cubic-bezier(0.4,0,0.2,1);border-left:4px solid var(--verde-medio)}
.resumen-item:hover{box-shadow:0 8px 16px rgba(15,56,43,0.12);transform:translateY(-2px)}
.resumen-item strong{display:block;font-size:28px;background:linear-gradient(135deg,var(--verde) 0%,var(--verde-medio) 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;font-weight:800;margin-bottom:6px}
.resumen-item span{color:var(--gris-claro);font-size:12px;text-transform:uppercase;letter-spacing:0.5px;font-weight:700}
.panel{background:var(--blanco);border:1px solid var(--borde);border-radius:12px;padding:20px;margin-bottom:24px;box-shadow:0 2px 8px rgba(15,56,43,0.06)}
.filtros{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.filtro{border:2px solid #d7e5dd;background:var(--blanco);color:var(--verde);border-radius:10px;padding:10px 16px;cursor:pointer;font-weight:700;font-size:13px;transition:all 0.3s cubic-bezier(0.4,0,0.2,1);text-transform:uppercase;letter-spacing:0.5px}
.filtro:hover{border-color:var(--verde);background:rgba(15,56,43,0.05)}
.filtro.activo{background:linear-gradient(135deg,var(--verde) 0%,var(--verde-claro) 100%);color:var(--blanco);border-color:var(--verde);box-shadow:0 4px 12px rgba(15,56,43,0.2)}
.lista{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:18px}
.tarjeta{background:var(--blanco);border:1.5px solid var(--borde);border-radius:12px;padding:20px;box-shadow:0 2px 8px rgba(15,56,43,0.06);transition:all 0.3s cubic-bezier(0.4,0,0.2,1);overflow:hidden;position:relative}
.tarjeta::before{content:'';position:absolute;top:0;left:0;right:0;height:4px;background:linear-gradient(90deg,var(--verde) 0%,var(--verde-medio) 100%);opacity:0;transition:opacity 0.3s}
.tarjeta:hover{box-shadow:0 8px 20px rgba(15,56,43,0.15);transform:translateY(-4px);border-color:var(--verde-claro)}
.tarjeta:hover::before{opacity:1}
.tarjeta h2{font-size:17px;color:var(--verde);margin:12px 0 8px;font-weight:800}
.tarjeta p{font-size:14px;color:var(--gris);line-height:1.6;margin:8px 0}
.fila{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap;margin-bottom:12px}
.codigo{font-size:11px;color:var(--gris-claro);text-transform:uppercase;font-weight:800;letter-spacing:1px}
.estado{font-size:12px;font-weight:800;border-radius:8px;padding:6px 12px;background:#edf0ef;color:#4f5d57;text-transform:uppercase;letter-spacing:0.5px;display:inline-block}
.estado.pendiente{background:#fff4e0;color:#9d5600;border:1px solid #ffd9a3}
.estado.revision{background:#e8efff;color:#3157a2;border:1px solid #b3d9ff}
.estado.aprobada{background:#e1f8ed;color:#0d6e49;border:1px solid #a3e9d1}
.estado.rechazada{background:#ffe8e8;color:#a32929;border:1px solid #ffb3b3}
.estado.cancelada{background:#f0f0f0;color:#555;border:1px solid #d0d0d0}
.detalle{margin:16px 0;padding:14px;border-radius:10px;background:linear-gradient(135deg,rgba(15,56,43,0.05) 0%,rgba(42,125,104,0.03) 100%);font-size:13px;line-height:1.7;border-left:4px solid var(--verde-medio);border:1px solid #e8efe9;border-left:4px solid var(--verde-medio)}
.detalle strong{color:var(--verde);font-weight:800;text-transform:uppercase;letter-spacing:0.5px;font-size:11px;display:block;margin-bottom:4px}
.accion{display:inline-block;background:linear-gradient(135deg,var(--verde) 0%,var(--verde-claro) 100%);color:var(--blanco);border-radius:8px;padding:11px 16px;text-decoration:none;font-size:13px;font-weight:800;transition:all 0.3s cubic-bezier(0.4,0,0.2,1);text-transform:uppercase;letter-spacing:0.5px;box-shadow:0 4px 12px rgba(15,56,43,0.15);margin-top:12px}
.accion:hover{box-shadow:0 8px 20px rgba(15,56,43,0.25);transform:translateY(-2px)}
.vacio{padding:50px 30px;text-align:center;background:var(--blanco);border:2px dashed var(--borde);border-radius:12px;color:var(--gris);font-size:16px;font-weight:600}
.tarjeta[hidden],.vacio[hidden]{display:none!important}
@media(max-width:768px){.solicitudes-contenido{padding:20px}.lista{grid-template-columns:1fr}.cabecera{flex-direction:column}.resumen{grid-template-columns:repeat(2,1fr)}}
@media(max-width:480px){.resumen{grid-template-columns:1fr}.filtros{flex-direction:column}.filtro{width:100%}}
</style>
</head>
<body>
<div class="diseño">
<?php $menuActivo='administrar_solicitudes'; include 'menu_lateral.php'; ?>
<main class="solicitudes-contenido">
  <header class="cabecera">
    <div><h1>Administrar solicitudes</h1><p class="subtitulo">Hola, <?= e($cliente['nombres']) ?>. Consulta aquí el estado de tus solicitudes.</p></div>
    <a class="enlace" href="catalogo.php">Ver propiedades disponibles</a>
  </header>
  <section class="resumen" aria-label="Resumen de solicitudes">
    <?php foreach (['Todas','Pendiente','En revision','Aprobada','Rechazada'] as $estado): ?>
      <div class="resumen-item"><strong><?= (int)$totales[$estado] ?></strong><span><?= e($estado === 'Todas' ? 'Total de solicitudes' : etiquetaEstado($estado)) ?></span></div>
    <?php endforeach; ?>
  </section>
  <section class="panel" aria-label="Filtros">
    <div class="filtros">
      <?php foreach ($estados as $estado): ?>
      <button type="button" class="filtro <?= $estado === 'Todas' ? 'activo' : '' ?>" data-estado="<?= e($estado) ?>" aria-pressed="<?= $estado === 'Todas' ? 'true' : 'false' ?>"><?= e(etiquetaEstado($estado)) ?></button>
      <?php endforeach; ?>
    </div>
  </section>
  <?php if (!$solicitudes): ?>
    <div class="vacio">Todavía no has enviado solicitudes. Visita el catálogo para encontrar una propiedad.</div>
  <?php else: ?>
  <section class="lista" id="listaSolicitudes" aria-label="Mis solicitudes">
    <?php foreach ($solicitudes as $s): ?>
    <?php $estado = (string)$s['estado']; $aprobada = $estado === 'Aprobada' && $s['categoria'] === 'propiedad'; ?>
    <article class="tarjeta" data-estado="<?= e($estado) ?>">
      <div class="fila"><span class="codigo"><?= $s['categoria'] === 'visita' ? 'VIS' : 'SOL' ?>-<?= e(str_pad((string)$s['id'], 4, '0', STR_PAD_LEFT)) ?></span><span class="estado <?= e(claseEstado($estado)) ?>"><?= e(etiquetaEstado($estado)) ?></span></div>
      <h2><?= e($s['edificio']) ?> · Apartamento <?= e($s['numero']) ?></h2>
      <p><?= e($s['condominio']) ?></p>
      <div class="detalle"><strong>Solicitud:</strong> <?= e($s['tipo'] === 'Venta' ? 'Compra' : $s['tipo']) ?><br><strong>Fecha:</strong> <?= e(date('d/m/Y', strtotime($s['fecha']))) ?><br><strong>Estado:</strong> <?= e(etiquetaEstado($estado)) ?></div>
      <?php if ($estado === 'Pendiente'): ?><p>Tu solicitud está pendiente de revisión por el administrador.</p>
      <?php elseif ($estado === 'En revision'): ?><p>El administrador está revisando tu solicitud.</p>
      <?php elseif ($estado === 'Rechazada'): ?><p>Tu solicitud no fue aprobada.</p>
      <?php elseif ($estado === 'Cancelada'): ?><p>Esta solicitud fue cancelada.</p>
      <?php elseif ($estado === 'Aprobada'): ?><p><?= $s['categoria'] === 'visita' ? 'Tu visita fue aprobada.' : 'Tu solicitud de propiedad fue aprobada.' ?></p><?php endif; ?>
      <?php if ($aprobada): ?><a class="accion" href="administrar_propiedad.php">Administrar mi propiedad →</a><?php endif; ?>
    </article>
    <?php endforeach; ?>
  </section>
  <div class="vacio" id="sinCoincidencias" hidden>No tienes solicitudes con este estado.</div>
  <?php endif; ?>
</main>
</div>
<script>
const botones = document.querySelectorAll('.filtro');
const tarjetas = document.querySelectorAll('.tarjeta[data-estado]');
const vacio = document.getElementById('sinCoincidencias');
botones.forEach(b => b.addEventListener('click', () => {
  botones.forEach(x => { const activo = x === b; x.classList.toggle('activo', activo); x.setAttribute('aria-pressed', String(activo)); });
  let visibles = 0;
  tarjetas.forEach(t => { const mostrar = b.dataset.estado === 'Todas' || t.dataset.estado === b.dataset.estado; t.hidden = !mostrar; if (mostrar) visibles++; });
  if (vacio) vacio.hidden = visibles > 0;
}));
</script>
</body>
</html>
