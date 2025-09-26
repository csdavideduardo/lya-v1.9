<?php
require 'db_config.php';

$input = json_decode(file_get_contents('php://input'), true);

// Datos del formulario de registro
$company_name = $input['company_name'] ?? '';
$admin_name = $input['admin_name'] ?? '';
$admin_email = $input['admin_email'] ?? '';
$admin_password = $input['admin_password'] ?? '';

if (empty($company_name) || empty($admin_name) || empty($admin_email) || empty($admin_password)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Todos los campos son obligatorios.']);
    exit;
}

// Iniciar una transacción para asegurar que ambas operaciones (crear empresa y crear usuario) se completen con éxito.
$conn->begin_transaction();

try {
    // 1. Crear la nueva empresa
    $stmt_company = $conn->prepare("INSERT INTO companies (company_name) VALUES (?)");
    $stmt_company->bind_param("s", $company_name);
    if (!$stmt_company->execute()) {
        throw new Exception("Error al crear la empresa.");
    }
    $new_company_id = $stmt_company->insert_id;
    $stmt_company->close();

    // 2. Crear el usuario administrador para esa empresa
    $password_hash = password_hash($admin_password, PASSWORD_DEFAULT);
    $admin_role = 'admin'; // Asignamos el rol de admin

    $stmt_user = $conn->prepare("INSERT INTO users (name, email, password_hash, role, company_id) VALUES (?, ?, ?, ?, ?)");
    $stmt_user->bind_param("ssssi", $admin_name, $admin_email, $password_hash, $admin_role, $new_company_id);
    if (!$stmt_user->execute()) {
        // Código 1062 es para 'entrada duplicada', que en este caso es el email.
        if ($conn->errno == 1062) {
             throw new Exception("El correo electrónico ya está registrado.");
        }
        throw new Exception("Error al crear el usuario administrador.");
    }
    $stmt_user->close();

    // Si todo salió bien, confirmamos los cambios en la base de datos
    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => '¡Empresa y administrador registrados con éxito!']);

} catch (Exception $e) {
    // Si algo falló, revertimos todos los cambios para no dejar datos inconsistentes
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>