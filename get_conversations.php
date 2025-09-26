<?php
require 'db_config.php';

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];

$sql = "SELECT 
            c.sender_id, c.sender_name, c.topic_stage, c.last_message_from_user,
            (SELECT m.message_text FROM messages m WHERE m.conversation_id = c.id ORDER BY m.timestamp DESC LIMIT 1) as last_message,
            COUNT(o.id) as order_count
        FROM conversations c
        LEFT JOIN orders o ON c.id = o.conversation_id
        WHERE c.company_id = ?
        GROUP BY c.id
        ORDER BY c.last_updated DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $company_id);
$stmt->execute();
$result = $stmt->get_result();
$conversations = [];

if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $conversations[] = $row;
    }
}

echo json_encode($conversations);
$conn->close();
?>