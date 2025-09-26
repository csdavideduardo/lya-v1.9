<?php
require 'db_config.php';

if (!isset($_SESSION['company_id'])) {
    http_response_code(401); // No autorizado
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];

$sql = "SELECT id, sku, name, category, price, stock, image_url, units_sold FROM products WHERE company_id = ? ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $company_id);
$stmt->execute();
$result = $stmt->get_result();
$products = [];

if ($result) {
    while($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}

echo json_encode($products);
$conn->close();
?>