<?php
// GeoGuard Pro - listado general de registros GPS y evidencias
require_once __DIR__ . '/api/conexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Si ya instalaste el modulo de usuarios, exige iniciar sesion.
if (is_file(__DIR__ . '/auth.php')) {
    require_once __DIR__ . '/auth.php';
    if (function_exists('require_login')) {
        require_login();
    }
}

function h($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('No se encontro la conexion $conn. Comprueba api/conexion.php.');
}
$conn->set_charset('utf8mb4');

$buscar = trim($_GET['buscar'] ?? '');
$tipo = trim($_GET['tipo'] ?? '');
$desde = trim($_GET['desde'] ?? '');
$hasta = trim($_GET['hasta'] ?? '');
$pagina = max(1, (int)($_GET['pagina'] ?? 1));
$porPagina = 25;
$offset = ($pagina - 1) * $porPagina;

$where = [];
$params = [];
$types = '';

if ($buscar !== '') {
    $where[] = '(dispositivo LIKE ? OR usuario LIKE ? OR tipo_evento LIKE ? OR notas LIKE ?)';
    $like = '%' . $buscar . '%';
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}
if ($tipo !== '') {
    $where[] = 'tipo_evento = ?';
    $params[] = $tipo;
    $types .= 's';
}
if ($desde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
    $where[] = 'DATE(fecha_captura) >= ?';
    $params[] = $desde;
    $types .= 's';
}
if ($hasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
    $where[] = 'DATE(fecha_captura) <= ?';
    $params[] = $hasta;
    $types .= 's';
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$countSql = "SELECT COUNT(*) AS total FROM registros_remotos" . $whereSql;
$countStmt = $conn->prepare($countSql);
if ($params) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$total = (int)$countStmt->get_result()->fetch_assoc()['total'];
$countStmt->close();

$totalPaginas = max(1, (int)ceil($total / $porPagina));
if ($pagina > $totalPaginas) {
    $pagina = $totalPaginas;
    $offset = ($pagina - 1) * $porPagina;
}

$sql = "SELECT id, dispositivo, usuario, tipo_evento, latitud, longitud,
               fecha_captura, foto_ruta, audio_ruta, notas
        FROM registros_remotos" . $whereSql . "
        ORDER BY id DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$bindParams = $params;
$bindTypes = $types . 'ii';
$bindParams[] = $porPagina;
$bindParams[] = $offset;
$stmt->bind_param($bindTypes, ...$bindParams);
$stmt->execute();
$result = $stmt->get_result();
$registros = [];
while ($row = $result->fetch_assoc()) $registros[] = $row;
$stmt->close();

$tipos = [];
$resTipos = $conn->query("SELECT DISTINCT tipo_evento FROM registros_remotos WHERE tipo_evento IS NOT NULL AND tipo_evento <> '' ORDER BY tipo_evento");
if ($resTipos) {
    while ($t = $resTipos->fetch_assoc()) $tipos[] = $t['tipo_evento'];
}

function urlPagina(int $p): string {
    $q = $_GET;
    $q['pagina'] = $p;
    return '?' . http_build_query($q);
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Todos los registros | GeoGuard Pro</title>
<style>
:root{--bg:#080d18;--panel:#111e31;--panel2:#17263b;--line:#2b3d56;--txt:#eef5ff;--muted:#9eb0c8;--blue:#38a9f5;--green:#20c997}
*{box-sizing:border-box}body{margin:0;background:linear-gradient(135deg,#071827,#11152b);color:var(--txt);font-family:Arial,sans-serif;padding:24px}
.wrap{max-width:1500px;margin:auto}.top{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:22px}
h1{margin:0;color:#58baff;font-size:28px}.sub{color:var(--muted);margin-top:7px}
a{color:#75c9ff;text-decoration:none}.btn{display:inline-block;background:#167ed0;color:white;padding:10px 14px;border-radius:9px;border:0;cursor:pointer}
.panel{background:var(--panel);border:1px solid var(--line);border-radius:15px;padding:18px;margin-bottom:18px}
.stats{display:flex;gap:12px;flex-wrap:wrap}.stat{background:var(--panel2);padding:14px 18px;border-radius:11px;min-width:170px}.stat strong{display:block;font-size:24px;margin-top:5px}.muted{color:var(--muted);font-size:13px}
.filters{display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:10px;align-items:end}
label{display:block;color:var(--muted);font-size:13px;margin-bottom:6px}input,select{width:100%;padding:11px;border-radius:8px;border:1px solid var(--line);background:#0a1728;color:white}
.tablewrap{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:1050px}th,td{text-align:left;padding:12px 10px;border-bottom:1px solid var(--line);font-size:13px;vertical-align:top}th{color:#8fcfff;background:#14243a;position:sticky;top:0}td small{display:block;color:var(--muted);margin-top:4px}.tag{display:inline-block;padding:5px 8px;border-radius:20px;background:#193a58;color:#a8dcff;font-size:11px}
.actions a{display:inline-block;margin:2px 7px 2px 0}.empty{text-align:center;padding:35px;color:var(--muted)}
.pager{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:16px}.pager .btn[aria-disabled=true]{opacity:.4;pointer-events:none}
@media(max-width:850px){body{padding:12px}.filters{grid-template-columns:1fr 1fr}.filters .wide{grid-column:1/-1}}
</style>
</head>
<body>
<div class="wrap">
<header class="top">
  <div><h1>Todos los registros</h1><div class="sub">Historial de ubicaciones y evidencias guardadas en GeoGuard Pro</div></div>
  <div><a class="btn" href="index.php">← Volver al panel</a></div>
</header>

<section class="panel stats">
  <div class="stat"><span class="muted">Registros encontrados</span><strong><?= number_format($total) ?></strong></div>
  <div class="stat"><span class="muted">Página actual</span><strong><?= $pagina ?> / <?= $totalPaginas ?></strong></div>
  <div class="stat"><span class="muted">Filas por página</span><strong><?= $porPagina ?></strong></div>
</section>

<section class="panel">
<form method="get" class="filters">
  <div class="wide"><label>Buscar dispositivo, usuario, evento o notas</label><input name="buscar" value="<?= h($buscar) ?>" placeholder="Ej. MOVIL-01 o GPS"></div>
  <div><label>Tipo de evento</label><select name="tipo"><option value="">Todos</option><?php foreach($tipos as $t): ?><option value="<?= h($t) ?>" <?= $tipo===$t?'selected':'' ?>><?= h($t) ?></option><?php endforeach; ?></select></div>
  <div><label>Desde</label><input type="date" name="desde" value="<?= h($desde) ?>"></div>
  <div><label>Hasta</label><input type="date" name="hasta" value="<?= h($hasta) ?>"></div>
  <div><button class="btn" type="submit">Filtrar</button> <a href="registros.php">Limpiar</a></div>
</form>
</section>

<section class="panel">
<div class="tablewrap">
<table>
<thead><tr><th>ID</th><th>Dispositivo</th><th>Usuario</th><th>Evento</th><th>Ubicación</th><th>Fecha</th><th>Evidencias</th><th>Notas</th></tr></thead>
<tbody>
<?php if (!$registros): ?>
<tr><td colspan="8" class="empty">No hay registros que coincidan con los filtros.</td></tr>
<?php else: foreach($registros as $r):
  $lat = (float)$r['latitud']; $lng = (float)$r['longitud'];
  $mapUrl = 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string)$lat) . '&mlon=' . rawurlencode((string)$lng) . '#map=16/' . rawurlencode((string)$lat) . '/' . rawurlencode((string)$lng);
?>
<tr>
<td>#<?= (int)$r['id'] ?></td>
<td><strong><?= h($r['dispositivo']) ?></strong></td>
<td><?= h($r['usuario']) ?></td>
<td><span class="tag"><?= h($r['tipo_evento']) ?></span></td>
<td><?= h($r['latitud']) ?>, <?= h($r['longitud']) ?><small><a href="<?= h($mapUrl) ?>" target="_blank" rel="noopener">Ver en OpenStreetMap</a></small></td>
<td><?= h($r['fecha_captura']) ?></td>
<td class="actions">
<?php if (!empty($r['foto_ruta'])): ?><a href="<?= h($r['foto_ruta']) ?>" target="_blank" rel="noopener">📷 Ver foto</a><?php endif; ?>
<?php if (!empty($r['audio_ruta'])): ?><a href="<?= h($r['audio_ruta']) ?>" target="_blank" rel="noopener">🎧 Escuchar audio</a><?php endif; ?>
<?php if (empty($r['foto_ruta']) && empty($r['audio_ruta'])): ?><span class="muted">Sin archivos</span><?php endif; ?>
</td>
<td><?= h($r['notas']) ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
<div class="pager">
  <span class="muted">Mostrando <?= $total ? ($offset+1) : 0 ?>–<?= min($offset+$porPagina,$total) ?> de <?= number_format($total) ?> registros</span>
  <div><a class="btn" aria-disabled="<?= $pagina<=1?'true':'false' ?>" href="<?= h(urlPagina(max(1,$pagina-1))) ?>">Anterior</a>
  <a class="btn" aria-disabled="<?= $pagina>=$totalPaginas?'true':'false' ?>" href="<?= h(urlPagina(min($totalPaginas,$pagina+1))) ?>">Siguiente</a></div>
</div>
</section>
</div>
</body>
</html>
