<?php
require_once __DIR__ . '/auth.php';
if (!empty($_SESSION['usuario_id'])) { header('Location: index.php'); exit; }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identificador = trim($_POST['identificador'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($identificador === '' || $password === '') {
        $error = 'Escribe tu usuario o correo y contrasena.';
    } else {
        $db = geoguard_db();
        $stmt = $db->prepare('SELECT id, nombre_completo, usuario, password, rol, estado FROM usuarios WHERE usuario = ? OR correo = ? LIMIT 1');
        $stmt->bind_param('ss', $identificador, $identificador);
        $stmt->execute();
        $cuenta = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($cuenta && (int)$cuenta['estado'] === 1 && password_verify($password, $cuenta['password'])) {
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = (int)$cuenta['id'];
            $_SESSION['usuario_nombre'] = $cuenta['nombre_completo'];
            $_SESSION['usuario_login'] = $cuenta['usuario'];
            $_SESSION['usuario_rol'] = $cuenta['rol'];
            header('Location: index.php'); exit;
        }
        $error = 'Credenciales incorrectas o cuenta desactivada.';
    }
}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Acceso | GeoGuard Pro</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:linear-gradient(135deg,#071827,#11152b);font-family:Arial;color:#eef5ff;padding:20px}.card{width:min(430px,100%);background:#111e31;border:1px solid #2b3d56;border-radius:18px;padding:30px;box-shadow:0 18px 50px #0006}h1{margin:0 0 8px;color:#55b8ff}p{color:#a9bbd1}.field{margin:18px 0}label{display:block;margin-bottom:7px;font-size:14px}input{width:100%;padding:13px;border-radius:9px;border:1px solid #344963;background:#0b1728;color:white}button{width:100%;padding:14px;border:0;border-radius:9px;background:#1686df;color:white;font-weight:bold;cursor:pointer}.msg{padding:12px;border-radius:8px;background:#572b35;margin:14px 0}.links{text-align:center;margin-top:20px}.links a{color:#62c2ff}
</style></head><body><main class="card"><h1>GeoGuard Pro</h1><p>Inicia sesion para entrar al centro de control</p>
<?php if ($error): ?><div class="msg"><?= e($error) ?></div><?php endif; ?>
<form method="post"><div class="field"><label>Usuario o correo electronico</label><input name="identificador" required autofocus value="<?= e($_POST['identificador'] ?? '') ?>"></div>
<div class="field"><label>Contrasena</label><input type="password" name="password" required></div><button type="submit">Iniciar sesion</button></form>
<div class="links"><a href="registro.php">Crear una cuenta nueva</a></div></main></body></html>
