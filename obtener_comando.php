
<?php
header("Content-Type: application/json; charset=utf-8");

require_once "conexion.php";

// Respuesta JSON uniforme
function responder($ok, $mensaje, $comando = null) {
    $respuesta = [
        "ok" => $ok,
        "mensaje" => $mensaje
    ];

    if ($comando !== null) {
        $respuesta["comando"] = $comando;
    }

    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    exit;
}

// Solo permitir consultas GET
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    responder(false, "Método no permitido.");
}

// Recibir ID del dispositivo
$dispositivo = trim($_GET["dispositivo"] ?? "");

// Validar identificador
if ($dispositivo === "" || strlen($dispositivo) > 50) {
    http_response_code(400);
    responder(false, "Identificador de dispositivo no válido.");
}

try {

    // Consultar solicitudes pendientes del dispositivo
    $stmt = $conn->prepare(
        "SELECT dispositivo,
                solicitar_gps,
                activar_camara,
                activar_audio,
                duracion_audio_seg
         FROM comandos_dispositivo
         WHERE dispositivo = ?
         LIMIT 1"
    );

    $stmt->bind_param("s", $dispositivo);
    $stmt->execute();

    $res = $stmt->get_result();
    $row = $res->fetch_assoc();

    if ($row) {

        // Convertir indicadores a valores numéricos
        $row["solicitar_gps"] = (int)$row["solicitar_gps"];
        $row["activar_camara"] = (int)$row["activar_camara"];
        $row["activar_audio"] = (int)$row["activar_audio"];
        $row["duracion_audio_seg"] =
            (int)$row["duracion_audio_seg"];

        responder(
            true,
            "Solicitudes encontradas. Deben mostrarse al usuario para su autorización.",
            $row
        );

    } else {

        http_response_code(404);
        responder(false, "Dispositivo no registrado.");
    }

} catch (mysqli_sql_exception $e) {

    error_log("Error obtener_comando.php: " . $e->getMessage());

    http_response_code(500);
    responder(false, "Error al consultar las solicitudes.");
}
?>
