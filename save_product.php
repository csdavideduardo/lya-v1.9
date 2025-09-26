<?php
require 'db_config.php';

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $product_id = $_POST['id'] ?? null;
    $sku = !empty($_POST['sku']) ? $_POST['sku'] : null;
    $name = $_POST['name'] ?? '';
    $description = $_POST['description'] ?? '';
    $price = $_POST['price'] ?? 0.00;
    $cost = !empty($_POST['cost']) ? $_POST['cost'] : 0.00;
    $category = $_POST['category'] ?? '';
    $stock = $_POST['stock'] ?? 0;
    $image_url = $_POST['image_url'] ?? null;

    if (empty($name) || !isset($_POST['price'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'El nombre y el precio son obligatorios.']);
        exit;
    }

    if ($product_id) {
        // Al ACTUALIZAR, añadimos "AND company_id = ?" para seguridad
        $sql = "UPDATE products SET sku=?, name=?, description=?, price=?, cost=?, category=?, stock=?, image_url=? WHERE id=? AND company_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssddsisi", $sku, $name, $description, $price, $cost, $category, $stock, $image_url, $product_id, $company_id);
    } 
    else {
        // Al CREAR, añadimos el company_id
        $sql = "INSERT INTO products (company_id, sku, name, description, price, cost, category, stock, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isssddsis", $company_id, $sku, $name, $description, $price, $cost, $category, $stock, $image_url);
    }

    if ($stmt->execute()) {
        if ($product_id && $stmt->affected_rows == 0) {
             echo json_encode(['status' => 'error', 'message' => 'Error: No se encontró el producto o no pertenece a tu empresa.']);
        } else {
             $message = $product_id ? 'Producto actualizado correctamente.' : 'Producto añadido correctamente.';
             echo json_encode(['status' => 'success', 'message' => $message]);
        }
    } else {
        http_response_code(500);
        if ($conn->errno == 1062) {
             echo json_encode(['status' => 'error', 'message' => 'Error: El SKU ingresado ya existe.']);
        } else {
             echo json_encode(['status' => 'error', 'message' => 'Error al guardar el producto: ' . $stmt->error]);
        }
    }
    $stmt->close();
}
$conn->close();
?>