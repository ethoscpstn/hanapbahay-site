<?php
require_once 'mysql_connect.php';
header('Content-Type: application/json');

if (!isset($_POST['message']) || !isset($_POST['conversation_id'])) {
    echo json_encode(['success' => false, 'error' => 'Missing required parameters']);
    exit;
}

session_start();
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'User not authenticated']);
    exit;
}

$message = trim($_POST['message']);
$conversation_id = intval($_POST['conversation_id']);
$user_id = $_SESSION['user_id'];

if (empty($message)) {
    echo json_encode(['success' => false, 'error' => 'Message cannot be empty']);
    exit;
}

try {
    $stmt = $conn->prepare("
        INSERT INTO chat_messages (conversation_id, sender_id, message_content, sent_time) 
        VALUES (?, ?, ?, NOW())
    ");
    
    $stmt->bind_param("iis", $conversation_id, $user_id, $message);
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message_id' => $conn->insert_id,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    } else {
        throw new Exception("Failed to send message");
    }
} catch (Exception $e) {
    error_log("Error in send_message.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Failed to send message']);
}

$stmt->close();
$conn->close();