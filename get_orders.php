<?php
require 'db_config.php';

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    exit;
}
$company_id = $_SESSION['company_id'];

// --- CORRECCIÓN: Se añaden 'o.payment_method' y 'p.status' a la lista de selección ---
$sql_base = "SELECT DISTINCT 
                o.id, o.order_number, o.total_amount, o.customer_name, 
                o.created_at, o.order_stage, o.payment_status,
                o.payment_method, p.status as receipt_status
             FROM orders o
             LEFT JOIN payments p ON o.id = p.order_id
             LEFT JOIN order_items oi ON o.id = oi.order_id
             LEFT JOIN products pr ON oi.product_id = pr.id";

$where_clauses = ["o.company_id = ?"];
$params = [$company_id];
$types = "i";

// El resto de la lógica de filtros que ya tenías es correcta y se queda igual.
if (isset($_GET['status']) && $_GET['status'] == 'archived') {
    $where_clauses[] = "o.order_stage = 'Enviado' AND o.shipped_at <= NOW() - INTERVAL 7 DAY";
} else {
    $where_clauses[] = "(o.order_stage != 'Enviado' OR o.shipped_at > NOW() - INTERVAL 7 DAY OR o.shipped_at IS NULL)";
}

if (!empty($_GET['stage'])) { $where_clauses[] = "o.order_stage = ?"; $params[] = $_GET['stage']; $types .= "s"; }
if (!empty($_GET['product'])) { $where_clauses[] = "pr.name LIKE ?"; $params[] = "%".$_GET['product']."%"; $types .= "s"; }
if (!empty($_GET['payment_method'])) { $where_clauses[] = "o.payment_method = ?"; $params[] = $_GET['payment_method']; $types .= "s"; }
if (!empty($_GET['payment_status'])) { $where_clauses[] = "o.payment_status = ?"; $params[] = $_GET['payment_status']; $types .= "s"; }
if (!empty($_GET['receipt_status'])) { $where_clauses[] = "p.status = ?"; $params[] = $_GET['receipt_status']; $types .= "s"; }
if (!empty($_GET['date_from'])) { $where_clauses[] = "o.created_at >= ?"; $params[] = $_GET['date_from']; $types .= "s"; }
if (!empty($_GET['date_to'])) { $where_clauses[] = "o.created_at <= ?"; $params[] = $_GET['date_to'] . ' 23:59:59'; $types .= "s"; }

$sql_final = $sql_base . " WHERE " . implode(" AND ", $where_clauses) . " ORDER BY o.created_at DESC";
$stmt = $conn->prepare($sql_final);
if ($stmt) {
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $orders = [];
    while($row = $result->fetch_assoc()) {
        $row['created_at_formatted'] = date('d/m/Y h:i A', strtotime($row['created_at']));
        $orders[] = $row;
    }
    echo json_encode($orders);
    $stmt->close();
} else {
    http_response_code(500);
    echo json_encode(["error" => "Error en la consulta SQL: " . $conn->error]);
}
$conn->close();
?>