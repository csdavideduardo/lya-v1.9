<?php
require 'db_config.php';

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    exit;
}
$company_id = $_SESSION['company_id'];
$payment_id = $_GET['payment_id'] ?? 0;

if (!$payment_id) {
    http_response_code(400);
    exit;
}

$sql = "SELECT
            p.*,
            o.order_number,
            o.customer_name,
            c.sender_id,
            cl.id as client_id
        FROM payments p
        JOIN orders o ON p.order_id = o.id
        JOIN conversations c ON p.conversation_id = c.id
        LEFT JOIN clients cl ON o.client_id = cl.id
        WHERE p.id = ? AND p.company_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $payment_id, $company_id);
$stmt->execute();
$details = $stmt->get_result()->fetch_assoc();

if ($details) {
    echo json_encode($details);
} else {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Pago no encontrado.']);
}

$conn->close();
?>