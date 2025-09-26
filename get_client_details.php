<?php
require 'db_config.php';

// --- INICIO DE LA CORRECCIÓN ---

// 1. Verificamos la seguridad de la sesión
if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];

// --- FIN DE LA CORRECCIÓN ---

$client_id = $_GET['client_id'] ?? null;
$client_email = $_GET['client_email'] ?? null;
$sender_id = $_GET['sender_id'] ?? null;

if (!$client_id && !$client_email && !$sender_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Faltan datos del cliente.']);
    exit;
}

$client_details = null;
$client_orders = [];
$total_purchase_amount = 0;

if ($sender_id && !$client_email) {
    // AÑADIMOS company_id A LA BÚSQUEDA
    $stmt_find_email = $conn->prepare("SELECT customer_email FROM conversations WHERE sender_id = ? AND company_id = ?");
    $stmt_find_email->bind_param("si", $sender_id, $company_id);
    $stmt_find_email->execute();
    $result_email = $stmt_find_email->get_result();
    if ($result_email->num_rows > 0) {
        $client_email = $result_email->fetch_assoc()['customer_email'];
    }
    $stmt_find_email->close();
}

// 2. CORREGIMOS LA CONSULTA: Añadimos "AND company_id = ?"
if ($client_id) {
    $stmt_client = $conn->prepare("SELECT id, name, email, phone, address FROM clients WHERE id = ? AND company_id = ?");
    $stmt_client->bind_param("ii", $client_id, $company_id);
} else {
    $stmt_client = $conn->prepare("SELECT id, name, email, phone, address FROM clients WHERE email = ? AND company_id = ?");
    $stmt_client->bind_param("si", $client_email, $company_id);
}

$stmt_client->execute();
$result_client = $stmt_client->get_result();
if ($result_client->num_rows > 0) {
    $client_details = $result_client->fetch_assoc();
    $found_client_id = $client_details['id'];

    // Esta consulta ya es segura porque depende del client_id que ya fue validado.
    $sql_orders = "SELECT o.id, o.order_number, o.total_amount, o.created_at, c.sender_id, c.sender_name 
                   FROM orders o 
                   JOIN conversations c ON o.conversation_id = c.id 
                   WHERE o.client_id = ? ORDER BY o.created_at DESC";
    $stmt_orders = $conn->prepare($sql_orders);
    $stmt_orders->bind_param("i", $found_client_id);
    $stmt_orders->execute();
    $result_orders = $stmt_orders->get_result();
    while($row = $result_orders->fetch_assoc()) {
        $row['created_at_formatted'] = date('d/m/Y', strtotime($row['created_at']));
        $client_orders[] = $row;
        $total_purchase_amount += $row['total_amount'];
    }
    $stmt_orders->close();
    
    if (!empty($client_orders)) {
        $client_details['sender_name'] = $client_orders[0]['sender_name'];
    }
}
$stmt_client->close();

echo json_encode([
    'details' => $client_details, 
    'orders' => $client_orders,
    'total_purchase_amount' => $total_purchase_amount
]);
$conn->close();
?>