<?php
require 'db_config.php';
date_default_timezone_set('America/Guatemala');

// --- SECCIÓN DE CONFIGURACIÓN DE MANYCHAT (YA NO SE USA EL TOKEN CONSTANTE) ---
const TEXT_FLOW_NS      = 'content20250917022305_417217';
const TEXT_CUF_NAME     = 'LYA_Respuesta_Temporal';
const IMAGE_FLOW_NS     = 'content20250918020856_838572';
const IMAGE_CUF_NAME    = 'imagen_portada';

/**
 * Función mejorada que ahora ACEPTA el token como parámetro.
 */
function mc_call(string $endpoint, array $payload, string $token): array {
    if (empty($token)) {
        return ['status' => 'error', 'message' => 'El token de API de ManyChat no fue proporcionado.'];
    }

    $ch = curl_init("https://api.manychat.com/fb/$endpoint");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_FAILONERROR    => false
    ]);

    $raw_response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    if ($curl_error) {
        return ['status' => 'error', 'message' => 'Error de cURL.', 'details' => $curl_error];
    }
    
    $decoded_response = json_decode($raw_response, true);

    if ($http_code >= 400 || (isset($decoded_response['status']) && $decoded_response['status'] !== 'success')) {
         return [
            'status' => 'error', 
            'message' => 'ManyChat devolvió un error.', 
            'http_code' => $http_code,
            'details' => $decoded_response ?? ['raw_response' => $raw_response]
        ];
    }
    
    return $decoded_response ?? ['status' => 'success'];
}


// --- LÓGICA PRINCIPAL DEL SCRIPT ---

// 1. Verificamos la sesión del usuario para obtener el ID de su empresa
if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado. Sesión no encontrada.']);
    exit;
}
$company_id = $_SESSION['company_id'];

// 2. ¡NUEVO! Obtenemos el token de ManyChat específico para esa empresa
$stmt_token = $conn->prepare("SELECT manychat_api_token FROM companies WHERE id = ?");
$stmt_token->bind_param("i", $company_id);
$stmt_token->execute();
$result_token = $stmt_token->get_result();
$company_data = $result_token->fetch_assoc();
$stmt_token->close();

$manychat_token = $company_data['manychat_api_token'] ?? null;
if (!$manychat_token) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'El token de API de ManyChat no está configurado para esta empresa en la base de datos.']);
    exit;
}


$input = json_decode(file_get_contents('php://input'), true);
if (!$input || !isset($input['sender_id'], $input['message_type'])) {
    http_response_code(400);
    echo json_encode(['status'=>'error','message'=>'sender_id y message_type son requeridos']);
    exit;
}

$subscriber_id = (int)$input['sender_id'];
$message_type  = $input['message_type'];
$now = date('Y-m-d H:i:s');
$message_text = null;
$media_url = null;

// Buscamos la conversación asegurando que pertenezca a la empresa del usuario
$stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ? AND company_id = ?");
$stmt_conv->bind_param("si", $subscriber_id, $company_id);
$stmt_conv->execute();
$conversation = $stmt_conv->get_result()->fetch_assoc();
$stmt_conv->close();

if (!$conversation) {
    http_response_code(404);
    echo json_encode(['status'=>'error','message'=>'Conversación no encontrada para esta empresa.']);
    exit;
}
$conversation_id = $conversation['id'];

// Marcamos la conversación como "Atendida"
$stmt_update = $conn->prepare("UPDATE conversations SET last_message_from_user = FALSE WHERE id = ?");
$stmt_update->bind_param("i", $conversation_id);
$stmt_update->execute();
$stmt_update->close();

if ($message_type === 'text') {
    $message_text = $input['reply_text'] ?? '';
} else if ($message_type === 'image') {
    $media_url = $input['media_url'] ?? null;
    $message_text = '[Imagen]';
}

// Guardar mensaje en nuestra base de datos
$stmt_msg = $conn->prepare("INSERT INTO messages (conversation_id, message_text, is_from_user, timestamp, message_type, media_url) VALUES (?, ?, 0, ?, ?, ?)");
$stmt_msg->bind_param("issss", $conversation_id, $message_text, $now, $message_type, $media_url);
$stmt_msg->execute();
$stmt_msg->close();

// 3. ¡ACTUALIZADO! Llamamos a la API de ManyChat pasándole el token correcto
if ($message_type === 'text') {
    $set_cuf = mc_call('subscriber/setCustomFieldByName', ['subscriber_id' => $subscriber_id, 'field_name' => TEXT_CUF_NAME, 'field_value' => $message_text], $manychat_token);
    if ($set_cuf['status'] !== 'success') {
        http_response_code(502);
        echo json_encode(['status'=>'error','message'=>'Falló al establecer el CUF de texto en ManyChat.','manychat_response'=>$set_cuf]);
        exit;
    }
    $send_flow = mc_call('sending/sendFlow', ['subscriber_id' => $subscriber_id, 'flow_ns' => TEXT_FLOW_NS], $manychat_token);
} else if ($message_type === 'image') {
    $set_cuf = mc_call('subscriber/setCustomFieldByName', ['subscriber_id' => $subscriber_id, 'field_name' => IMAGE_CUF_NAME, 'field_value' => $media_url], $manychat_token);
    if ($set_cuf['status'] !== 'success') {
        http_response_code(502);
        echo json_encode(['status'=>'error','message'=>'Falló al establecer el CUF de imagen en ManyChat.','manychat_response'=>$set_cuf]);
        exit;
    }
    $send_flow = mc_call('sending/sendFlow', ['subscriber_id' => $subscriber_id, 'flow_ns' => IMAGE_FLOW_NS], $manychat_token);
} else {
     $send_flow = ['status' => 'error', 'message' => 'Tipo de mensaje no soportado.'];
}

if ($send_flow['status'] !== 'success') {
    http_response_code(502);
    echo json_encode(['status'=>'error','message'=>'Falló al enviar el Flujo en ManyChat.','manychat_response'=>$send_flow]);
    exit;
}

echo json_encode(['status'=>'success','message'=>'Mensaje enviado y guardado exitosamente.']);
$conn->close();
?>