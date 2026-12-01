
<?php
// Configuración de la conexión a MySQL
$host = "localhost";
$user = "root";
$pass = "";
$db   = "sistema_gps_remoto";

// Crear conexión
$conn = new mysqli($host, $user, $pass, $db);

// Verificar conexión
if ($conn->connect_error) {
    error_log("Error de conexión MySQL: " . $conn->connect_error);
    http_response_code(500);
    die("Error al conectar con la base de datos.");
}

// Configurar codificación UTF-8
$conn->set_charset("utf8mb4");
?>
