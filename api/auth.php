<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'config.php';

require '../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$data = json_decode(file_get_contents('php://input'), true);
$action = $data['action'] ?? '';

switch ($action) {
    case 'login':
        $nombre = $data['nombre'] ?? '';
        $contrasena = $data['contrasena'] ?? '';
        
        if (empty($nombre) || empty($contrasena)) {
            responder(['success' => false, 'message' => 'Usuario y contraseña requeridos']);
        }
        $sql = "SELECT id_usuario, nombre, rol, contrasena FROM usuarios WHERE nombre = ? AND activo = 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $nombre);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($user = $result->fetch_assoc()) {
            if (password_verify($contrasena, $user['contrasena'])) {
                responder([
                    'success' => true,
                    'message' => 'Bienvenido/a',
                    'user' => [
                        'id' => $user['id_usuario'],
                        'username' => $user['nombre'],
                        'role' => $user['rol']
                    ]
                ]);
            } else {
                responder(['success' => false, 'message' => 'Contraseña incorrecta']);
            }
        } else {
            responder(['success' => false, 'message' => 'Usuario no encontrado o inactivo']);
        }
        break;
    
    case 'register':
        $nombre = trim($data['nombre'] ?? '');
        $contrasena = $data['contrasena'] ?? '';
        $correo = trim($data['correo'] ?? '');
        
        $rol = 'cliente'; 
        
        if (empty($nombre) || empty($contrasena) || empty($correo)) {
            responder(['success' => false, 'message' => 'Usuario, contraseña y correo son requeridos']);
        }

        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            responder(['success' => false, 'message' => 'El formato del correo no es válido']);
        }
        
        if (strlen($contrasena) < 3) {
            responder(['success' => false, 'message' => 'La contraseña debe tener al menos 3 caracteres']);
        }
        
        $sql = "SELECT id_usuario FROM usuarios WHERE nombre = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $nombre);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            responder(['success' => false, 'message' => 'El nombre de usuario ya existe']);
        }

        $sql = "SELECT id_usuario FROM usuarios WHERE correo = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $correo);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            responder(['success' => false, 'message' => 'El correo ya está registrado']);
        }
        
        $hashed_password = password_hash($contrasena, PASSWORD_DEFAULT);
        
        $sql = "INSERT INTO usuarios (nombre, correo, contrasena, rol) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssss", $nombre, $correo, $hashed_password, $rol);
        
        if ($stmt->execute()) {
            responder(['success' => true, 'message' => 'Registro exitoso']);
        } else {
            responder(['success' => false, 'message' => 'Error al registrar usuario: ' . $conn->error]);
        }
        break;
    
    case 'cambiar_contrasena':
        $id_usuario = intval($data['id_usuario'] ?? 0);
        $contrasena_actual = $data['contrasena_actual'] ?? '';
        $contrasena_nueva = $data['contrasena_nueva'] ?? '';
        
        if ($id_usuario == 0 || empty($contrasena_actual) || empty($contrasena_nueva)) {
            responder(['success' => false, 'message' => 'Datos incompletos']);
        }
        
        if (strlen($contrasena_nueva) < 3) {
            responder(['success' => false, 'message' => 'La nueva contraseña debe tener al menos 3 caracteres']);
        }
        
        $sql = "SELECT contrasena FROM usuarios WHERE id_usuario = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id_usuario);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        
        if (!$user) {
            responder(['success' => false, 'message' => 'Usuario no encontrado']);
        }
        
        if (!password_verify($contrasena_actual, $user['contrasena'])) {
            responder(['success' => false, 'message' => 'Contraseña actual incorrecta']);
        }
        
        $hashed_password = password_hash($contrasena_nueva, PASSWORD_DEFAULT);
        
        $sql = "UPDATE usuarios SET contrasena = ? WHERE id_usuario = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("si", $hashed_password, $id_usuario);
        
        if ($stmt->execute()) {
            responder(['success' => true, 'message' => 'Contraseña actualizada correctamente']);
        } else {
            responder(['success' => false, 'message' => 'Error al actualizar contraseña']);
        }
        break;

    case 'solicitar_reset':
        $correo = trim($data['correo'] ?? '');
        
        if (empty($correo)) {
            responder(['success' => false, 'message' => 'El correo es requerido']);
        }
        
        $sql = "SELECT id_usuario, nombre FROM usuarios WHERE correo = ? AND activo = 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $correo);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($user = $result->fetch_assoc()) {
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
            
            $sqlUpdate = "UPDATE usuarios SET reset_token = ?, reset_expires = ? WHERE id_usuario = ?";
            $stmtUpdate = $conn->prepare($sqlUpdate);
            $stmtUpdate->bind_param("ssi", $token, $expires, $user['id_usuario']);
            $stmtUpdate->execute();
            
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = 'smtp.gmail.com'; 
                $mail->SMTPAuth   = true;
                
                // ⚠️ AQUÍ VAN TUS DATOS REALES
                $mail->Username   = 'TU_CORREO@gmail.com'; 
                $mail->Password   = 'TU_CLAVE_DE_APLICACION'; 
                
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                $mail->Port       = 465;
                $mail->CharSet    = 'UTF-8';

                $mail->setFrom('TU_CORREO@gmail.com', 'Batidos Natus');
                $mail->addAddress($correo, $user['nombre']);

                $mail->isHTML(true);
                $mail->Subject = 'Recuperación de Contraseña - Batidos Natus';
                
                $enlace = "http://localhost/Batidos%20Natus/login.html?reset=" . $token;
                
                $mail->Body = "Hola <b>" . $user['nombre'] . "</b>,<br><br>Hemos recibido una solicitud para restablecer tu contraseña.<br><br>Haz clic en el siguiente enlace para crear una nueva (válido por 1 hora):<br><br><a href='$enlace'>Restablecer mi contraseña</a>";
                
                $mail->send();
                responder(['success' => true, 'message' => 'Si el correo está registrado, recibirás un enlace.']);
            } catch (Exception $e) {
                responder(['success' => false, 'message' => "No se pudo enviar el correo. Error: {$mail->ErrorInfo}"]);
            }
        } else {
            responder(['success' => true, 'message' => 'Si el correo está registrado, recibirás un enlace.']);
        }
        break;

    case 'restablecer_contrasena':
        $token = $data['token'] ?? '';
        $nueva_contrasena = $data['contrasena'] ?? '';
        
        if (empty($token) || empty($nueva_contrasena)) {
            responder(['success' => false, 'message' => 'Datos incompletos']);
        }
        
        if (strlen($nueva_contrasena) < 3) {
            responder(['success' => false, 'message' => 'La contraseña debe tener al menos 3 caracteres']);
        }
        
        $sql = "SELECT id_usuario FROM usuarios WHERE reset_token = ? AND reset_expires > NOW()";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($user = $result->fetch_assoc()) {
            $hashed_password = password_hash($nueva_contrasena, PASSWORD_DEFAULT);
            
            $sqlUpdate = "UPDATE usuarios SET contrasena = ?, reset_token = NULL, reset_expires = NULL WHERE id_usuario = ?";
            $stmtUpdate = $conn->prepare($sqlUpdate);
            $stmtUpdate->bind_param("si", $hashed_password, $user['id_usuario']);
            
            if ($stmtUpdate->execute()) {
                responder(['success' => true, 'message' => 'Contraseña restablecida correctamente. Ya puedes iniciar sesión.']);
            } else {
                responder(['success' => false, 'message' => 'Error al actualizar la contraseña']);
            }
        } else {
            responder(['success' => false, 'message' => 'El enlace es inválido o ha expirado']);
        }
        break;
    
    default:
        responder(['success' => false, 'message' => 'Acción no válida']);
}
?>