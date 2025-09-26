<?php
require 'db_config.php';

// 1. Añadimos el bloque de seguridad
if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    exit;
}
$company_id = $_SESSION['company_id'];
$term = $_GET['term'] ?? '';

if (strlen($term) < 2) {
    echo json_encode([]);
    exit;
}

// 2. Añadimos el filtro de company_id a la consulta
$searchTerm = '%' . $term . '%';
$sql = "SELECT id, name, sku, price, stock, image_url FROM products 
        WHERE company_id = ? AND (name LIKE ? OR sku LIKE ?)
        LIMIT 10";
        
$stmt = $conn->prepare($sql);
$stmt->bind_param("iss", $company_id, $searchTerm, $searchTerm);
$stmt->execute();
$result = $stmt->get_result();
$products = [];
while($row = $result->fetch_assoc()) {
    $products[] = $row;
}

echo json_encode($products);
$stmt->close();
$conn->close();
?>