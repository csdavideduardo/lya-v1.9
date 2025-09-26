<?php
require 'db_config.php';

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];

$input = json_decode(file_get_contents('php://input'), true);
$sender_id = $input['sender_id'] ?? null;
$details = $input['details'] ?? [];

if (empty($sender_id) || empty($details)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Faltan sender_id o detalles.']);
    exit;
}

$conn->begin_transaction();

try {
    // --- PASO 1: Actualizar la tabla `conversations` (como ya lo hacía) ---
    $allowed_columns = ['customer_name', 'customer_phone', 'customer_email', 'customer_address'];
    $updates = [];
    $params = [];
    $types = '';

    foreach ($details as $key => $value) {
        if (in_array($key, $allowed_columns)) {
            $updates[] = "$key = ?";
            $params[] = $value;
            $types .= 's';
        }
    }

    if (empty($updates)) {
        throw new Exception('No hay campos válidos para actualizar.');
    }

    $params[] = $sender_id;
    $params[] = $company_id;
    $types .= 'si';

    $sql_conv = "UPDATE conversations SET " . implode(', ', $updates) . " WHERE sender_id = ? AND company_id = ?";
    $stmt_conv = $conn->prepare($sql_conv);
    if (!$stmt_conv) throw new Exception('Error al preparar la consulta de conversación.');
    
    $stmt_conv->bind_param($types, ...$params);
    if (!$stmt_conv->execute()) throw new Exception('Error al actualizar los detalles de la conversación.');
    $stmt_conv->close();

    // --- PASO 2: ¡LA MAGIA! Sincronizar con la tabla `clients` ---
    
    // Primero, obtenemos el email actual de la conversación que acabamos de actualizar.
    $stmt_get_email = $conn->prepare("SELECT customer_email FROM conversations WHERE sender_id = ? AND company_id = ?");
    $stmt_get_email->bind_param("si", $sender_id, $company_id);
    $stmt_get_email->execute();
    $conversation_data = $stmt_get_email->get_result()->fetch_assoc();
    $stmt_get_email->close();
    
    $customer_email = $conversation_data['customer_email'] ?? null;

    // Si la conversación tiene un email, buscamos un cliente con ese email.
    if ($customer_email) {
        // Mapeamos los campos de `conversations` a `clients`
        $client_field_map = [
            'customer_name' => 'name',
            'customer_phone' => 'phone',
            'customer_email' => 'email',
            'customer_address' => 'address'
        ];

        $client_updates = [];
        $client_params = [];
        $client_types = '';

        foreach ($details as $key => $value) {
            if (isset($client_field_map[$key])) {
                $client_updates[] = $client_field_map[$key] . " = ?";
                $client_params[] = $value;
                $client_types .= 's';
            }
        }
        
        // Si hay campos que coinciden, actualizamos la tabla `clients`.
        if(!empty($client_updates)) {
            $client_params[] = $customer_email;
            $client_params[] = $company_id;
            $client_types .= 'si';

            $sql_client = "UPDATE clients SET " . implode(', ', $client_updates) . " WHERE email = ? AND company_id = ?";
            $stmt_client = $conn->prepare($sql_client);
            if($stmt_client){
                $stmt_client->bind_param($client_types, ...$client_params);
                $stmt_client->execute(); // Ejecutamos la actualización, no importa si afecta 0 filas (el cliente podría no existir aún)
                $stmt_client->close();
            }
        }
    }

    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Detalles actualizados y sincronizados.']);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>