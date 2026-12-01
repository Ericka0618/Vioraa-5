<?php
declare(strict_types=1);

session_start();
if (($_SESSION['logged_in'] ?? false) !== true) {
    header('Location: ../login/login.php');
    exit;
}

require_once __DIR__ . '/../conf/conexion.php';
$idUsuario = (int) ($_SESSION['id_usuarios'] ?? $_SESSION['id_usuario'] ?? 0);
$cuenta = $conexion->execute_query(
    'SELECT r.nombre FROM usuario u JOIN role r ON r.id_roles = u.id_rol WHERE u.id_usuarios = ? AND u.activo = 1 AND r.activo = 1',
    [$idUsuario]
)->fetch_assoc();
$rolManual = strtolower(trim($cuenta['nombre'] ?? ''));
$adminManual = in_array($rolManual, ['administrador', 'admin'], true);
$manual = $_GET['manual'] ?? '';
$vista = $_GET['vista'] ?? 'indice';
if ((!$adminManual && $rolManual !== 'cliente') || ($manual === 'administrador' && !$adminManual)) {
    http_response_code(403);
    exit('No tienes permiso para consultar este manual.');
}

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
define('VIORA_MANUAL_AUTORIZADO', true);
$carpeta = __DIR__ . '/../conf/manuales';
$es = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$documentos = ['usuario', 'administrador'];
if (!is_string($manual) || !is_string($vista)
    || !in_array($vista, ['indice', 'leer', 'visor', 'pdf', 'descargar', 'imprimir', 'imagen'], true)
    || ($vista !== 'indice' && !in_array($manual, $documentos, true))
    || ($vista === 'indice' && $manual !== '')) {
    http_response_code(404);
    exit('Manual no encontrado.');
}

$leerManual = static function (string $tipo) use ($carpeta): array {
    $archivo = "$carpeta/$tipo/contenido.php";
    if (!is_file($archivo)) {
        http_response_code(503);
        exit('El manual no está disponible en este momento.');
    }
    return require $archivo;
};
$datos = $manual !== '' ? $leerManual($manual) : [];
$url = static fn(string $tipo, string $accion): string =>
    'manuales.php?' . http_build_query(['manual' => $tipo, 'vista' => $accion]);

if (in_array($vista, ['pdf', 'descargar', 'imagen'], true)) {
    session_write_close();
    $imagen = $_GET['id'] ?? null;
    if ($vista === 'imagen' && (!is_string($imagen) || !isset($datos['imagenes'][$imagen]))) {
        http_response_code(404);
        exit;
    }
    $nombre = $vista === 'imagen' ? $imagen : 'documento';
    $archivo = "$carpeta/$manual/$nombre.php";
    if (!is_file($archivo)) {
        http_response_code(404);
        exit;
    }
    $contenido = require $archivo;
    header('Content-Type: ' . ($vista === 'imagen' ? 'image/png' : 'application/pdf'));
    header('Content-Length: ' . strlen($contenido));
    if ($vista !== 'imagen') {
        header('Content-Disposition: ' . ($vista === 'descargar' ? 'attachment' : 'inline')
            . '; filename="' . $datos['archivo'] . '"');
    }
    echo $contenido;
    exit;
}

$acciones = ['leer' => 'Consultar manual', 'visor' => 'Visualizar PDF',
    'descargar' => 'Descargar PDF', 'imprimir' => 'Imprimir'];
$titulo = $datos['titulo'] ?? 'Manuales y ayuda';
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $es($titulo) ?> | VIORA</title>
<link rel="stylesheet" href="../estilos/styleP.css">
<link rel="stylesheet" href="../estilos/manuales.css">
<script src="manuales.js" defer></script>
</head>
<body class="<?= $vista === 'imprimir' ? 'ayuda-impresion' : '' ?>">
<div class="diseño">
<?php if ($vista !== 'imprimir') include __DIR__ . '/../mantenimientos/menu_lateral.php'; ?>
<main class="contenido ayuda">
<?php if ($vista !== 'indice'): ?>
    <a class="ayuda-volver" href="manuales.php">← Manuales y ayuda</a>
