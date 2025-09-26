<?php
require 'db_config.php';

// Leemos el ID del producto que nos envía el frontend
$input = json_decode(file_get_contents('php://input'), true);
$product_id = $input['id'] ?? null;

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    exit;
}

$company_id = $_SESSION['company_id'];
$input = json_decode(file_get_contents('php://input'), true);
$product_id = $input['id'] ?? null;

// Preparamos y ejecutamos la consulta para borrar
$stmt = $conn->prepare("DELETE FROM products WHERE id = ? AND company_id = ?");
$stmt->bind_param("ii", $product_id, $company_id);


if ($stmt->execute()) {
    // Verificamos si realmente se borró una fila
    if ($stmt->affected_rows > 0) {
        echo json_encode(['status' => 'success', 'message' => 'Producto eliminado correctamente.']);
    } else {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'No se encontró un producto con ese ID.']);
    }
} else {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error al eliminar el producto.']);
}

$stmt->close();
$conn->close();
?>