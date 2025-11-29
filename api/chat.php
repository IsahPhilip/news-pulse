<?php
header('Content-Type: application/json');
include __DIR__ . '/../config/db_connect.php';
include __DIR__ . '/../config/config.php';

include __DIR__ . '/../vendor/autoload.php';
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

function isAuthenticated() {
    $headers = apache_request_headers();
    $authHeader = $headers['Authorization'] ?? '';
    $token = str_replace('Bearer ', '', $authHeader);

    if (!$token) {
        http_response_code(401);
        echo json_encode(['error' => 'No token provided']);
        exit;
    }

    try {
        $decoded = JWT::decode($token, new Key($config['JWT_SECRET'], 'HS256'));
        return $decoded->userId;
    } catch (Exception $e) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid token']);
        exit;
    }
}

$userId = isAuthenticated();
$recipientId = $_POST['recipientId'] ?? null;
$action = $_POST['action'] ?? null;

if (!$recipientId || $action !== 'start') {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request']);
    exit;
}

// Prevent self-messaging
if ($userId == $recipientId) {
    http_response_code(400);
    echo json_encode(['error' => 'Cannot message yourself']);
    exit;
}

// Check if chat exists, otherwise create a new one
$chatSql = "SELECT chatId FROM chats WHERE (userId1 = ? AND userId2 = ?) OR (userId1 = ? AND userId2 = ?)";
$stmt = $conn->prepare($chatSql);
$stmt->bind_param('iiii', $userId, $recipientId, $recipientId, $userId);
$stmt->execute();
$result = $stmt->get_result();
$chat = $result->fetch_assoc();
$stmt->close();

if (!$chat) {
    $insertSql = "INSERT INTO chats (userId1, userId2) VALUES (?, ?)";
    $stmt = $conn->prepare($insertSql);
    $stmt->bind_param('ii', $userId, $recipientId);
    if ($stmt->execute()) {
        $chatId = $conn->insert_id;
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to create chat']);
        $stmt->close();
        $conn->close();
        exit;
    }
    $stmt->close();
} else {
    $chatId = $chat['chatId'];
}

// Initial message (optional, can be removed if not needed)
$initialMessage = "Hello! Let's chat.";
$insertMessageSql = "INSERT INTO messages (chatId, senderId, content) VALUES (?, ?, ?)";
$stmt = $conn->prepare($insertMessageSql);
$stmt->bind_param('iis', $chatId, $userId, $initialMessage);
$stmt->execute();
$stmt->close();

http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => 'Chat started successfully',
    'chatId' => $chatId
]);

$conn->close();
?>