<?php endif; ?>
<h1><?= $es($titulo) ?></h1>
<?php if ($vista === 'indice'): ?>
    <div class="ayuda-tarjetas">
    <?php foreach ($adminManual ? $documentos : ['usuario'] as $tipo): $ficha = $leerManual($tipo); ?>
        <article class="ayuda-panel">
            <span class="ayuda-icono" aria-hidden="true"><?= $tipo === 'usuario' ? '▤' : '⚙' ?></span>
            <h2><?= $es($ficha['titulo']) ?></h2>
            <p><?= $es($ficha['descripcion']) ?></p>
            <p><?= (int) $ficha['paginas'] ?> páginas · Versión <?= $es($ficha['version']) ?>
                · <time datetime="<?= $es($ficha['fecha']) ?>"><?= $es($ficha['fecha_visible']) ?></time></p>
            <div class="ayuda-acciones">
            <?php foreach ($acciones as $accion => $texto): ?>
                <a href="<?= $es($url($tipo, $accion)) ?>"><?= $es($texto) ?></a>
            <?php endforeach; ?>
            </div>
        </article>
    <?php endforeach; ?>
    </div>
<?php elseif ($vista === 'visor'): ?>
    <div class="ayuda-acciones">
        <button type="button" id="ayuda-pantalla">Pantalla completa</button>
        <a href="<?= $es($url($manual, 'pdf')) ?>" target="_blank" rel="noopener">Abrir PDF en otra pestaña</a>
        <a href="<?= $es($url($manual, 'descargar')) ?>">Descargar PDF</a>
    </div>
    <iframe id="ayuda-pdf" title="<?= $es($titulo) ?>" src="<?= $es($url($manual, 'pdf')) ?>"></iframe>
<?php else: ?>
    <?php if ($vista === 'imprimir'): ?>
        <button type="button" id="ayuda-imprimir">Imprimir manual</button>
    <?php else: ?>
        <div class="ayuda-acciones">
        <?php foreach (array_slice($acciones, 1, null, true) as $accion => $texto): ?>
            <a href="<?= $es($url($manual, $accion)) ?>"><?= $es($texto) ?></a>
        <?php endforeach; ?>
        </div>
        <label class="ayuda-busqueda" for="ayuda-buscar">Buscar por módulo o funcionalidad</label>
        <input id="ayuda-buscar" type="search" autocomplete="off">
        <p id="ayuda-resultados" role="status"></p>
    <?php endif; ?>
    <nav class="ayuda-panel" aria-label="Índice del manual">
        <h2>Índice</h2>
        <ol>
        <?php foreach ($datos['capitulos'] as $capitulo): ?>
            <li data-ayuda-indice="<?= $es($capitulo['id']) ?>"><a href="#<?= $es($capitulo['id']) ?>"><?= $es($capitulo['titulo']) ?></a></li>
        <?php endforeach; ?>
        </ol>
    </nav>
    <?php foreach ($datos['capitulos'] as $numero => $capitulo): ?>
        <section class="ayuda-panel" id="<?= $es($capitulo['id']) ?>" data-ayuda-capitulo>
            <h2><?= $numero + 1 ?>. <?= $es($capitulo['titulo']) ?></h2>
            <dl>
                <dt>Objetivo</dt><dd><?= $es($capitulo['objetivo']) ?></dd>
                <dt>Ruta de acceso</dt><dd><?= $es($capitulo['ruta']) ?></dd>
                <dt>Requisitos previos</dt><dd><?= $es($capitulo['requisitos']) ?></dd>
            </dl>
            <ol>
            <?php foreach ($capitulo['pasos'] as $paso): ?>
                <li><?= $es($paso) ?></li>
            <?php endforeach; ?>
            </ol>
            <?php foreach ($capitulo['capturas'] as $id): ?>
                <figure>
                    <img <?= $vista === 'leer' ? 'loading="lazy"' : '' ?> src="<?= $es($url($manual, 'imagen') . '&id=' . rawurlencode($id)) ?>"
                        alt="<?= $es($datos['imagenes'][$id]) ?>">
                    <figcaption><?= $es($datos['imagenes'][$id]) ?></figcaption>
                </figure>
            <?php endforeach; ?>
            <dl>
                <dt>Resultado esperado</dt><dd><?= $es($capitulo['resultado']) ?></dd>
                <dt>Posibles errores</dt><dd><?= $es($capitulo['errores']) ?></dd>
            </dl>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
</main>
</div>
</body>
</html>
