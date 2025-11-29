<?php
header('Content-Type: application/json');
include __DIR__ . '/../config/db_connect.php';
include __DIR__ . '/../config/config.php';

include __DIR__ . '/../vendor/autoload.php';
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

session_start();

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
        $_SESSION['user'] = [
            'userId' => $decoded->userId,
            'email' => $decoded->email,
            'role' => $decoded->role,
            'avatar' => $decoded->avatar,
            'first_name' => $decoded->first_name,
            'second_name' => $decoded->second_name
        ];
        return $decoded;
    } catch (Exception $e) {
        error_log('JWT Decode Error: ' . $e->getMessage());
        http_response_code(401);
        echo json_encode(['error' => 'Invalid token']);
        exit;
    }
}

if (!isAuthenticated()) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$userId = $_SESSION['user']['userId'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postId = $_POST['postId'] ?? null;
    $content = $_POST['content'] ?? '';
    $commentId = $_POST['commentId'] ?? null; // For edit

    $errors = [];
    if (!$postId) $errors[] = "Post ID is required.";
    if (empty($content)) $errors[] = "Comment content is required.";
    if (strlen($content) > 1000) $errors[] = "Comment must be under 1000 characters.";

    if (empty($errors)) {
        if ($commentId) {
            // Edit existing comment
            $stmt = $conn->prepare("UPDATE comments SET content = ?, updatedAt = NOW() WHERE commentId = ? AND userId = ?");
            $stmt->bind_param('sii', $content, $commentId, $userId);
            $success = $stmt->execute();
            $message = $success ? 'Comment updated!' : 'Failed to update comment.';
        } else {
            // Add new comment
            $stmt = $conn->prepare("INSERT INTO comments (postId, userId, content, createdAt) VALUES (?, ?, ?, NOW())");
            $stmt->bind_param('iis', $postId, $userId, $content);
            $success = $stmt->execute();
            $commentId = $conn->insert_id;
            $message = $success ? 'Comment added!' : 'Failed to add comment.';
        }

        if ($success) {
            echo json_encode(['success' => true, 'message' => $message, 'commentId' => $commentId]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Database error']);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'error' => implode(', ', $errors)]);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $commentId = $_POST['commentId'] ?? null;
    if ($commentId) {
        $stmt = $conn->prepare("DELETE FROM comments WHERE commentId = ? AND userId = ?");
        $stmt->bind_param('ii', $commentId, $userId);
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Comment deleted!']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to delete comment']);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'error' => 'Comment ID required']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
}

$conn->close();
?>