<?php
require 'db_config.php'; // Incluimos db_config para que inicie la sesión

// Verificamos si las variables de sesión que creamos en login.php existen
if (isset($_SESSION['user_id']) && isset($_SESSION['company_id'])) {
    // Si existen, enviamos una respuesta positiva con el nombre y rol del usuario
    echo json_encode([
        'status' => 'success',
        'isLoggedIn' => true,
        'userName' => $_SESSION['user_name'],
        'userRole' => $_SESSION['role']
    ]);
} else {
    // Si no existen, enviamos una respuesta negativa
    echo json_encode(['status' => 'success', 'isLoggedIn' => false]);
}
?>