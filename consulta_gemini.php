<?php
require 'db_config.php';

// CAMBIO 1: El nombre de la función ahora es 'enviarPromptAGemini'
function enviarPromptAGemini($prompt, $apiKey, $projectId) {
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash-latest:generateContent?key=" . $apiKey;
    $data = ['contents' => [['parts' => [['text' => $prompt]]]]];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($data),
        CURLOPT_FAILONERROR    => false
    ]);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code >= 400) {
        $error_details = json_decode($response, true);
        $error_message = $error_details['error']['message'] ?? 'Error desconocido.';
        return ['status' => 'error', 'message' => "Error de API (Código {$http_code}): " . $error_message];
    }

    $decoded_response = json_decode($response, true);
    $full_text = $decoded_response['candidates'][0]['content']['parts'][0]['text'] ?? '';
    return ['status' => 'success', 'answer' => $full_text];
}

// --- LÓGICA PRINCIPAL (AHORA CON MEMORIA) ---
if (!isset($_SESSION['company_id'])) { http_response_code(401); exit; }
$company_id = $_SESSION['company_id'];

$input = json_decode(file_get_contents('php://input'), true);
$user_question = $input['question'] ?? null;
$chat_id = $input['chat_id'] ?? null;

if (!$user_question) { http_response_code(400); exit; }

$conn->begin_transaction();
try {
    // Si no hay un chat_id, creamos uno nuevo.
    if (!$chat_id) {
        $title = implode(' ', array_slice(explode(' ', $user_question), 0, 5));
        $stmt_new_chat = $conn->prepare("INSERT INTO studio_chats (company_id, chat_title) VALUES (?, ?)");
        $stmt_new_chat->bind_param("is", $company_id, $title);
        $stmt_new_chat->execute();
        $chat_id = $stmt_new_chat->insert_id;
        $stmt_new_chat->close();
    }

    // Guardamos la pregunta del usuario en la base de datos
    $stmt_save_user_msg = $conn->prepare("INSERT INTO studio_messages (chat_id, is_from_user, message_text) VALUES (?, 1, ?)");
    $stmt_save_user_msg->bind_param("is", $chat_id, $user_question);
    $stmt_save_user_msg->execute();
    $stmt_save_user_msg->close();

    // --- Construcción del Prompt con Historial y Datos ---
    $stmt_history = $conn->prepare("SELECT is_from_user, message_text FROM studio_messages WHERE chat_id = ? ORDER BY timestamp ASC");
    $stmt_history->bind_param("i", $chat_id);
    $stmt_history->execute();
    $history_result = $stmt_history->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_history->close();

    $stmt_products = $conn->prepare("SELECT name, description, price, stock, units_sold FROM products WHERE company_id = ? ORDER BY units_sold DESC LIMIT 20");
    $stmt_products->bind_param("i", $company_id);
    $stmt_products->execute();
    $products_result = $stmt_products->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_products->close();
    
    $prompt = "Eres un analista de negocios experto. Tu tarea es responder preguntas del dueño del negocio. Sé conciso y da respuestas accionables. \n\n";
    $prompt .= "=== DATOS DEL NEGOCIO (Contexto general) ===\n";
    $prompt .= "-- Catálogo de Productos y Ventas --\n";
    foreach ($products_result as $p) { $prompt .= "- {$p['name']} (Vendidos: {$p['units_sold']})\n"; }

    $prompt .= "\n=== HISTORIAL DE ESTA CONVERSACIÓN ===\n";
    foreach ($history_result as $msg) {
        $role = $msg['is_from_user'] ? 'Usuario' : 'Analista';
        $prompt .= "{$role}: {$msg['message_text']}\n";
    }

    $prompt .= "\n=== TU RESPUESTA COMO ANALISTA EXPERTO: ===\n";
    
    // Llamamos a la API
    $apiKey = 'AIzaSyA4tBcjUaqY4d0R_bR4Q2w6rr0Mftp4Yak'; // ¡Recuerda poner tu clave real aquí!
    $projectId = 'spring-base-471219-g2'; 
    
    // CAMBIO 2: Llamamos a la nueva función con el nuevo nombre
    $api_response = enviarPromptAGemini($prompt, $apiKey, $projectId);

    if ($api_response['status'] === 'success') {
        $model_answer = $api_response['answer'];
        $stmt_save_model_msg = $conn->prepare("INSERT INTO studio_messages (chat_id, is_from_user, message_text) VALUES (?, 0, ?)");
        $stmt_save_model_msg->bind_param("is", $chat_id, $model_answer);
        $stmt_save_model_msg->execute();
        $stmt_save_model_msg->close();
        
        $conn->commit();
        echo json_encode(['status' => 'success', 'answer' => $model_answer, 'chat_id' => $chat_id]);
    } else {
        throw new Exception($api_response['message']);
    }

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>