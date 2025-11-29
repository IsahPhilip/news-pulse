<?php
include __DIR__ . '/../config/db_connect.php';
header('Content-Type: application/json');
session_start();

$response = ['success' => false];

if (!isset($_SESSION['user']['userId'])) {
    http_response_code(401);
    $response['error'] = 'User not logged in.';
    echo json_encode($response);
    exit;
}

$userId = $_SESSION['user']['userId'];
$authorId = $_POST['authorId'] ?? null;
$action = $_POST['action'] ?? 'follow';

$allowedActions = ['follow', 'unfollow'];
if (!in_array($action, $allowedActions)) {
    http_response_code(400);
    $response['error'] = 'Invalid action.';
    echo json_encode($response);
    exit;
}

if (!$authorId || !is_numeric($authorId)) {
    http_response_code(400);
    $response['error'] = 'Valid Author ID is required.';
    echo json_encode($response);
    exit;
}

// Prevent self-follow
if ($userId == $authorId) {
    http_response_code(400);
    $response['error'] = 'You cannot follow yourself.';
    echo json_encode($response);
    exit;
}

$conn->begin_transaction();

try {
    if ($action === 'follow') {
        // Check if already following
        $checkStmt = $conn->prepare("SELECT followId FROM follows WHERE followerId = ? AND followedId = ?");
        $checkStmt->bind_param('ii', $userId, $authorId);
        $checkStmt->execute();
        $result = $checkStmt->get_result();
        if ($result->num_rows > 0) {
            $checkStmt->close();
            $conn->rollback();
            http_response_code(400);
            $response['error'] = 'You are already following this user.';
            echo json_encode($response);
            exit;
        }
        $checkStmt->close();

        // Insert follow
        $insertStmt = $conn->prepare("INSERT INTO follows (followerId, followedId) VALUES (?, ?)");
        $insertStmt->bind_param('ii', $userId, $authorId);
        $insertStmt->execute();
        $insertStmt->close();

        // Update follower count
        $updateStmt = $conn->prepare("UPDATE users SET followers = followers + 1 WHERE userId = ?");
        $updateStmt->bind_param('i', $authorId);
        $updateStmt->execute();
        $updateStmt->close();

        $response['success'] = true;
        $response['isFollowing'] = true;
        $response['message'] = 'You are now following this user.';
    }

    elseif ($action === 'unfollow') {
        // Check if following
        $checkStmt = $conn->prepare("SELECT followId FROM follows WHERE followerId = ? AND followedId = ?");
        $checkStmt->bind_param('ii', $userId, $authorId);
        $checkStmt->execute();
        $result = $checkStmt->get_result();
        if ($result->num_rows === 0) {
            $checkStmt->close();
            $conn->rollback();
            http_response_code(400);
            $response['error'] = 'You are not following this user.';
            echo json_encode($response);
            exit;
        }
        $checkStmt->close();

        // Delete follow
        $deleteStmt = $conn->prepare("DELETE FROM follows WHERE followerId = ? AND followedId = ?");
        $deleteStmt->bind_param('ii', $userId, $authorId);
        $deleteStmt->execute();
        $deleteStmt->close();

        // Update follower count
        $updateStmt = $conn->prepare("UPDATE users SET followers = followers - 1 WHERE userId = ?");
        $updateStmt->bind_param('i', $authorId);
        $updateStmt->execute();
        $updateStmt->close();

        $response['success'] = true;
        $response['isFollowing'] = false;
        $response['message'] = 'You have unfollowed this user.';
    }

    // Get updated follower count safely
    $countStmt = $conn->prepare("SELECT followers FROM users WHERE userId = ?");
    $countStmt->bind_param('i', $authorId);
    $countStmt->execute();
    $countResult = $countStmt->get_result();
    $row = $countResult->fetch_assoc();
    $response['followers'] = $row['followers'] ?? 0;
    $countStmt->close();

    $conn->commit();
    echo json_encode($response);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    $response['error'] = 'Database error occurred.';
    error_log("Follow API Error: " . $e->getMessage());
    echo json_encode($response);
} finally {
    $conn->close();
}
?>