<?php
require 'db_config.php';
if (!isset($_SESSION['company_id'])) { http_response_code(401); exit; }
$company_id = $_SESSION['company_id'];
$input = json_decode(file_get_contents('php://input'), true);
$sender_id = $input['sender_id'] ?? '';
$product_id = $input['product_id'] ?? 0;
$action = $input['action'] ?? '';
if (empty($sender_id) || empty($product_id) || empty($action)) { http_response_code(400); exit; }
$stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ? AND company_id = ?");
$stmt_conv->bind_param("si", $sender_id, $company_id);
$stmt_conv->execute();
$conversation = $stmt_conv->get_result()->fetch_assoc();
$stmt_conv->close();
if (!$conversation) { http_response_code(404); exit; }
$conversation_id = $conversation['id'];
$stmt_item = $conn->prepare("SELECT id, quantity FROM cart_items WHERE conversation_id = ? AND product_id = ?");
$stmt_item->bind_param("ii", $conversation_id, $product_id);
$stmt_item->execute();
$cart_item = $stmt_item->get_result()->fetch_assoc();
$stmt_item->close();
if ($cart_item) {
    $new_quantity = ($action === 'increase') ? $cart_item['quantity'] + 1 : $cart_item['quantity'] - 1;
    if ($new_quantity > 0) {
        $stmt_update = $conn->prepare("UPDATE cart_items SET quantity = ? WHERE id = ?");
        $stmt_update->bind_param("ii", $new_quantity, $cart_item['id']);
        $stmt_update->execute();
        $stmt_update->close();
    } else {
        $stmt_delete = $conn->prepare("DELETE FROM cart_items WHERE id = ?");
        $stmt_delete->bind_param("i", $cart_item['id']);
        $stmt_delete->execute();
        $stmt_delete->close();
    }
}
echo json_encode(['status' => 'success']);
$conn->close();
?>