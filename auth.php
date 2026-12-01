<?php
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    ]);
    session_start();
}
require_once __DIR__ . '/api/conexion.php';

function geoguard_db(): mysqli {
    static $db = null;
    if ($db instanceof mysqli) return $db;
    foreach ($GLOBALS as $value) {
        if ($value instanceof mysqli) { $db = $value; break; }
    }
    if (!$db) {
        http_response_code(500);
        exit('No se encontro una conexion MySQLi en api/conexion.php. Hay que adaptar auth.php a la variable de conexion.');
    }
    $db->set_charset('utf8mb4');
    return $db;
}
function require_login(): void {
    if (empty($_SESSION['usuario_id'])) {
        header('Location: login.php');
        exit;
    }
}
function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
