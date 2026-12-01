
<?php
header("Content-Type: application/json; charset=utf-8");

require_once "conexion.php";

// Respuesta JSON
function responder($ok, $mensaje) {
    echo json_encode([
        "ok" => $ok,
        "mensaje" => $mensaje
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Solo aceptar POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    responder(false, "Método no permitido.");
}

// Recibir datos
$dispositivo = trim($_POST["dispositivo"] ?? "");
$campo = trim($_POST["campo"] ?? "");

// Validar dispositivo
if ($dispositivo === "" || strlen($dispositivo) > 50) {
    http_response_code(400);
    responder(false, "Dispositivo no válido.");
}

// Preparar actualización según el campo solicitado
$consultas = [
    "gps" => "UPDATE comandos_dispositivo
              SET solicitar_gps = 0
              WHERE dispositivo = ?",

    "camara" => "UPDATE comandos_dispositivo
                 SET activar_camara = 0
                 WHERE dispositivo = ?",

    "audio" => "UPDATE comandos_dispositivo
                SET activar_audio = 0
                WHERE dispositivo = ?",

    "todos" => "UPDATE comandos_dispositivo
                SET solicitar_gps = 0,
                    activar_camara = 0,
                    activar_audio = 0
                WHERE dispositivo = ?"
];

// Validar campo
if (!isset($consultas[$campo])) {
    http_response_code(400);
    responder(false, "Campo de comando no válido.");
}

try {

    $stmt = $conn->prepare($consultas[$campo]);
    $stmt->bind_param("s", $dispositivo);
    $stmt->execute();

    if ($stmt->affected_rows >= 0) {
        responder(
            true,
            "Solicitudes limpiadas correctamente para $dispositivo."
        );
    }

} catch (Throwable $e) {

    error_log("Error limpiar_comando.php: " . $e->getMessage());

    http_response_code(500);
    responder(false, "No se pudieron limpiar las solicitudes.");
}
?>
