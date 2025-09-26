<?php
require 'db_config.php';

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    exit;
}
$company_id = $_SESSION['company_id'];

$input = json_decode(file_get_contents('php://input'), true);
$payment_id = $input['payment_id'] ?? null;

if (!$payment_id) {
    http_response_code(400);
    exit;
}

$conn->begin_transaction();

try {
    // 1. Actualizar el estado en la tabla `payments`
    $stmt1 = $conn->prepare("UPDATE payments SET status = 'Comprobante de pago confirmado' WHERE id = ? AND company_id = ?");
    $stmt1->bind_param("ii", $payment_id, $company_id);
    $stmt1->execute();
    if ($stmt1->affected_rows == 0) {
        throw new Exception("No se encontró el pago o no pertenece a tu empresa.");
    }
    $stmt1->close();

    // 2. Obtener el order_id del pago
    $stmt_get_order = $conn->prepare("SELECT order_id FROM payments WHERE id = ?");
    $stmt_get_order->bind_param("i", $payment_id);
    $stmt_get_order->execute();
    $order_id = $stmt_get_order->get_result()->fetch_assoc()['order_id'];
    $stmt_get_order->close();

    // 3. Actualizar el estado en la tabla `orders`
    $stmt2 = $conn->prepare("UPDATE orders SET payment_status = 'Pagado' WHERE id = ?");
    $stmt2->bind_param("i", $order_id);
    $stmt2->execute();
    $stmt2->close();

    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Pago validado correctamente.']);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>