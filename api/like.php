<?php
include __DIR__ . '/../config/db_connect.php';
header('Content-Type: application/json');

session_start();

$response = ['success' => false];

if (!isset($_SESSION['user']['userId'])) {
    $response['error'] = 'User not logged in.';
    echo json_encode($response);
    exit;
}

$userId = $_SESSION['user']['userId'];
$postId = $_POST['postId'] ?? null;
$action = $_POST['action'] ?? 'like';

if (!$postId) {
    $response['error'] = 'Post ID is required.';
    echo json_encode($response);
    exit;
}

// Start transaction
$conn->begin_transaction();

try {
    $stmt = $conn->prepare("SELECT likes FROM posts WHERE postId = ?");
    $stmt->bind_param('i', $postId);
    $stmt->execute();
    $post = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$post) {
        throw new Exception('Post not found.');
    }

    $currentLikes = $post['likes'];

    if ($action === 'like') {
        $checkStmt = $conn->prepare("SELECT likeId FROM likes WHERE userId = ? AND postId = ?");
        $checkStmt->bind_param('ii', $userId, $postId);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows > 0) {
            $response['error'] = 'You have already liked this post.';
            echo json_encode($response);
            $conn->rollback();
            exit;
        }
        $checkStmt->close();

        $insertStmt = $conn->prepare("INSERT INTO likes (userId, postId) VALUES (?, ?)");
        $insertStmt->bind_param('ii', $userId, $postId);
        $insertStmt->execute();
        $insertStmt->close();

        $newLikes = $currentLikes + 1;
        $updateStmt = $conn->prepare("UPDATE posts SET likes = ? WHERE postId = ?");
        $updateStmt->bind_param('ii', $newLikes, $postId);
        $updateStmt->execute();
        $updateStmt->close();

        $response['success'] = true;
        $response['likes'] = $newLikes;
        $response['isLiked'] = true;
        $response['message'] = 'Post liked successfully.';
    } elseif ($action === 'unlike') {
        $checkStmt = $conn->prepare("SELECT likeId FROM likes WHERE userId = ? AND postId = ?");
        $checkStmt->bind_param('ii', $userId, $postId);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows === 0) {
            $response['error'] = 'You have not liked this post.';
            echo json_encode($response);
            $conn->rollback();
            exit;
        }
        $checkStmt->close();

        $deleteStmt = $conn->prepare("DELETE FROM likes WHERE userId = ? AND postId = ?");
        $deleteStmt->bind_param('ii', $userId, $postId);
        $deleteStmt->execute();
        $deleteStmt->close();

        $newLikes = $currentLikes - 1;
        $updateStmt = $conn->prepare("UPDATE posts SET likes = ? WHERE postId = ?");
        $updateStmt->bind_param('ii', $newLikes, $postId);
        $updateStmt->execute();
        $updateStmt->close();

        $response['success'] = true;
        $response['likes'] = $newLikes;
        $response['isLiked'] = false;
        $response['message'] = 'Post unliked successfully.';
    }

    $conn->commit();
} catch (Exception $e) {
    $conn->rollback();
    $response['error'] = 'An error occurred: ' . $e->getMessage();
}

echo json_encode($response);
$conn->close();
?>