<?php
require 'db_config.php';
if (!isset($_SESSION['company_id'])) { http_response_code(401); exit; }
$company_id = $_SESSION['company_id'];

$stmt = $conn->prepare("SELECT id, chat_title FROM studio_chats WHERE company_id = ? ORDER BY created_at DESC");
$stmt->bind_param("i", $company_id);
$stmt->execute();
$result = $stmt->get_result();
$chats = $result->fetch_all(MYSQLI_ASSOC);
echo json_encode($chats);
$conn->close();
?>