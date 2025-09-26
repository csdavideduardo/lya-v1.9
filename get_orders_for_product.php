<?php
require 'db_config.php';

$product_id = $_GET['product_id'] ?? null;

if (!$product_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Falta el ID del producto.']);
    exit;
}

// Buscamos todas las órdenes que contienen el producto específico
$sql = "SELECT 
            o.id,
            o.order_number
        FROM 
            order_items oi
        JOIN 
            orders o ON oi.order_id = o.id
        WHERE 
            oi.product_id = ?
        ORDER BY
            o.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $product_id);
$stmt->execute();
$result = $stmt->get_result();
$orders = [];

if ($result) {
    while($row = $result->fetch_assoc()) {
        $orders[] = $row;
    }
}

echo json_encode($orders);
$stmt->close();
$conn->close();
?>