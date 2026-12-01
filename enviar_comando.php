
<?php
header("Content-Type: application/json; charset=utf-8");

require_once "conexion.php";

// Respuesta JSON uniforme
function responder($ok, $mensaje) {
    echo json_encode(
        ["ok" => $ok, "mensaje" => $mensaje],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

// Solo aceptar solicitudes POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    responder(false, "Método no permitido.");
}

// Recibir y limpiar datos
$dispositivo = trim($_POST["dispositivo"] ?? "");
$accion = trim($_POST["accion"] ?? "");
$duracion = (int)($_POST["duracion"] ?? 5);

// Validar dispositivo
if ($dispositivo === "" || strlen($dispositivo) > 50) {
    http_response_code(400);
    responder(false, "ID de dispositivo no válido.");
}

// Validar acción
$accionesPermitidas = ["gps", "camara", "audio"];

if (!in_array($accion, $accionesPermitidas, true)) {
    http_response_code(400);
    responder(false, "Acción no válida.");
}

// Validar duración del audio
if ($accion === "audio" && ($duracion < 1 || $duracion > 30)) {
    http_response_code(400);
    responder(false, "La duración debe estar entre 1 y 30 segundos.");
}

try {

    // Crear registro del dispositivo si no existe
    $stmtInit = $conn->prepare(
        "INSERT IGNORE INTO comandos_dispositivo (dispositivo)
         VALUES (?)"
    );

    $stmtInit->bind_param("s", $dispositivo);
    $stmtInit->execute();

    // Preparar solicitud según acción
    if ($accion === "gps") {

        $stmt = $conn->prepare(
            "UPDATE comandos_dispositivo
             SET solicitar_gps = 1
             WHERE dispositivo = ?"
        );

        $stmt->bind_param("s", $dispositivo);

    } elseif ($accion === "camara") {

        $stmt = $conn->prepare(
            "UPDATE comandos_dispositivo
             SET activar_camara = 1
             WHERE dispositivo = ?"
        );

        $stmt->bind_param("s", $dispositivo);

    } elseif ($accion === "audio") {

        $stmt = $conn->prepare(
            "UPDATE comandos_dispositivo
             SET activar_audio = 1,
                 duracion_audio_seg = ?
             WHERE dispositivo = ?"
        );

        $stmt->bind_param("is", $duracion, $dispositivo);
    }

    // Ejecutar solicitud
    $stmt->execute();

    responder(
        true,
        "Solicitud de $accion registrada para $dispositivo. " .
        "El dispositivo deberá mostrarla y solicitar autorización."
    );

} catch (mysqli_sql_exception $e) {

    error_log("Error enviar_comando.php: " . $e->getMessage());

    http_response_code(500);
    responder(false, "No se pudo registrar la solicitud.");
}
?>
