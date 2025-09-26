<?php
require 'db_config.php';

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];

$sql = "SELECT id, name, email, phone FROM clients WHERE company_id = ? ORDER BY name ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $company_id);
$stmt->execute();
$result = $stmt->get_result();
$clients = [];

if ($result) {
    while($row = $result->fetch_assoc()) {
        $clients[] = $row;
    }
}

echo json_encode($clients);
$conn->close();
?>