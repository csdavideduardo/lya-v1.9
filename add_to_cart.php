<?php
require 'db_config.php';

// 1. Bloque de seguridad
if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    exit;
}
$company_id = $_SESSION['company_id'];
$input = json_decode(file_get_contents('php://input'), true);
$sender_id = $input['sender_id'] ?? null;
$product_id = $input['product_id'] ?? null;

if (!$sender_id || !$product_id) {
    http_response_code(400);
    exit;
}

// 2. Buscamos la conversación asegurando que pertenezca a la empresa
$stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ? AND company_id = ?");
$stmt_conv->bind_param("si", $sender_id, $company_id);
$stmt_conv->execute();
$conversation = $stmt_conv->get_result()->fetch_assoc();
$stmt_conv->close();

if (!$conversation) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Conversación no encontrada.']);
    exit;
}
$conversation_id = $conversation['id'];

// El resto de la lógica para añadir o actualizar el carrito es correcta
$stmt_check = $conn->prepare("SELECT id, quantity FROM cart_items WHERE conversation_id = ? AND product_id = ?");
$stmt_check->bind_param("ii", $conversation_id, $product_id);
$stmt_check->execute();
$existing_item = $stmt_check->get_result()->fetch_assoc();
$stmt_check->close();

if ($existing_item) {
    $new_quantity = $existing_item['quantity'] + 1;
    $stmt_update = $conn->prepare("UPDATE cart_items SET quantity = ? WHERE id = ?");
    $stmt_update->bind_param("ii", $new_quantity, $existing_item['id']);
    $stmt_update->execute();
    $stmt_update->close();
} else {
    $stmt_insert = $conn->prepare("INSERT INTO cart_items (conversation_id, product_id, quantity) VALUES (?, ?, 1)");
    $stmt_insert->bind_param("ii", $conversation_id, $product_id);
    $stmt_insert->execute();
    $stmt_insert->close();
}

echo json_encode(['status' => 'success', 'message' => 'Producto añadido al carrito.']);
$conn->close();
?>