<?php

require 'db_config.php';

$input = json_decode(file_get_contents('php://input'), true);
$email = $input['email'] ?? '';
$password = $input['password'] ?? '';

if (empty($email) || empty($password)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Email y contraseña son requeridos.']);
    exit;
}

// Buscamos al usuario y todos sus datos importantes
$stmt = $conn->prepare("SELECT id, name, password_hash, role, company_id FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($user = $result->fetch_assoc()) {
    // Verificamos que la contraseña coincida con la versión encriptada
    if (password_verify($password, $user['password_hash'])) {
        // ¡Éxito! Guardamos todo en la sesión
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['company_id'] = $user['company_id'];

        echo json_encode(['status' => 'success', 'message' => 'Inicio de sesión exitoso.']);
    } else {
        http_response_code(401); // No autorizado
        echo json_encode(['status' => 'error', 'message' => 'Credenciales incorrectas.']);
    }
} else {
    http_response_code(401); // No autorizado
    echo json_encode(['status' => 'error', 'message' => 'Credenciales incorrectas.']);
}
$stmt->close();
$conn->close();
?>