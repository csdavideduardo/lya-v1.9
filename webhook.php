<?php
require 'db_config.php';
date_default_timezone_set('America/Guatemala');

function extract_customer_data($text, $conn, $conversation_id) {
    // Patrones que identifican el TIPO de dato, sin buscar palabras clave.
    $patterns = [
        // Un email válido (ej: texto@texto.com)
        'customer_email'  => '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/',
        // Un número de teléfono de 8 dígitos (típico de Guatemala)
        'customer_phone'  => '/\b\d{8}\b/',
        // Una línea que parece un nombre (2 a 4 palabras, sin muchos números)
        'customer_name'   => '/^([A-Za-záéíóúÁÉÍÓÚñÑ\s]{2,}){2,4}$/i', 
        // Una línea que parece dirección (más larga, con letras y números)
        'customer_address'=> '/\b(calle|avenida|zona|ruta|km|casa|apto|apartamento|colonia)\b/i'
    ];

    $found_data = [];
    $lines = explode("\n", trim($text)); // Dividimos el mensaje en líneas

    $potential_name = '';
    $potential_address = '';

    foreach ($lines as $line) {
        $clean_line = trim($line);
        if (empty($clean_line)) continue;

        // 1. Búsquedas por formato exacto (email y teléfono)
        if (preg_match($patterns['customer_email'], $clean_line, $matches)) {
            $found_data['customer_email'] = $matches[0];
            continue; // Pasamos a la siguiente línea
        }
        if (preg_match($patterns['customer_phone'], $clean_line, $matches)) {
            $found_data['customer_phone'] = $matches[0];
            continue;
        }

        // 2. Lógica para diferenciar Nombre de Dirección
        // Si contiene palabras clave de dirección, es una dirección potencial.
        if (preg_match($patterns['customer_address'], $clean_line) || strlen($clean_line) > 25) {
             $potential_address .= $clean_line . ' '; // Concatenamos por si la dirección está en varias líneas
        } 
        // Si parece un nombre y aún no tenemos uno, lo guardamos como candidato
        else if (preg_match($patterns['customer_name'], $clean_line) && empty($potential_name)) {
            $potential_name = $clean_line;
        }
        // Si no es nada de lo anterior, podría ser parte de la dirección
        else {
            $potential_address .= $clean_line . ' ';
        }
    }

    if (!empty($potential_name)) {
        $found_data['customer_name'] = $potential_name;
    }
    if (!empty($potential_address)) {
        $found_data['customer_address'] = trim($potential_address);
    }
    
    // 3. Si encontramos algo, actualizamos la base de datos
    if (!empty($found_data)) {
        $updates = [];
        $params = [];
        $types = '';

        foreach ($found_data as $field => $value) {
            $updates[] = "$field = ?";
            $params[] = $value;
            $types .= 's';
        }

        $params[] = $conversation_id;
        $types .= 'i';

        $sql = "UPDATE conversations SET " . implode(', ', $updates) . " WHERE id = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $stmt->close();
        }
    }
}

$token = $_GET['token'] ?? null;
if (!$token) {
    http_response_code(400);
    exit('Token no proporcionado.');
}

$stmt_company = $conn->prepare("SELECT id FROM companies WHERE webhook_token = ?");
$stmt_company->bind_param("s", $token);
$stmt_company->execute();
$result_company = $stmt_company->get_result();
if ($result_company->num_rows === 0) {
    http_response_code(403);
    exit('Token inválido.');
}
$company_id = $result_company->fetch_assoc()['id'];
$stmt_company->close();

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if ($data && isset($data['sender_id'])) {
    $sender_id = $data['sender_id'];
    $sender_name = $data['sender_name'] ?? 'Usuario Instagram';
    
    $stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ? AND company_id = ?");
    $stmt_conv->bind_param("si", $sender_id, $company_id);
    $stmt_conv->execute();
    $result = $stmt_conv->get_result();
    
    if ($result->num_rows > 0) {
        $conversation_id = $result->fetch_assoc()['id'];
        $stmt_update = $conn->prepare("UPDATE conversations SET last_updated = NOW(), last_message_from_user = TRUE WHERE id = ?");
        $stmt_update->bind_param("i", $conversation_id);
        $stmt_update->execute();
        $stmt_update->close();
    } else {
        $stmt_insert = $conn->prepare("INSERT INTO conversations (company_id, sender_id, sender_name) VALUES (?, ?, ?)");
        $stmt_insert->bind_param("iss", $company_id, $sender_id, $sender_name);
        $stmt_insert->execute();
        $conversation_id = $stmt_insert->insert_id;
        $stmt_insert->close();
    }
    $stmt_conv->close();

    // --- INICIO DE LA SOLUCIÓN CONTRA DUPLICADOS ---

// 1. Verificamos el último mensaje guardado para esta conversación.
$stmt_last_msg = $conn->prepare("SELECT message_text FROM messages WHERE conversation_id = ? ORDER BY timestamp DESC LIMIT 1");
$stmt_last_msg->bind_param("i", $conversation_id);
$stmt_last_msg->execute();
$last_message_result = $stmt_last_msg->get_result();
$last_message_text = $last_message_result->fetch_assoc()['message_text'] ?? null;
$stmt_last_msg->close();

// 2. Si el mensaje que llega es idéntico al último que guardamos, detenemos el script.
if (isset($data['message_text']) && $data['message_text'] === $last_message_text) {
    // Opcional: Puedes registrar que se ignoró un duplicado si lo necesitas.
    // file_put_contents('webhook_log.txt', "Duplicado ignorado para sender_id: $sender_id\n", FILE_APPEND);
    exit(); // Detiene la ejecución para no guardar el duplicado.
}

// --- FIN DE LA SOLUCIÓN ---

    // --- INICIO DE LA CORRECCIÓN FINAL ---
$message_text = $data['message_text'] ?? null;
$timestamp = date('Y-m-d H:i:s');

// Variables por defecto
$message_type = 'text';
$media_url = null;
$db_message_text = $message_text;

// Detectar si el texto del mensaje es una URL de imagen de Facebook/Instagram
// (basado en la URL de tu captura de pantalla)
if (preg_match('/https:\/\/lookaside\.fbsbx\.com\//', $message_text)) {
    $message_type = 'image';
    $media_url = $message_text; // La URL de la imagen es el propio mensaje
    $db_message_text = '[Imagen]';   // Texto para guardar en la base de datos
}

// Guardamos el mensaje solo si hay algo que guardar
if ($db_message_text) {
    $stmt_msg = $conn->prepare(
        "INSERT INTO messages (conversation_id, message_text, is_from_user, timestamp, message_type, media_url) VALUES (?, ?, 1, ?, ?, ?)"
    );

    // CORRECCIÓN DEL ERROR: El bind_param debe tener 5 tipos ("issss"), no 6.
    $stmt_msg->bind_param("issss", $conversation_id, $db_message_text, $timestamp, $message_type, $media_url);
    $stmt_msg->execute();
    $stmt_msg->close();

    // Solo intentamos extraer datos si el mensaje era de tipo texto
    if ($message_type === 'text' && $message_text) {
        extract_customer_data($message_text, $conn, $conversation_id);
    }
}
// --- FIN DE LA CORRECCIÓN FINAL ---
    
    echo json_encode(['status' => 'success', 'message' => 'Webhook procesado.']);

} else {
     http_response_code(400);
     echo json_encode(['status' => 'error', 'message' => 'Cuerpo de la solicitud inválido.']);
}

$conn->close();
?>