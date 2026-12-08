<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../conf/conexion.php';

if (empty($_SESSION['logged_in'])) {
    header('Location: ../login/login.php');
    exit;
}

function h($valor) {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$idUsuario = (int)($_SESSION['id_usuarios'] ?? $_SESSION['id_usuario'] ?? 0);
$nombreUsuario = (string)($_SESSION['usuario'] ?? '');
if ($idUsuario <= 0 && $nombreUsuario === '') {
    http_response_code(403);
    exit('No se pudo identificar la sesión. Inicia sesión nuevamente.');
}

try {
    if ($idUsuario > 0) {
        $stmt = $conexion->prepare("SELECT p.id_personas, p.nombres, p.apellidos, r.nombre AS rol_real
            FROM usuario u
            INNER JOIN persona p ON p.id_personas = u.persona_id
            INNER JOIN role r ON r.id_roles = u.id_rol
            WHERE u.id_usuarios = ? AND u.activo = 1 AND p.activo = 1 LIMIT 1");
        $stmt->bind_param('i', $idUsuario);
    } else {
        $stmt = $conexion->prepare("SELECT p.id_personas, p.nombres, p.apellidos, r.nombre AS rol_real
            FROM usuario u
            INNER JOIN persona p ON p.id_personas = u.persona_id
            INNER JOIN role r ON r.id_roles = u.id_rol
            WHERE u.usuario = ? AND u.activo = 1 AND p.activo = 1 LIMIT 1");
        $stmt->bind_param('s', $nombreUsuario);
    }
    $stmt->execute();
    $cliente = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$cliente || strcasecmp(trim((string)$cliente['rol_real']), 'Cliente') !== 0) {
        http_response_code(403);
        exit('Acceso reservado para clientes activos.');
    }

    // El menú compartido utiliza el rol de la sesión.
    $_SESSION['rol'] = 'Cliente';
    $idPersona = (int)$cliente['id_personas'];

    // El mantenimiento pertenece al contrato vinculado a la solicitud.
    // Se comprueban cliente, apartamento, operación y contrato activo.
    // Si no existe contrato coincidente, el valor será NULL.
    $stmt = $conexion->prepare("SELECT
            sp.id_solicitudes,
            sp.apartamento_id,
            sp.tipo_operacion,
            sp.fecha_solicitud,
            a.numero,
            a.piso,
            a.habitaciones,
            a.banos,
            a.precio_alquiler,
            (SELECT ct.monto_mantenimiento
             FROM contrato ct
             WHERE ct.solicitud_id = sp.id_solicitudes
               AND ct.apartamento_id = sp.apartamento_id
               AND ct.persona_id = sp.persona_id
               AND ct.tipo_operacion = sp.tipo_operacion
               AND ct.activo = 1
               AND ct.estado = 'Activo'
             ORDER BY ct.id_contratos DESC
             LIMIT 1) AS cuota_mantenimiento,
            e.nombre AS edificio,
            c.nombre AS condominio
        FROM solicitud_propiedad sp
        INNER JOIN apartamento a ON a.id_apartamentos = sp.apartamento_id
        INNER JOIN edificio e ON e.id_edificios = a.edificio_id
        INNER JOIN condominio c ON c.id_condominios = e.condominio_id
        WHERE sp.persona_id = ?
          AND sp.estado = 'Aprobada'
          AND sp.activo = 1
        ORDER BY sp.fecha_solicitud DESC, sp.id_solicitudes DESC");
    $stmt->bind_param('i', $idPersona);
    $stmt->execute();
    $propiedades = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (Throwable $error) {
    error_log('VIORA administrar_propiedad: ' . $error->getMessage());
    http_response_code(500);
    exit('No se pudieron consultar tus propiedades. Revisa el registro de errores de PHP.');
}

$totalAlquileres = 0;
$totalCompras = 0;
foreach ($propiedades as $propiedad) {
    if ($propiedad['tipo_operacion'] === 'Alquiler') {
        $totalAlquileres++;
    } else {
        $totalCompras++;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administrar mi propiedad | VIORA</title>
    <link rel="stylesheet" href="../estilos/styleP.css?v=12">
    <style>
        :root { --v-verde:#0f382b; --v-verde-claro:#1b5542; --v-verde-medio:#2A7D68; --v-fondo:#f4f6f5; --v-borde:#dfe9e3; --v-gris:#667c70; --v-gris-claro:#8fa39e; --v-blanco:#fff; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--v-fondo); color:#1a1a1a; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI','Roboto','Oxygen','Ubuntu','Cantarell','Helvetica Neue',sans-serif; }
        .diseño { display:flex; min-height:100vh; width:100%; align-items:stretch; }
        .diseño > .barra-lateral { flex-shrink:0; }
        .propiedad-contenido { flex:1; min-width:0; padding:32px; }
        .propiedad-cabecera { display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:16px; margin-bottom:28px; }
        .propiedad-cabecera h1 { margin:0 0 8px; font-size:32px; background:linear-gradient(135deg,var(--v-verde) 0%,var(--v-verde-medio) 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;font-weight:800; }
        .propiedad-subtitulo { margin:0; color:var(--v-gris-claro); font-size:14px; line-height:1.6;font-weight:500; }
        .propiedad-enlace { display:inline-flex; align-items:center; justify-content:center; text-decoration:none; padding:12px 20px; border-radius:10px; background:linear-gradient(135deg,var(--v-verde) 0%,var(--v-verde-claro) 100%); color:var(--v-blanco); font-weight:800; font-size:13px;box-shadow:0 4px 12px rgba(15,56,43,0.15);transition:all 0.3s cubic-bezier(0.4,0,0.2,1);text-transform:uppercase;letter-spacing:0.5px; }
        .propiedad-enlace:hover { box-shadow:0 8px 20px rgba(15,56,43,0.25);transform:translateY(-2px); }
        .propiedad-resumen { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:16px; margin-bottom:28px; }
        .propiedad-indicador { background:var(--v-blanco); border:1.5px solid var(--v-borde); border-radius:12px; padding:22px;box-shadow:0 2px 8px rgba(15,56,43,0.06);border-left:4px solid var(--v-verde-medio);transition:all 0.3s cubic-bezier(0.4,0,0.2,1); }
        .propiedad-indicador:hover{box-shadow:0 8px 16px rgba(15,56,43,0.12);transform:translateY(-2px)}
        .propiedad-indicador strong { display:block; font-size:28px; background:linear-gradient(135deg,var(--v-verde) 0%,var(--v-verde-medio) 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;font-weight:800; margin-bottom:6px; }
        .propiedad-indicador span { font-size:12px; color:var(--v-gris-claro);text-transform:uppercase;letter-spacing:0.5px;font-weight:700; }
        .propiedad-seccion { margin:0 0 20px; font-size:20px; color:var(--v-verde);font-weight:800;text-transform:uppercase;letter-spacing:0.5px; }
        .propiedad-tarjetas { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr)); gap:18px; align-items:stretch; }
        .propiedad-tarjeta { background:var(--v-blanco); border:1.5px solid var(--v-borde); border-radius:14px; padding:24px;box-shadow:0 2px 8px rgba(15,56,43,0.06);min-width:0;transition:all 0.3s cubic-bezier(0.4,0,0.2,1);overflow:hidden;position:relative; }
        .propiedad-tarjeta::before{content:'';position:absolute;top:0;left:0;right:0;height:4px;background:linear-gradient(90deg,var(--v-verde) 0%,var(--v-verde-medio) 100%);opacity:0;transition:opacity 0.3s}
        .propiedad-tarjeta:hover{box-shadow:0 8px 20px rgba(15,56,43,0.15);transform:translateY(-4px);border-color:var(--v-verde-claro)}
        .propiedad-tarjeta:hover::before{opacity:1}
        .propiedad-tarjeta h2 { color:var(--v-verde); font-size:18px; line-height:1.35; margin:14px 0 8px;font-weight:800; }
        .propiedad-etiqueta { display:inline-flex; background:linear-gradient(135deg,rgba(42,125,104,0.15) 0%,rgba(27,85,66,0.1) 100%); color:var(--v-verde); border-radius:8px; padding:8px 12px; font-size:12px; font-weight:800;text-transform:uppercase;letter-spacing:0.5px; }
        .propiedad-ubicacion { color:var(--v-gris); font-size:14px; margin:0 0 16px;font-weight:500; }
        .propiedad-detalles { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px; }
        .propiedad-detalles span { background:linear-gradient(135deg,rgba(15,56,43,0.05) 0%,rgba(42,125,104,0.03) 100%); padding:8px 11px; border-radius:8px; color:var(--v-verde);border:1px solid #e3ebe7; font-size:12px;font-weight:700; }
        .propiedad-pagos { border-top:2px solid var(--v-borde); padding-top:16px; margin-top:16px; }
        .propiedad-pagos h3 { color:var(--v-verde); font-size:16px; margin:4px 0 16px;font-weight:800;text-transform:uppercase;letter-spacing:0.5px; }
        .propiedad-fila { display:flex; align-items:baseline; justify-content:space-between; gap:12px; margin:12px 0; font-size:14px;font-weight:600; }
        .propiedad-fila strong { text-align:right; background:linear-gradient(135deg,var(--v-verde) 0%,var(--v-verde-medio) 100%);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text; }
        .propiedad-aviso { background:linear-gradient(135deg,rgba(42,125,104,0.1) 0%,rgba(27,85,66,0.08) 100%); border:1.5px solid var(--v-verde-medio);border-radius:10px; padding:14px; color:var(--v-verde);font-weight:600; font-size:13px; line-height:1.6; margin:16px 0 0; }
        .propiedad-vacio { background:var(--v-blanco); border:2px dashed var(--v-borde); border-radius:14px; padding:40px; color:var(--v-gris); text-align:center;font-weight:600; }
        .propiedad-vacio a { color:var(--v-verde); font-weight:800; }
        @media (max-width:900px) { .propiedad-contenido { padding:24px; }.propiedad-resumen{grid-template-columns:repeat(2,1fr)} }
        @media (max-width:650px) { .diseño { flex-direction:column; } .propiedad-resumen { grid-template-columns:1fr; } .propiedad-contenido { padding:20px; } .propiedad-cabecera{flex-direction:column} }
    </style>
</head>
<body>
<div class="diseño">
    <?php $menuActivo = 'administrar_propiedad'; include __DIR__ . '/menu_lateral.php'; ?>
    <main class="propiedad-contenido">
        <header class="propiedad-cabecera">
            <div>
                <h1>Administrar mi propiedad</h1>
                <p class="propiedad-subtitulo">Hola, <?= h($cliente['nombres']) ?>. Consulta las propiedades que tienes aprobadas en VIORA.</p>
            </div>
            <a class="propiedad-enlace" href="administrar_solicitudes.php">Ver mis solicitudes →</a>
        </header>

        <section class="propiedad-resumen" aria-label="Resumen de propiedades">
            <div class="propiedad-indicador"><strong><?= count($propiedades) ?></strong><span>Propiedades aprobadas</span></div>
            <div class="propiedad-indicador"><strong><?= $totalAlquileres ?></strong><span>Solicitudes de alquiler aprobadas</span></div>
            <div class="propiedad-indicador"><strong><?= $totalCompras ?></strong><span>Solicitudes de compra aprobadas</span></div>
        </section>

        <h2 class="propiedad-seccion">Mis propiedades aprobadas</h2>
        <?php if (!$propiedades): ?>
            <div class="propiedad-vacio">Todavía no tienes propiedades aprobadas. <a href="catalogo.php">Explorar propiedades disponibles</a>.</div>
        <?php else: ?>
            <section class="propiedad-tarjetas" aria-label="Listado de propiedades aprobadas">
                <?php foreach ($propiedades as $p): ?>
                    <article class="propiedad-tarjeta">
                        <span class="propiedad-etiqueta">✓ <?= $p['tipo_operacion'] === 'Alquiler' ? 'Alquiler aprobado' : 'Compra aprobada' ?></span>
                        <h2><?= h($p['edificio']) ?> · Apartamento <?= h($p['numero']) ?></h2>
                        <p class="propiedad-ubicacion"><?= h($p['condominio']) ?></p>
                        <div class="propiedad-detalles">
                            <?php if ($p['piso'] !== null): ?><span>Piso <?= h($p['piso']) ?></span><?php endif; ?>
                            <?php if ($p['habitaciones'] !== null): ?><span><?= h($p['habitaciones']) ?> habitaciones</span><?php endif; ?>
                            <?php if ($p['banos'] !== null): ?><span><?= h($p['banos']) ?> baños</span><?php endif; ?>
                        </div>
                        <?php if ($p['tipo_operacion'] === 'Alquiler'): ?>
                            <div class="propiedad-pagos">
                                <h3>Pagos de la propiedad</h3>
                                <div class="propiedad-fila"><span>Renta mensual</span><strong><?= $p['precio_alquiler'] === null ? 'Por definir' : 'RD$ ' . number_format((float)$p['precio_alquiler'], 2) ?></strong></div>
                                <div class="propiedad-fila"><span>Mantenimiento mensual</span><strong><?= ($p['cuota_mantenimiento'] === null || (float)$p['cuota_mantenimiento'] <= 0) ? 'Por definir' : 'RD$ ' . number_format((float)$p['cuota_mantenimiento'], 2) ?></strong></div>
                            </div>
                        <?php else: ?>
                            <div class="propiedad-pagos">
                                <h3>Mantenimiento de la propiedad</h3>
                                <div class="propiedad-fila"><span>Mantenimiento mensual</span><strong><?= ($p['cuota_mantenimiento'] === null || (float)$p['cuota_mantenimiento'] <= 0) ? 'Por definir' : 'RD$ ' . number_format((float)$p['cuota_mantenimiento'], 2) ?></strong></div>
                            </div>
                            <p class="propiedad-aviso">Esta solicitud de compra fue aprobada. No se aplica renta mensual. El mantenimiento se consulta del contrato activo correspondiente; los cobros aún no están habilitados.</p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
