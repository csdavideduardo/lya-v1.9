<?php


require 'db_config.php';

function upload_to_imgbb($file_data) {
    $api_key = '801b49f37fc8a78c5486f7f0e14e0c72';
    $url = 'https://api.imgbb.com/1/upload';

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $post_data = [
        'key' => $api_key,
        'image' => base64_encode(file_get_contents($file_data['tmp_name'])),
    ];
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);

    $result = curl_exec($ch);
    $curl_error = curl_error($ch); // Capturamos el error de cURL si existe
    curl_close($ch);

    // Si hubo un error de conexión, lo devolvemos
    if ($curl_error) {
        return ['success' => false, 'error' => 'Error de cURL: ' . $curl_error];
    }

    $response = json_decode($result, true);

    // Si la subida fue exitosa, devolvemos la URL
    if (isset($response['success']) && $response['success']) {
        return ['success' => true, 'url' => $response['data']['url']];
    } else {
        // Si ImgBB dio un error, devolvemos ese error específico
        $imgbb_error = $response['error']['message'] ?? 'Error desconocido de la API de ImgBB.';
        return ['success' => false, 'error' => 'Error de ImgBB: ' . $imgbb_error];
    }
}


date_default_timezone_set('America/Guatemala');

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];

// YA NO LEEMOS JSON. AHORA LEEMOS DATOS DE FORMULARIO.
$sender_id = $_POST['sender_id'] ?? null;
$reference_number = $_POST['reference_number'] ?? null;
$payment_method = $_POST['payment_method'] ?? null;
$receipt_url = null; // Lo inicializamos como nulo

if (!$sender_id || !$payment_method) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Faltan datos esenciales (sender_id, payment_method).']);
    exit;
}

// Para pagos que no son "Contra entrega", el número de referencia es obligatorio
if ($payment_method !== 'Contra entrega' && empty($reference_number)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'El número de comprobante es obligatorio para este método de pago.']);
    exit;
}


$conn->begin_transaction();

try {
    // --- 1. OBTENER DATOS DE LA CONVERSACIÓN Y CARRITO (Lógica existente) ---
    $stmt_conv = $conn->prepare("SELECT id, customer_name, customer_phone, customer_email, customer_address FROM conversations WHERE sender_id = ? AND company_id = ?");
    $stmt_conv->bind_param("si", $sender_id, $company_id);
    $stmt_conv->execute();
    $conversation = $stmt_conv->get_result()->fetch_assoc();
    $stmt_conv->close();
    if (!$conversation) throw new Exception('Conversación no encontrada.');
    $conversation_id = $conversation['id'];
    $customer_name = $conversation['customer_name'];
    $customer_email = $conversation['customer_email'];

    $stmt_cart = $conn->prepare("SELECT p.id, p.price, ci.quantity FROM cart_items ci JOIN products p ON ci.product_id = p.id WHERE ci.conversation_id = ?");
    $stmt_cart->bind_param("i", $conversation_id);
    $stmt_cart->execute();
    $cart_items = $stmt_cart->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_cart->close();
    if (empty($cart_items)) throw new Exception('El carrito está vacío.');
    
    $total_amount = array_reduce($cart_items, fn($sum, $item) => $sum + ($item['price'] * $item['quantity']), 0);

    // --- 2. LÓGICA DE CLIENTE (Lógica existente) ---
    $client_id = null;
    if (!empty($customer_email)) {
        $stmt_client = $conn->prepare("SELECT id FROM clients WHERE email = ? AND company_id = ?");
        $stmt_client->bind_param("si", $customer_email, $company_id);
        // ... (resto de la lógica para buscar/crear cliente es la misma) ...
        $stmt_client->execute();
        $client_result = $stmt_client->get_result();
        if ($client_result->num_rows > 0) {
            $client_id = $client_result->fetch_assoc()['id'];
        } else {
            $stmt_new_client = $conn->prepare("INSERT INTO clients (company_id, name, email, phone, address) VALUES (?, ?, ?, ?, ?)");
            $stmt_new_client->bind_param("issss", $company_id, $customer_name, $customer_email, $conversation['customer_phone'], $conversation['customer_address']);
            $stmt_new_client->execute();
            $client_id = $stmt_new_client->insert_id;
            $stmt_new_client->close();
        }
        $stmt_client->close();
    }
    
    // --- 3. CREAR LA ORDEN (Lógica existente con pequeño ajuste) ---
    $order_number = 'LYA-' . strtoupper(uniqid());
    // Ahora también guardamos el payment_method directamente en la orden para referencia rápida
    $sql_order = "INSERT INTO orders (company_id, conversation_id, client_id, order_number, total_amount, payment_method, customer_name, customer_phone, customer_email, customer_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt_order = $conn->prepare($sql_order);
    $stmt_order->bind_param("iiisdsssss", $company_id, $conversation_id, $client_id, $order_number, $total_amount, $payment_method, $customer_name, $conversation['customer_phone'], $customer_email, $conversation['customer_address']);
    $stmt_order->execute();
    $order_id = $stmt_order->insert_id;
    $stmt_order->close();

    // --- 4. SUBIR IMAGEN DE RECIBO (Lógica nueva) ---
    if (isset($_FILES['receipt_file']) && $_FILES['receipt_file']['error'] == UPLOAD_ERR_OK) {
    // Llamamos a nuestra función de subida mejorada
    $upload_result = upload_to_imgbb($_FILES['receipt_file']);
    
    // Si la subida no fue exitosa, lanzamos una excepción CON EL ERROR DETALLADO
    if (!$upload_result['success']) {
        throw new Exception($upload_result['error']);
    }
    
    // Si fue exitosa, guardamos la URL
    $receipt_url = $upload_result['url'];
}
    // --- 5. CREAR EL REGISTRO DE PAGO (Lógica nueva) ---
    $stmt_payment = $conn->prepare("INSERT INTO payments (company_id, order_id, conversation_id, reference_number, amount, payment_method, receipt_url) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt_payment->bind_param("iiisdss", $company_id, $order_id, $conversation_id, $reference_number, $total_amount, $payment_method, $receipt_url);
    $stmt_payment->execute();
    $stmt_payment->close();

    // --- 6. MOVER ITEMS Y VACIAR CARRITO (Lógica existente) ---
    $stmt_move = $conn->prepare("INSERT INTO order_items (order_id, product_id, product_name, quantity, price_at_sale) SELECT ?, ci.product_id, p.name, ci.quantity, p.price FROM cart_items ci JOIN products p ON ci.product_id = p.id WHERE ci.conversation_id = ?");
    $stmt_move->bind_param("ii", $order_id, $conversation_id);
    $stmt_move->execute();
    $stmt_move->close();
    
    $stmt_clear = $conn->prepare("DELETE FROM cart_items WHERE conversation_id = ?");
    $stmt_clear->bind_param("i", $conversation_id);
    $stmt_clear->execute();
    $stmt_clear->close();
    
    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Orden creada exitosamente.', 'order_number' => $order_number]);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>