
<?php
require_once "api/conexion.php";

$filtroDispositivo = trim($_GET["dispositivo"] ?? "MOVIL-01");
$buscar = trim($_GET["buscar"] ?? "");
$tipoFiltro = trim($_GET["tipo"] ?? "");

function e($valor) {
    return htmlspecialchars((string)($valor ?? ""), ENT_QUOTES, "UTF-8");
}

// ========================================
// ESTADISTICAS GENERALES
// ========================================

$totalRes = $conn->query("
    SELECT COUNT(*) AS total
    FROM registros_remotos
")->fetch_assoc();

$totalFotos = $conn->query("
    SELECT COUNT(*) AS total
    FROM registros_remotos
    WHERE foto_ruta IS NOT NULL AND foto_ruta != ''
")->fetch_assoc();

$totalAudios = $conn->query("
    SELECT COUNT(*) AS total
    FROM registros_remotos
    WHERE audio_ruta IS NOT NULL AND audio_ruta != ''
")->fetch_assoc();

// ========================================
// CONSULTA DE REGISTROS
// ========================================

$sql = "SELECT * FROM registros_remotos WHERE 1=1";

$params = [];
$types = "";

if ($buscar !== "") {
    $sql .= " AND (
        dispositivo LIKE ?
        OR usuario LIKE ?
        OR tipo_evento LIKE ?
        OR notas LIKE ?
    )";

    $like = "%" . $buscar . "%";

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;

    $types .= "ssss";
}

if ($tipoFiltro !== "") {
    $sql .= " AND tipo_evento = ?";
    $params[] = $tipoFiltro;
    $types .= "s";
}

$sql .= " ORDER BY id DESC LIMIT 100";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$resultado = $stmt->get_result();

$filas = [];

while ($r = $resultado->fetch_assoc()) {
    $filas[] = $r;
}

// ========================================
// ESTADO DE COMANDOS
// ========================================

$stmtCmd = $conn->prepare("
    SELECT *
    FROM comandos_dispositivo
    WHERE dispositivo = ?
    LIMIT 1
");

$stmtCmd->bind_param("s", $filtroDispositivo);
$stmtCmd->execute();

$estadoCmd = $stmtCmd->get_result()->fetch_assoc();

$gpsPendiente = (int)($estadoCmd["solicitar_gps"] ?? 0);
$camPendiente = (int)($estadoCmd["activar_camara"] ?? 0);
$audioPendiente = (int)($estadoCmd["activar_audio"] ?? 0);

$duracionAudio = (int)($estadoCmd["duracion_audio_seg"] ?? 5);

// ========================================
// DATOS PARA EL MAPA
// ========================================

$puntos = [];

foreach ($filas as $f) {
    $puntos[] = [
        "lat" => (float)$f["latitud"],
        "lng" => (float)$f["longitud"],
        "titulo" => $f["dispositivo"] . " - " . $f["tipo_evento"],
        "fecha" => $f["fecha_captura"]
    ];
}

?>
<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>GeoGuard Pro | Centro de Control</title>

<link rel="stylesheet"
href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

<link rel="preconnect" href="https://fonts.googleapis.com">

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
rel="stylesheet">

<style>

:root {
    --bg: #080d18;
    --surface: #101827;
    --surface2: #172235;
    --surface3: #1d2a40;
    --border: rgba(148,163,184,.14);

    --text: #f1f5f9;
    --muted: #94a3b8;

    --blue: #38bdf8;
    --purple: #818cf8;
    --green: #10b981;
    --orange: #f59e0b;
    --red: #ef4444;
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: 'Inter', sans-serif;
}

body {
    min-height: 100vh;
    background:
        radial-gradient(circle at 10% 0%, rgba(56,189,248,.08), transparent 30%),
        radial-gradient(circle at 90% 10%, rgba(129,140,248,.09), transparent 30%),
        var(--bg);
    color: var(--text);
}

button, input, select {
    font: inherit;
}

button {
    cursor: pointer;
}

a {
    text-decoration: none;
    color: inherit;
}

.container {
    width: min(1450px, 94%);
    margin: auto;
    padding: 28px 0 45px;
}

/* =================================
   HEADER
================================= */

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
    padding-bottom: 25px;
    margin-bottom: 28px;
    border-bottom: 1px solid var(--border);
}

.brand {
    display: flex;
    align-items: center;
    gap: 15px;
}

.brand-icon {
    width: 52px;
    height: 52px;
    display: grid;
    place-items: center;
    border-radius: 15px;
    font-size: 25px;
    background: linear-gradient(135deg,#0284c7,#6366f1);
    box-shadow: 0 8px 30px rgba(56,189,248,.2);
}

.brand h1 {
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -.8px;
    background: linear-gradient(90deg,#38bdf8,#818cf8);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.brand p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 6px;
}

.server-status {
    display: flex;
    align-items: center;
    gap: 9px;
    background: rgba(16,185,129,.09);
    border: 1px solid rgba(16,185,129,.25);
    padding: 11px 17px;
    border-radius: 30px;
    color: #6ee7b7;
    font-size: 12px;
    font-weight: 700;
}

.status-dot {
    width: 9px;
    height: 9px;
    background: var(--green);
    border-radius: 50%;
    box-shadow: 0 0 12px var(--green);
}

/* =================================
   TITULOS
================================= */

.section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 17px;
}

.section-heading h2 {
    font-size: 16px;
    font-weight: 700;
}

.section-heading p {
    font-size: 12px;
    color: var(--muted);
    margin-top: 5px;
}

/* =================================
   ESTADISTICAS
================================= */

.stats {
    display: grid;
    grid-template-columns: repeat(4,1fr);
    gap: 17px;
    margin-bottom: 25px;
}

.stat-card {
    background: linear-gradient(145deg,var(--surface),#111d30);
    border: 1px solid var(--border);
    border-radius: 17px;
    padding: 21px;
    position: relative;
    overflow: hidden;
    transition: .25s;
}

.stat-card:hover {
    transform: translateY(-4px);
    border-color: rgba(56,189,248,.35);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
}

.stat-icon {
    width: 42px;
    height: 42px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    font-size: 21px;
}

.icon-blue { background: rgba(56,189,248,.13); }
.icon-green { background: rgba(16,185,129,.13); }
.icon-purple { background: rgba(168,85,247,.13); }
.icon-orange { background: rgba(245,158,11,.13); }

.stat-label {
    color: var(--muted);
    font-size: 12px;
    font-weight: 500;
}

.stat-value {
    font-size: 29px;
    font-weight: 800;
    letter-spacing: -1px;
}

.stat-card small {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-top: 7px;
}

/* =================================
   PANELES
================================= */

.main-grid {
    display: grid;
    grid-template-columns: 1fr 1.1fr;
    gap: 20px;
    margin-bottom: 25px;
}

.panel {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 18px;
    padding: 23px;
    min-width: 0;
}

.panel-title {
    font-size: 15px;
    font-weight: 700;
    margin-bottom: 7px;
}

.panel-subtitle {
    font-size: 12px;
    color: var(--muted);
    margin-bottom: 21px;
}

/* =================================
   CONSOLA
================================= */

.input-group {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 15px;
}

.input {
    min-width: 0;
    flex: 1;
    background: var(--surface2);
    border: 1px solid var(--border);
    color: white;
    padding: 12px 14px;
    border-radius: 10px;
    outline: none;
    font-size: 13px;
}

.input:focus {
    border-color: var(--blue);
}

.duration {
    width: 85px;
    flex: none;
}

.btn {
    border: 0;
    padding: 12px 15px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 700;
    color: white;
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    transition: .2s;
}

.btn:hover {
    filter: brightness(1.12);
    transform: translateY(-2px);
}

.btn:disabled {
    opacity: .5;
    cursor: not-allowed;
    transform: none;
}

.btn-gps {
    background: linear-gradient(135deg,#0284c7,#2563eb);
}

.btn-camera {
    background: linear-gradient(135deg,#059669,#10b981);
}

.btn-audio {
    background: linear-gradient(135deg,#7e22ce,#a855f7);
}

.btn-clear {
    background: #334155;
}

.btn-search {
    background: linear-gradient(135deg,#4f46e5,#6366f1);
}

.command-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 20px;
}

.command-status {
    background: var(--surface2);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 15px;
}

.command-status h3 {
    font-size: 12px;
    margin-bottom: 13px;
}

.status-list {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
}

.status-item {
    font-size: 11px;
    color: var(--muted);
    display: flex;
    align-items: center;
    gap: 6px;
}

.badge {
    padding: 5px 9px;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 800;
}

.badge-on {
    background: rgba(245,158,11,.14);
    color: #fbbf24;
}

.badge-off {
    background: rgba(16,185,129,.12);
    color: #6ee7b7;
}

.feedback {
    font-size: 12px;
    margin-top: 13px;
    color: var(--blue);
    min-height: 17px;
}

/* =================================
   MAPA
================================= */

#mapa {
    width: 100%;
    height: 310px;
    border-radius: 13px;
    border: 1px solid var(--border);
    z-index: 1;
}

.map-footer {
    color: var(--muted);
    font-size: 11px;
    margin-top: 12px;
}

/* =================================
   BUSCADOR
================================= */

.search-panel {
    margin-bottom: 23px;
}

.search-form {
    display: flex;
    flex-wrap: wrap;
    gap: 11px;
}

.search-form .input {
    flex: 1;
    min-width: 200px;
}

.search-form select {
    min-width: 155px;
}

/* =================================
   EVIDENCIAS
================================= */

.evidence-grid {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 18px;
}

.evidence-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 17px;
    overflow: hidden;
    transition: .25s;
    min-width: 0;
}

.evidence-card:hover {
    transform: translateY(-4px);
    border-color: rgba(56,189,248,.35);
}

.media {
    height: 195px;
    background: var(--surface2);
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    overflow: hidden;
    cursor: pointer;
}

.media img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.no-image {
    color: var(--muted);
    font-size: 13px;
}

.event-tag {
    position: absolute;
    top: 13px;
    left: 13px;
    background: rgba(8,13,24,.88);
    color: var(--blue);
    border: 1px solid var(--border);
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
    z-index: 2;
}

.evidence-body {
    padding: 17px;
}

.evidence-body h3 {
    font-size: 14px;
    margin-bottom: 14px;
    overflow-wrap: anywhere;
}

.info-row {
    display: flex;
    gap: 8px;
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 10px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.info-row strong {
    color: #e2e8f0;
}

audio {
    width: 100%;
    height: 36px;
    margin: 8px 0 13px;
}

.map-link {
    display: flex;
    justify-content: center;
    background: rgba(37,99,235,.15);
    border: 1px solid rgba(59,130,246,.3);
    color: #93c5fd;
    border-radius: 9px;
    padding: 11px;
    font-size: 11px;
    font-weight: 700;
    margin-top: 14px;
}

.map-link:hover {
    background: #2563eb;
    color: white;
}

/* =================================
   SIN REGISTROS
================================= */

.empty-state {
    grid-column: 1/-1;
    text-align: center;
    padding: 55px 20px;
    background: var(--surface);
    border: 1px dashed rgba(148,163,184,.3);
    border-radius: 17px;
}

.empty-icon {
    font-size: 40px;
    margin-bottom: 15px;
}

.empty-state h3 {
    font-size: 16px;
    margin-bottom: 8px;
}

.empty-state p {
    font-size: 12px;
    color: var(--muted);
}

/* =================================
   MODAL FOTOGRAFIA
================================= */

.modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,.92);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    padding: 25px;
}

.modal img {
    max-width: 95%;
    max-height: 85vh;
    border-radius: 12px;
    object-fit: contain;
}

.modal-close {
    position: absolute;
    top: 20px;
    right: 25px;
    font-size: 32px;
    color: white;
    cursor: pointer;
}

/* =================================
   FOOTER
================================= */

.footer {
    text-align: center;
    color: #64748b;
    font-size: 11px;
    border-top: 1px solid var(--border);
    margin-top: 35px;
    padding-top: 22px;
}

/* =================================
   RESPONSIVE
================================= */

@media(max-width:1100px) {
    .stats {
        grid-template-columns: repeat(2,1fr);
    }

    .evidence-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}

@media(max-width:800px) {
    .main-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width:550px) {
    .container {
        width: 93%;
        padding-top: 18px;
    }

    .brand h1 {
        font-size: 19px;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .stat-card {
        padding: 14px;
    }

    .stat-value {
        font-size: 23px;
    }

    .evidence-grid {
        grid-template-columns: 1fr;
    }

    .panel {
        padding: 16px;
    }

    .command-buttons .btn {
        flex: 1 1 100%;
    }

    #mapa {
        height: 260px;
    }

    .server-status {
        font-size: 11px;
    }
}



/* =====================================================
   MEJORA VISUAL PROFESIONAL - GEOGUARD PRO
   Mantiene la lógica PHP, MySQL, Leaflet y los endpoints.
===================================================== */
:root {
    --bg: #070b14;
    --surface: #101a2b;
    --surface2: #17243a;
    --surface3: #20314b;
    --border: rgba(148, 163, 184, .19);
    --blue: #38bdf8;
    --purple: #818cf8;
}

body {
    font-size: 14px;
    line-height: 1.55;
    background:
        radial-gradient(ellipse at 12% 0%, rgba(14,165,233,.13), transparent 34%),
        radial-gradient(ellipse at 92% 8%, rgba(99,102,241,.12), transparent 32%),
        #070b14;
}

.container {
    width: min(1600px, calc(100% - 64px));
    max-width: 1600px;
    padding-top: 34px;
    padding-bottom: 56px;
}

.header {
    padding: 18px 0 27px;
    margin-bottom: 34px;
}

.brand { gap: 17px; }
.brand-icon {
    width: 58px;
    height: 58px;
    border-radius: 17px;
    font-size: 27px;
}
.brand h1 { font-size: clamp(25px, 2vw, 32px); }
.brand p { font-size: 13px; }
.server-status { font-size: 12px; padding: 12px 18px; }

.section-heading { margin-bottom: 19px; }
.section-heading h2 { font-size: 19px; letter-spacing: -.25px; }
.section-heading p { font-size: 13px; }

.stats {
    gap: 20px;
    margin-bottom: 32px;
}
.stat-card {
    padding: 24px;
    border-radius: 19px;
    background: linear-gradient(145deg, #121e31, #0e1727);
    box-shadow: 0 12px 28px rgba(0,0,0,.13);
}
.stat-top { margin-bottom: 20px; }
.stat-icon { width: 46px; height: 46px; font-size: 22px; }
.stat-label { font-size: 13px; }
.stat-value { font-size: 34px; }
.stat-card small { font-size: 12px; }

.main-grid {
    grid-template-columns: minmax(0, .95fr) minmax(0, 1.15fr);
    gap: 22px;
    margin-bottom: 30px;
    align-items: stretch;
}
.panel {
    padding: 27px;
    border-radius: 19px;
    box-shadow: 0 12px 30px rgba(0,0,0,.12);
}
.panel-title { font-size: 18px; }
.panel-subtitle { font-size: 13px; margin-bottom: 23px; }

.input-group { gap: 12px; margin-bottom: 17px; }
.input {
    padding: 13px 15px;
    border-radius: 11px;
    font-size: 14px;
    min-height: 46px;
}
.duration { width: 94px; }
.btn {
    padding: 13px 17px;
    border-radius: 11px;
    font-size: 13px;
    min-height: 44px;
}
.command-buttons { gap: 12px; margin-bottom: 22px; }
.command-status { padding: 17px; border-radius: 13px; }
.command-status h3 { font-size: 13px; margin-bottom: 14px; }
.status-list { gap: 13px; }
.status-item { font-size: 13px; }
.badge { font-size: 11px; padding: 6px 10px; }
.feedback { font-size: 13px; }

#mapa { height: 390px; border-radius: 15px; }
.map-footer { font-size: 12px; }

.search-panel { margin-bottom: 30px; }
.search-form { gap: 12px; }
.search-form .input { min-width: 230px; }
.search-form select { min-width: 190px; }

.evidence-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 22px;
}
.evidence-card {
    border-radius: 18px;
    box-shadow: 0 10px 26px rgba(0,0,0,.11);
}
.media { height: 225px; }
.event-tag { font-size: 11px; padding: 7px 12px; }
.no-image { font-size: 14px; }
.evidence-body { padding: 20px; }
.evidence-body h3 { font-size: 16px; margin-bottom: 16px; }
.info-row { font-size: 13px; margin-bottom: 12px; }
a.map-link { font-size: 13px; padding: 13px; }
.empty-state { padding: 68px 24px; }
.empty-state h3 { font-size: 18px; }
.empty-state p { font-size: 13px; }
.footer { font-size: 12px; margin-top: 42px; padding-top: 25px; }

/* Estados de foco accesibles */
button:focus-visible, a:focus-visible, input:focus-visible, select:focus-visible {
    outline: 3px solid rgba(56,189,248,.55);
    outline-offset: 3px;
}

@media (min-width: 1500px) {
    .evidence-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}

@media (max-width: 1050px) {
    .container { width: min(100% - 40px, 900px); }
    .main-grid { grid-template-columns: 1fr; }
    #mapa { height: 360px; }
    .evidence-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 650px) {
    .container { width: calc(100% - 28px); padding-top: 18px; }
    .header { align-items: flex-start; margin-bottom: 25px; }
    .brand h1 { font-size: 23px; }
    .brand-icon { width: 49px; height: 49px; }
    .server-status { padding: 9px 12px; }
    .stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 11px; }
    .stat-card { padding: 15px; }
    .stat-label { font-size: 11px; }
    .stat-value { font-size: 27px; }
    .stat-card small { font-size: 10px; }
    .panel { padding: 18px; }
    .input-group > .input:first-child { flex-basis: 100%; }
    .input-group .duration { flex: 1; width: auto; }
    .command-buttons .btn { flex: 1 1 100%; }
    .search-form { display: grid; grid-template-columns: 1fr; }
    .search-form .input, .search-form select { min-width: 0; width: 100%; }
    .evidence-grid { grid-template-columns: 1fr; }
    .media { height: 220px; }
    #mapa { height: 300px; }
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { scroll-behavior: auto !important; transition: none !important; }
}



/* Navegación y tabla de registros */
.header-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.quick-nav{display:flex;gap:9px;flex-wrap:wrap;margin:-10px 0 28px}
.quick-nav a{display:inline-flex;align-items:center;gap:8px;padding:11px 15px;border:1px solid var(--border);border-radius:11px;background:var(--surface2);color:#dbeafe;font-size:12px;font-weight:700;transition:.2s}
.quick-nav a:hover{background:#1e3a5f;border-color:rgba(56,189,248,.45);transform:translateY(-2px)}
.records-panel{margin:0 0 28px;scroll-margin-top:20px}
.records-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:15px}
.records-count{color:var(--muted);font-size:12px}
.table-wrap{width:100%;overflow-x:auto;border:1px solid var(--border);border-radius:13px}
.records-table{width:100%;border-collapse:collapse;min-width:850px;font-size:12px}
.records-table th{background:#1b2b43;color:#cbd5e1;text-align:left;padding:14px 13px;white-space:nowrap}
.records-table td{padding:13px;border-top:1px solid var(--border);color:#dbe4f0;vertical-align:middle}
.records-table tr:hover td{background:rgba(56,189,248,.045)}
.table-tag{display:inline-block;padding:5px 8px;border-radius:7px;background:rgba(56,189,248,.12);color:#7dd3fc;font-size:10px;font-weight:800}
.table-action{display:inline-block;margin:2px;padding:7px 9px;border-radius:7px;background:rgba(37,99,235,.15);color:#93c5fd;font-weight:700;white-space:nowrap}
.table-action:hover{background:#2563eb;color:#fff}
.table-empty{text-align:center;padding:25px;color:var(--muted)}
@media(max-width:650px){.header-actions{width:100%}.quick-nav a{flex:1;justify-content:center}.records-panel{padding:16px}}

</style>

</head>

<body>

<div class="container">

<!-- =================================
     ENCABEZADO
================================= -->

<header class="header">

    <div class="brand">

        <div class="brand-icon">🛡️</div>

        <div>
            <h1>GeoGuard Pro</h1>
            <p>Centro de control · GPS · Cámara · Audio</p>
        </div>

    </div>

    <div class="server-status">
        <span class="status-dot"></span>
        SERVIDOR XAMPP ACTIVO
    </div>

</header>

<nav class="quick-nav" aria-label="Navegación principal">
    <a href="#resumen">📊 Resumen</a>
    <a href="#mapa-panel">🗺️ Mapa</a>
    <a href="#registros">📋 Ver registros</a>
    <a href="#evidencias">📁 Evidencias</a>
</nav>

<!-- =================================
     ESTADISTICAS
================================= -->

<div class="section-heading" id="resumen">

    <div>
        <h2>Resumen general</h2>
        <p>Estadísticas de registros del sistema</p>
    </div>

</div>

<div class="stats">

    <div class="stat-card">

        <div class="stat-top">
            <span class="stat-label">Total de capturas</span>
            <div class="stat-icon icon-blue">📊</div>
        </div>

        <div class="stat-value">
            <?= (int)$totalRes["total"] ?>
        </div>

        <small>Registros almacenados</small>

    </div>


    <div class="stat-card">

        <div class="stat-top">
            <span class="stat-label">Evidencias fotográficas</span>
            <div class="stat-icon icon-green">📷</div>
        </div>

        <div class="stat-value">
            <?= (int)$totalFotos["total"] ?>
        </div>

        <small>Fotografías registradas</small>

    </div>


    <div class="stat-card">

        <div class="stat-top">
            <span class="stat-label">Grabaciones de audio</span>
            <div class="stat-icon icon-purple">🎙️</div>
        </div>

        <div class="stat-value">
            <?= (int)$totalAudios["total"] ?>
        </div>

        <small>Archivos de audio registrados</small>

    </div>


    <div class="stat-card">

        <div class="stat-top">
            <span class="stat-label">Dispositivo seleccionado</span>
            <div class="stat-icon icon-orange">📱</div>
        </div>

        <div class="stat-value" style="font-size:22px">
            <?= e($filtroDispositivo) ?>
        </div>

        <small>Identificador del dispositivo</small>

    </div>

</div>


<!-- =================================
     CONSOLA Y MAPA
================================= -->

<div class="section-heading">

    <div>
        <h2>Centro de operaciones</h2>
        <p>Administración de dispositivos y ubicaciones autorizadas</p>
    </div>

</div>

<div class="main-grid">


<!-- CONSOLA -->

<section class="panel">

    <h2 class="panel-title">⚙️ Consola de comandos</h2>

    <p class="panel-subtitle">
        Solicitudes para dispositivos inscritos y con autorización del usuario
    </p>

    <div class="input-group">

        <input
            class="input"
            type="text"
            id="dispositivo"
            value="<?= e($filtroDispositivo) ?>"
            placeholder="ID del dispositivo"
        >

        <input
            class="input duration"
            type="number"
            id="duracion"
            value="<?= max(1,min(30,$duracionAudio)) ?>"
            min="1"
            max="30"
            title="Duración del audio"
        >

        <button class="btn btn-clear" onclick="limpiarComandos()">
            🗑 Limpiar cola
        </button>

    </div>

    <div class="command-buttons">

        <button class="btn btn-gps" onclick="enviarComando('gps')">
            📍 Solicitar GPS
        </button>

        <button class="btn btn-camera" onclick="enviarComando('camara')">
            📷 Capturar foto
        </button>

        <button class="btn btn-audio" onclick="enviarComando('audio')">
            🎙️ Grabar audio
        </button>

    </div>


    <div class="command-status">

        <h3>
            Estado de la cola para <?= e($filtroDispositivo) ?>
        </h3>

        <div class="status-list">

            <div class="status-item">
                GPS

                <span class="badge <?= $gpsPendiente ? 'badge-on' : 'badge-off' ?>">
                    <?= $gpsPendiente ? 'PENDIENTE' : 'LISTO' ?>
                </span>
            </div>

            <div class="status-item">
                Cámara

                <span class="badge <?= $camPendiente ? 'badge-on' : 'badge-off' ?>">
                    <?= $camPendiente ? 'PENDIENTE' : 'LISTO' ?>
                </span>
            </div>

            <div class="status-item">
                Audio

                <span class="badge <?= $audioPendiente ? 'badge-on' : 'badge-off' ?>">
                    <?= $audioPendiente
                        ? 'PENDIENTE (' . $duracionAudio . 's)'
                        : 'LISTO'
                    ?>
                </span>
            </div>

        </div>

    </div>

    <div class="feedback" id="feedback" aria-live="polite"></div>

</section>


<!-- MAPA -->

<section class="panel" id="mapa-panel">

    <h2 class="panel-title">🗺️ Mapa de ubicaciones</h2>

    <p class="panel-subtitle">
        Visualización de las últimas posiciones registradas
    </p>

    <div id="mapa"></div>

    <div class="map-footer">
        📍 Mapa gratuito de OpenStreetMap · Marcadores de registros GPS
    </div>

</section>

</div>


<!-- =================================
     BUSCADOR
================================= -->

<section class="panel search-panel">

    <div class="section-heading">

        <div>
            <h2>🔎 Buscar evidencias</h2>
            <p>Filtra registros por dispositivo, usuario o evento</p>
        </div>

    </div>

    <form method="GET" class="search-form">

        <input
            class="input"
            type="text"
            name="buscar"
            value="<?= e($buscar) ?>"
            placeholder="Buscar dispositivo, usuario, evento o nota..."
        >

        <input
            type="hidden"
            name="dispositivo"
            value="<?= e($filtroDispositivo) ?>"
        >

        <select class="input" name="tipo">

            <option value="">Todos los eventos</option>

            <option value="GPS" <?= $tipoFiltro === "GPS" ? "selected" : "" ?>>
                GPS
            </option>

            <option value="CAMARA" <?= $tipoFiltro === "CAMARA" ? "selected" : "" ?>>
                Cámara
            </option>

            <option value="AUDIO" <?= $tipoFiltro === "AUDIO" ? "selected" : "" ?>>
                Audio
            </option>

        </select>

        <button class="btn btn-search" type="submit">
            🔍 Filtrar
        </button>

        <a class="btn btn-clear" href="index.php">
            Restablecer
        </a>

    </form>

</section>

<!-- =================================
     TABLA GENERAL DE REGISTROS
================================= -->
<section class="panel records-panel" id="registros">
    <div class="records-toolbar">
        <div>
            <h2 class="panel-title">📋 Registro completo de actividad</h2>
            <p class="panel-subtitle" style="margin-bottom:0">Consulta las ubicaciones, fechas y archivos asociados a cada evento</p>
        </div>
        <span class="records-count">Mostrando <?= count($filas) ?> de los últimos 100 resultados</span>
    </div>
    <div class="table-wrap">
        <table class="records-table">
            <thead>
                <tr>
                    <th>ID</th><th>Dispositivo</th><th>Usuario</th><th>Evento</th>
                    <th>Fecha</th><th>Coordenadas</th><th>Archivos</th><th>Ubicación</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!empty($filas)): ?>
                <?php foreach ($filas as $registro):
                    $rLat = (float)($registro['latitud'] ?? 0);
                    $rLng = (float)($registro['longitud'] ?? 0);
                    $coordValida = $rLat >= -90 && $rLat <= 90 && $rLng >= -180 && $rLng <= 180 && !($rLat == 0 && $rLng == 0);
                    $fotoExiste = !empty($registro['foto_ruta']) && file_exists(__DIR__ . '/' . $registro['foto_ruta']);
                    $audioExiste = !empty($registro['audio_ruta']) && file_exists(__DIR__ . '/' . $registro['audio_ruta']);
                    $osmUrl = 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string)$rLat) . '&mlon=' . rawurlencode((string)$rLng) . '#map=16/' . rawurlencode((string)$rLat) . '/' . rawurlencode((string)$rLng);
                ?>
                <tr>
                    <td>#<?= (int)($registro['id'] ?? 0) ?></td>
                    <td><?= e($registro['dispositivo'] ?? '') ?></td>
                    <td><?= e($registro['usuario'] ?? '') ?></td>
                    <td><span class="table-tag"><?= e($registro['tipo_evento'] ?? 'EVENTO') ?></span></td>
                    <td><?= e($registro['fecha_captura'] ?? '') ?></td>
                    <td><?= $coordValida ? number_format($rLat, 5) . ', ' . number_format($rLng, 5) : 'Sin coordenadas' ?></td>
                    <td>
                        <?php if ($fotoExiste): ?><a class="table-action" href="<?= e($registro['foto_ruta']) ?>" target="_blank" rel="noopener">📷 Foto</a><?php endif; ?>
                        <?php if ($audioExiste): ?><a class="table-action" href="<?= e($registro['audio_ruta']) ?>" target="_blank" rel="noopener">🎧 Audio</a><?php endif; ?>
                        <?php if (!$fotoExiste && !$audioExiste): ?><span class="records-count">Sin archivos</span><?php endif; ?>
                    </td>
                    <td><?php if ($coordValida): ?><a class="table-action" href="<?= e($osmUrl) ?>" target="_blank" rel="noopener noreferrer">📍 Ver mapa</a><?php else: ?>—<?php endif; ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="8" class="table-empty">Todavía no hay registros para mostrar. Cuando el dispositivo autorizado envíe datos, aparecerán aquí.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- =================================
     EVIDENCIAS
================================= -->

<div class="section-heading" id="evidencias">

    <div>
        <h2>📂 Historial de evidencias</h2>
        <p>Últimos <?= count($filas) ?> registros encontrados</p>
    </div>

</div>


<div class="evidence-grid">

<?php if (!empty($filas)): ?>

    <?php foreach ($filas as $row): ?>

        <?php

        $lat = (float)$row["latitud"];
        $lng = (float)$row["longitud"];

        $mapsUrl = "https://www.openstreetmap.org/?mlat=" . urlencode((string)$lat)
            . "&mlon=" . urlencode((string)$lng)
            . "#map=16/" . urlencode((string)$lat) . "/" . urlencode((string)$lng);

        $tieneFoto = !empty($row["foto_ruta"])
            && file_exists(__DIR__ . "/" . $row["foto_ruta"]);

        $tieneAudio = !empty($row["audio_ruta"])
            && file_exists(__DIR__ . "/" . $row["audio_ruta"]);

        ?>

        <article class="evidence-card">

            <div
                class="media"
                <?php if ($tieneFoto): ?>
                    data-foto="<?= e($row["foto_ruta"]) ?>"
                <?php endif; ?>
            >

                <span class="event-tag">
                    <?= e($row["tipo_evento"]) ?>
                </span>

                <?php if ($tieneFoto): ?>

                    <img
                        src="<?= e($row["foto_ruta"]) ?>"
                        alt="Evidencia fotográfica"
                        loading="lazy"
                    >

                <?php else: ?>

                    <span class="no-image">
                        📷 Sin fotografía adjunta
                    </span>

                <?php endif; ?>

            </div>


            <div class="evidence-body">

                <h3>
                    <?= e($row["dispositivo"]) ?>
                    ·
                    <?= e($row["usuario"]) ?>
                </h3>


                <div class="info-row">
                    📍
                    <span>
                        <strong>Coordenadas:</strong>
                        <?= number_format($lat,6) ?>,
                        <?= number_format($lng,6) ?>
                    </span>
                </div>


                <div class="info-row">
                    📅
                    <span>
                        <strong>Fecha:</strong>
                        <?= e($row["fecha_captura"]) ?>
                    </span>
                </div>


                <?php if (!empty($row["notas"])): ?>

                    <div class="info-row">
                        📝
                        <span>
                            <strong>Nota:</strong>
                            <?= e($row["notas"]) ?>
                        </span>
                    </div>

                <?php endif; ?>


                <?php if ($tieneAudio): ?>

                    <audio
                        controls
                        preload="none"
                        src="<?= e($row["audio_ruta"]) ?>"
                    ></audio>

                <?php endif; ?>


                <a
                    class="map-link"
                    href="<?= e($mapsUrl) ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    📍 Abrir ubicación en OpenStreetMap
                </a>

            </div>

        </article>

    <?php endforeach; ?>

<?php else: ?>

    <div class="empty-state">

        <div class="empty-icon">📂</div>

        <h3>No hay evidencias registradas</h3>

        <p>
            Cuando existan registros autorizados, aparecerán aquí
            las fotografías, audios y ubicaciones.
        </p>

    </div>

<?php endif; ?>

</div>


<!-- =================================
     PIE DE PAGINA
================================= -->

<footer class="footer">

    <p>
        © <?= date("Y") ?> GeoGuard Pro
        · Sistema de monitoreo GPS y gestión de evidencias
    </p>

    <p style="margin-top:7px">
        Plataforma académica · PHP · MySQL · JavaScript · Leaflet
    </p>

</footer>

</div>


<!-- =================================
     VISOR DE FOTOGRAFIAS
================================= -->

<div class="modal" id="visorModal">

    <span class="modal-close" id="cerrarModal">&times;</span>

    <img id="modalImg" src="" alt="Fotografía ampliada">

</div>


<!-- =================================
     JAVASCRIPT
================================= -->

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>

// =====================================
// MAPA
// =====================================

const puntos = <?= json_encode(
    $puntos,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

const mapa = L.map("mapa").setView([-16.618, -69.017], 13);

L.tileLayer(
    "https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png",
    {
        attribution: "&copy; OpenStreetMap contributors",
        maxZoom: 19
    }
).addTo(mapa);

const validos = puntos.filter(p =>
    Number.isFinite(p.lat) &&
    Number.isFinite(p.lng) &&
    p.lat >= -90 && p.lat <= 90 &&
    p.lng >= -180 && p.lng <= 180 &&
    !(p.lat === 0 && p.lng === 0)
);

if (validos.length > 0) {

    const bounds = [];

    validos.forEach(p => {

        const marcador = L.marker([p.lat, p.lng]).addTo(mapa);

        const contenido = document.createElement("div");

        const titulo = document.createElement("strong");
        titulo.textContent = p.titulo;

        const fecha = document.createElement("p");
        fecha.textContent = p.fecha;

        contenido.appendChild(titulo);
        contenido.appendChild(fecha);

        marcador.bindPopup(contenido);

        bounds.push([p.lat, p.lng]);

    });

    mapa.fitBounds(bounds, {
        padding: [25, 25],
        maxZoom: 15
    });

}


// =====================================
// VISOR DE FOTOGRAFIAS
// =====================================

const modal = document.getElementById("visorModal");
const modalImg = document.getElementById("modalImg");

document.querySelectorAll(".media[data-foto]").forEach(elemento => {

    elemento.addEventListener("click", () => {

        modalImg.src = elemento.dataset.foto;
        modal.style.display = "flex";

    });

});

document.getElementById("cerrarModal").onclick = () => {
    modal.style.display = "none";
    modalImg.src = "";
};

modal.addEventListener("click", event => {

    if (event.target === modal) {
        modal.style.display = "none";
        modalImg.src = "";
    }

});


// =====================================
// ENVIAR COMANDOS
// =====================================

async function enviarComando(accion) {

    const dispositivo = document
        .getElementById("dispositivo")
        .value.trim();

    const duracion = Math.max(
        1,
        Math.min(
            30,
            parseInt(document.getElementById("duracion").value, 10) || 5
        )
    );

    const feedback = document.getElementById("feedback");

    if (!dispositivo) {
        feedback.textContent = "Ingresa el ID del dispositivo.";
        return;
    }

    if (accion === "audio") {

        if (!confirm(
            "¿Solicitar una grabación de audio de " +
            duracion +
            " segundos en el dispositivo autorizado?"
        )) {
            return;
        }

    } else if (accion === "camara") {

        if (!confirm(
            "¿Solicitar una fotografía en el dispositivo autorizado? " +
            "La captura debe ser visible y contar con autorización."
        )) {
            return;
        }

    }

    const botones = document.querySelectorAll(".command-buttons button");

    botones.forEach(b => b.disabled = true);

    feedback.textContent = "Procesando solicitud...";

    try {

        const fd = new FormData();

        fd.append("dispositivo", dispositivo);
        fd.append("accion", accion);
        fd.append("duracion", duracion);

        const res = await fetch("api/enviar_comando.php", {
            method: "POST",
            body: fd
        });

        if (!res.ok) {
            throw new Error("Error HTTP " + res.status);
        }

        const data = await res.json();

        feedback.textContent = data.mensaje ||
            "Respuesta recibida del servidor.";

        if (data.ok) {
            setTimeout(() => location.reload(), 1000);
        }

    } catch (error) {

        feedback.textContent =
            "No se pudo conectar con el servidor. Verifica XAMPP.";

    } finally {

        botones.forEach(b => b.disabled = false);

    }

}


// =====================================
// LIMPIAR COMANDOS
// =====================================

async function limpiarComandos() {

    const dispositivo = document
        .getElementById("dispositivo")
        .value.trim();

    if (!dispositivo) {
        alert("Ingresa el ID del dispositivo.");
        return;
    }

    if (!confirm(
        "¿Deseas limpiar todos los comandos pendientes de " +
        dispositivo + "?"
    )) {
        return;
    }

    const feedback = document.getElementById("feedback");

    feedback.textContent = "Limpiando comandos...";

    try {

        const fd = new FormData();

        fd.append("dispositivo", dispositivo);
        fd.append("campo", "todos");

        const res = await fetch("api/limpiar_comando.php", {
            method: "POST",
            body: fd
        });

        if (!res.ok) {
            throw new Error("Error HTTP " + res.status);
        }

        const data = await res.json();

        feedback.textContent = data.mensaje ||
            "Cola de comandos actualizada.";

        if (data.ok) {
            setTimeout(() => location.reload(), 800);
        }

    } catch (error) {

        feedback.textContent =
            "Error al comunicarse con el servidor.";

    }

}

</script>

</body>
</html>
