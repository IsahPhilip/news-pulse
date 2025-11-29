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
$postId = isset($_POST['postId']) ? (int)$_POST['postId'] : null;
$action = $_POST['action'] ?? 'add';

if (!$postId) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid post ID']);
    exit;
}

if ($action === 'add') {
    $stmt = $conn->prepare("INSERT IGNORE INTO bookmarks (userId, postId, createdAt) VALUES (?, ?, NOW())");
    $stmt->bind_param('ii', $userId, $postId);
} else {
    $stmt = $conn->prepare("DELETE FROM bookmarks WHERE userId = ? AND postId = ?");
    $stmt->bind_param('ii', $userId, $postId);
}

$success = $stmt->execute();
$stmt->close();
$conn->close();

echo json_encode(['success' => $success, 'action' => $action]);
?>