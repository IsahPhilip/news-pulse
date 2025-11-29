<?php
session_start();
include __DIR__ . '/../config/db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId = $_SESSION['user']['userId'];
$threadId = $_POST['threadId'] ?? 0;
$content = $_POST['content'] ?? '';

if (!$threadId || empty($content)) {
    http_response_code(400);
    echo json_encode(['error' => 'Thread ID and content are required']);
    exit;
}

$stmt = $conn->prepare("INSERT INTO thread_replies (threadId, userId, content, createdAt) VALUES (?, ?, ?, NOW())");
$stmt->bind_param('iis', $threadId, $userId, $content);
$success = $stmt->execute();
$stmt->close();
$conn->close();

echo json_encode(['success' => $success]);
?>