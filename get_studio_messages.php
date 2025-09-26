<?php
require 'db_config.php';
if (!isset($_SESSION['company_id'])) { http_response_code(401); exit; }
$company_id = $_SESSION['company_id'];
$chat_id = $_GET['chat_id'] ?? 0;

if (!$chat_id) { http_response_code(400); exit; }

// Verificamos que el chat pertenezca a la empresa
$stmt = $conn->prepare("SELECT m.is_from_user, m.message_text FROM studio_messages m JOIN studio_chats c ON m.chat_id = c.id WHERE m.chat_id = ? AND c.company_id = ? ORDER BY m.timestamp ASC");
$stmt->bind_param("ii", $chat_id, $company_id);
$stmt->execute();
$result = $stmt->get_result();
$messages = $result->fetch_all(MYSQLI_ASSOC);
echo json_encode($messages);
$conn->close();
?>