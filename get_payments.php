<?php
require 'db_config.php';

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    exit;
}
$company_id = $_SESSION['company_id'];

$sql = "SELECT
            p.id,
            p.reference_number,
            p.amount,
            p.payment_method,
            p.status,
            p.created_at,
            o.customer_name
        FROM payments p
        JOIN orders o ON p.order_id = o.id
        WHERE p.company_id = ?
        ORDER BY p.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $company_id);
$stmt->execute();
$result = $stmt->get_result();
$payments = [];

while($row = $result->fetch_assoc()) {
    $row['created_at_formatted'] = date('d/m/Y h:i A', strtotime($row['created_at']));
    $payments[] = $row;
}

echo json_encode($payments);
$conn->close();
?>