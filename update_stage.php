<?php
require 'db_config.php';

if (!isset($_SESSION['company_id'])) { http_response_code(401); exit; }
$company_id = $_SESSION['company_id'];

$input = json_decode(file_get_contents('php://input'), true);
$sender_id = $input['sender_id'] ?? null;
$new_stage = $input['new_stage'] ?? null;

if (!$sender_id || !$new_stage) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'sender_id y new_stage son requeridos.']);
    exit;
}

// Actualizamos la nueva columna 'topic_stage' y verificamos el company_id
$stmt = $conn->prepare("UPDATE conversations SET topic_stage = ? WHERE sender_id = ? AND company_id = ?");
$stmt->bind_param("ssi", $new_stage, $sender_id, $company_id);

if ($stmt->execute()) {
    echo json_encode(['status' => 'success', 'message' => 'Tema actualizado correctamente.']);
} else {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error al actualizar el tema.']);
}

$stmt->close();
$conn->close();
?>