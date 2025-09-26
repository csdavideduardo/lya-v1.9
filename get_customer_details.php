<?php
require 'db_config.php';

// 1. Verificamos la seguridad de la sesión
if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];
$sender_id = $_GET['sender_id'] ?? null;

if (!$sender_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Falta sender_id.']);
    exit;
}

// 2. Buscamos los detalles de la conversación, ASEGURANDO que pertenezca a la empresa del usuario
$sql = "SELECT customer_name, customer_phone, customer_email, customer_address 
        FROM conversations 
        WHERE sender_id = ? AND company_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("si", $sender_id, $company_id);
$stmt->execute();
$result = $stmt->get_result();
$details = $result->fetch_assoc();
$stmt->close();

// Renombramos las claves para que coincidan con lo que espera el frontend
$response_data = [
    'name' => $details['customer_name'] ?? null,
    'phone' => $details['customer_phone'] ?? null,
    'email' => $details['customer_email'] ?? null,
    'address' => $details['customer_address'] ?? null
];

echo json_encode($response_data);
$conn->close();
?>