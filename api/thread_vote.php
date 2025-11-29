<?php
session_start();
include __DIR__ . '/../config/db_connect.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user']['userId'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId = $_SESSION['user']['userId'];
$threadId = $_POST['threadId'] ?? 0;
$action = $_POST['action'] ?? 'upvote';

if (!$threadId || ($action !== 'upvote' && $action !== 'unvote')) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid input']);
    exit;
}

$conn->begin_transaction();

try {
    if ($action === 'upvote') {
        $checkStmt = $conn->prepare("SELECT voteId FROM thread_votes WHERE threadId = ? AND userId = ?");
        $checkStmt->bind_param('ii', $threadId, $userId);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows > 0) {
            $checkStmt->close();
            $conn->rollback();
            http_response_code(400);
            echo json_encode(['error' => 'Already voted']);
            exit;
        }
        $checkStmt->close();

        $insertStmt = $conn->prepare("INSERT INTO thread_votes (threadId, userId) VALUES (?, ?)");
        $insertStmt->bind_param('ii', $threadId, $userId);
        $insertStmt->execute();
        $insertStmt->close();

        $updateStmt = $conn->prepare("UPDATE threads SET upvotes = upvotes + 1 WHERE threadId = ?");
        $updateStmt->bind_param('i', $threadId);
        $updateStmt->execute();
        $updateStmt->close();

        // Create notification for author
        $authorStmt = $conn->prepare("SELECT userId FROM threads WHERE threadId = ?");
        $authorStmt->bind_param('i', $threadId);
        $authorStmt->execute();
        $authorId = $authorStmt->get_result()->fetch_assoc()['userId'];
        $authorStmt->close();

        if ($authorId != $userId) {
            $notifStmt = $conn->prepare("INSERT INTO notifications (userId, type, threadId, fromUserId, message) VALUES (?, 'upvote', ?, ?, ?)");
            $message = $_SESSION['user']['first_name'] . ' upvoted your thread';
            $notifStmt->bind_param('iisi', $authorId, $threadId, $userId, $message);
            $notifStmt->execute();
            $notifStmt->close();
        }
    } else { // unvote
        $deleteStmt = $conn->prepare("DELETE FROM thread_votes WHERE threadId = ? AND userId = ?");
        $deleteStmt->bind_param('ii', $threadId, $userId);
        $deleteStmt->execute();
        $deleteStmt->close();

        $updateStmt = $conn->prepare("UPDATE threads SET upvotes = upvotes - 1 WHERE threadId = ?");
        $updateStmt->bind_param('i', $threadId);
        $updateStmt->execute();
        $updateStmt->close();
    }

    $conn->commit();

    $countStmt = $conn->prepare("SELECT upvotes FROM threads WHERE threadId = ?");
    $countStmt->bind_param('i', $threadId);
    $countStmt->execute();
    $upvotes = $countStmt->get_result()->fetch_assoc()['upvotes'];
    $countStmt->close();

    $votedStmt = $conn->prepare("SELECT COUNT(*) as voted FROM thread_votes WHERE threadId = ? AND userId = ?");
    $votedStmt->bind_param('ii', $threadId, $userId);
    $votedStmt->execute();
    $voted = $votedStmt->get_result()->fetch_assoc()['voted'] > 0;
    $votedStmt->close();

    echo json_encode([
        'success' => true,
        'upvotes' => $upvotes,
        'voted' => $voted
    ]);
} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}
$conn->close();
?>