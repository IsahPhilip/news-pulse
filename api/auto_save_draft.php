<?php
session_start();
include __DIR__ . '/../config/db_connect.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user']['userId'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$userId = (int)$_SESSION['user']['userId'];
$title = trim($_POST['title'] ?? '');
$content = $_POST['content'] ?? '';
$categoryId = !empty($_POST['categoryId']) ? (int)$_POST['categoryId'] : null;
$autoSaveId = !empty($_POST['autoSaveId']) ? (int)$_POST['autoSaveId'] : null;

if ($title === '' && trim(strip_tags($content)) === '') {
    echo json_encode(['success' => true, 'draftId' => $autoSaveId]);
    exit;
}

$conn->begin_transaction();

try {
    if ($autoSaveId) {
        // Update existing draft
        $stmt = $conn->prepare("UPDATE posts SET title = ?, content = ?, categoryId = ?, updatedAt = NOW() WHERE postId = ? AND userId = ? AND status = 'draft'");
        $stmt->bind_param('ssiii', $title, $content, $categoryId, $autoSaveId, $userId);
        $stmt->execute();
        $stmt->close();
        $draftId = $autoSaveId;
    } else {
        // Create new draft
        $stmt = $conn->prepare("INSERT INTO posts (userId, title, content, categoryId, status, createdAt, updatedAt) VALUES (?, ?, ?, ?, 'draft', NOW(), NOW())");
        $stmt->bind_param('issi', $userId, $title, $content, $categoryId);
        $stmt->execute();
        $draftId = $stmt->insert_id;
        $stmt->close();
    }

    $conn->commit();
    echo json_encode(['success' => true, 'draftId' => $draftId]);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => 'Save failed']);
}
$conn->close();
?>