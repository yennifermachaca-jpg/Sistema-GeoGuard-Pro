
<?php
header("Content-Type: application/json; charset=utf-8");

require_once "conexion.php";

function responder($ok, $mensaje, $datos = []) {
    echo json_encode(
        array_merge(["ok" => $ok, "mensaje" => $mensaje], $datos),
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    responder(false, "Método no permitido.");
}

// Confirmación de envío autorizado por el usuario
if (($_POST["consentimiento"] ?? "") !== "1") {
    http_response_code(403);
    responder(false, "Se requiere autorización del usuario.");
}

$dispositivo = trim($_POST["dispositivo"] ?? "");
$usuario = trim($_POST["usuario"] ?? "");
$tipoEvento = strtoupper(trim($_POST["tipo_evento"] ?? ""));

$latitud = filter_var($_POST["latitud"] ?? null, FILTER_VALIDATE_FLOAT);
$longitud = filter_var($_POST["longitud"] ?? null, FILTER_VALIDATE_FLOAT);

$tiposPermitidos = ["GPS", "CAMARA", "AUDIO", "CAPTURA"];

if ($dispositivo === "" || strlen($dispositivo) > 50) {
    http_response_code(400);
    responder(false, "Dispositivo no válido.");
}

if ($usuario === "" || strlen($usuario) > 100) {
    http_response_code(400);
    responder(false, "Usuario no válido.");
}

if (!in_array($tipoEvento, $tiposPermitidos, true)) {
    http_response_code(400);
    responder(false, "Tipo de evento no válido.");
}

if ($latitud === false || $longitud === false ||
    $latitud < -90 || $latitud > 90 ||
    $longitud < -180 || $longitud > 180) {
    http_response_code(400);
    responder(false, "Coordenadas GPS no válidas.");
}

// Directorios de almacenamiento
$baseUploads = dirname(__DIR__) . "/uploads";
$dirFotos = $baseUploads . "/fotos";
$dirAudios = $baseUploads . "/audios";

foreach ([$dirFotos, $dirAudios] as $dir) {
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        http_response_code(500);
        responder(false, "No se pudieron preparar las carpetas.");
    }
}

$fotoRuta = null;
$audioRuta = null;
$archivosGuardados = [];

try {
    // Validación y almacenamiento de fotografía subida por el usuario
    if (isset($_FILES["foto"]) &&
        $_FILES["foto"]["error"] !== UPLOAD_ERR_NO_FILE) {

        if ($_FILES["foto"]["error"] !== UPLOAD_ERR_OK) {
            responder(false, "Error al recibir la fotografía.");
        }

        if ($_FILES["foto"]["size"] > 5 * 1024 * 1024) {
            responder(false, "La fotografía supera el límite de 5 MB.");
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($_FILES["foto"]["tmp_name"]);

        $formatosFoto = [
            "image/jpeg" => "jpg",
            "image/png"  => "png",
            "image/webp" => "webp"
        ];

        if (!isset($formatosFoto[$mime])) {
            responder(false, "Formato de fotografía no permitido.");
        }

        $nombre = "foto_" . bin2hex(random_bytes(16)) .
                  "." . $formatosFoto[$mime];

        $destino = $dirFotos . "/" . $nombre;

        if (!move_uploaded_file($_FILES["foto"]["tmp_name"], $destino)) {
            responder(false, "No se pudo guardar la fotografía.");
        }

        $fotoRuta = "uploads/fotos/" . $nombre;
        $archivosGuardados[] = $destino;
    }

    // Validación y almacenamiento de audio enviado por el usuario
    if (isset($_FILES["audio"]) &&
        $_FILES["audio"]["error"] !== UPLOAD_ERR_NO_FILE) {

        if ($_FILES["audio"]["error"] !== UPLOAD_ERR_OK) {
            responder(false, "Error al recibir el audio.");
        }

        if ($_FILES["audio"]["size"] > 10 * 1024 * 1024) {
            responder(false, "El audio supera el límite de 10 MB.");
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($_FILES["audio"]["tmp_name"]);

        $formatosAudio = [
            "audio/mpeg" => "mp3",
            "audio/mp4"  => "m4a",
            "audio/x-m4a" => "m4a",
            "audio/wav"  => "wav",
            "audio/webm" => "webm",
            "audio/ogg"  => "ogg"
        ];

        if (!isset($formatosAudio[$mime])) {
            responder(false, "Formato de audio no permitido.");
        }

        $nombre = "audio_" . bin2hex(random_bytes(16)) .
                  "." . $formatosAudio[$mime];

        $destino = $dirAudios . "/" . $nombre;

        if (!move_uploaded_file($_FILES["audio"]["tmp_name"], $destino)) {
            responder(false, "No se pudo guardar el audio.");
        }

        $audioRuta = "uploads/audios/" . $nombre;
        $archivosGuardados[] = $destino;
    }

    // Insertar registro en MySQL
    $stmt = $conn->prepare(
        "INSERT INTO registros_remotos
        (dispositivo, usuario, latitud, longitud,
         foto_ruta, audio_ruta, tipo_evento)
        VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "ssddsss",
        $dispositivo,
        $usuario,
        $latitud,
        $longitud,
        $fotoRuta,
        $audioRuta,
        $tipoEvento
    );

    $stmt->execute();

    responder(true, "Registro autorizado guardado correctamente.", [
        "id" => $stmt->insert_id,
        "foto_ruta" => $fotoRuta,
        "audio_ruta" => $audioRuta
    ]);

} catch (Throwable $e) {

    // Eliminar archivos si el registro no pudo completarse
    foreach ($archivosGuardados as $archivo) {
        if (is_file($archivo)) {
            unlink($archivo);
        }
    }

    error_log("Error subir_evidencia.php: " . $e->getMessage());

    http_response_code(500);
    responder(false, "No se pudo completar el registro.");
}
?>
