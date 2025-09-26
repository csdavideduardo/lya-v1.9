<?php
require 'db_config.php';

try {
    if (!isset($_SESSION['company_id'])) {
        http_response_code(401);
        throw new Exception('No autorizado. Sesión no encontrada.');
    }
    $company_id = $_SESSION['company_id'];
    $order_id = $_GET['order_id'] ?? null;

    if (!$order_id) {
        http_response_code(400);
        throw new Exception('Falta el ID de la orden.');
    }

    // --- CORRECCIÓN: Se restaura la consulta completa para obtener todos los detalles ---
    $sql_details = "SELECT
                        o.order_number, o.customer_name, o.customer_phone,
                        o.customer_email, o.customer_address, o.payment_status, o.total_amount,
                        c.sender_id, c.sender_name,
                        p.reference_number, p.payment_method, p.receipt_url, p.status as payment_validation_status
                    FROM
                        orders o
                    JOIN
                        conversations c ON o.conversation_id = c.id
                    LEFT JOIN
                        payments p ON o.id = p.order_id
                    WHERE
                        o.id = ? AND o.company_id = ?
                    LIMIT 1";

    $stmt_details = $conn->prepare($sql_details);
    if ($stmt_details === false) throw new Exception('Error al preparar la consulta de detalles: ' . $conn->error);
    
    $stmt_details->bind_param("ii", $order_id, $company_id);
    if (!$stmt_details->execute()) throw new Exception('Error al ejecutar la consulta de detalles: ' . $stmt_details->error);
    
    $result_details = $stmt_details->get_result();
    $order_details = $result_details->fetch_assoc();
    $stmt_details->close();

    // Esta parte para obtener los items ya estaba correcta.
    $sql_items = "SELECT product_name, quantity, price_at_sale FROM order_items WHERE order_id = ?";
    $stmt_items = $conn->prepare($sql_items);
    if ($stmt_items === false) throw new Exception('Error al preparar la consulta de items: ' . $conn->error);

    $stmt_items->bind_param("i", $order_id);
    if (!$stmt_items->execute()) throw new Exception('Error al ejecutar la consulta de items: ' . $stmt_items->error);
    
    $result_items = $stmt_items->get_result();
    $order_items = [];
    while($row = $result_items->fetch_assoc()) {
        $order_items[] = $row;
    }
    $stmt_items->close();

    echo json_encode(['details' => $order_details, 'items' => $order_items]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
} finally {
    if (isset($conn)) $conn->close();
}
?>