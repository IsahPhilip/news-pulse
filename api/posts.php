<?php
// api/posts.php
header('Content-Type: application/json');
include __DIR__ . '/../config/db_connect.php';
include __DIR__ . '/../config/config.php';

require_once __DIR__ . '/../vendor/autoload.php';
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
        $decoded = JWT::decode($token, new Key(JWT_SECRET, 'HS256'));
        return $decoded;
    } catch (Exception $e) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid token']);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $userId = isAuthenticated()->userId;
    $title = $data['title'] ?? '';
    $content = $data['content'] ?? '';
    $image = $_FILES['image'] ?? null;
    $imagePath = '/public/img/default-image.jpg';

    if ($image && $image['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../public/uploads/posts/';
        if (!file_exists($uploadDir)) mkdir($uploadDir, 0777, true);
        
        $fileName = $userId . '_' . time() . '.' . pathinfo($image['name'], PATHINFO_EXTENSION);
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
        if (!in_array($image['type'], $allowedTypes) || $image['size'] > 2 * 1024 * 1024) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid or oversized image file']);
            exit;
        }

        if (move_uploaded_file($image['tmp_name'], $uploadDir . $fileName)) {
            $imagePath = '/public/uploads/posts/' . $fileName;
        }
    }

    if (!$title || !$content) {
        http_response_code(400);
        echo json_encode(['error' => 'Title and content are required']);
        exit;
    }

    $sql = "INSERT INTO posts (userId, title, content, image) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('isss', $userId, $title, $content, $imagePath);
    if ($stmt->execute()) {
        echo json_encode(['message' => 'Post created successfully', 'postId' => $conn->insert_id]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to create post']);
    }
    $stmt->close();
} elseif ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    isAuthenticated();
    $data = json_decode(file_get_contents('php://input'), true);
    $action = $data['action'] ?? '';
    $postId = $data['postId'] ?? 0;

    if (!$postId || !in_array($action, ['approve', 'cancel'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action or post ID']);
        exit;
    }

    $status = ($action === 'approve') ? 'approved' : 'cancelled';
    $sql = "UPDATE posts SET status = ? WHERE postId = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('si', $status, $postId);
    if ($stmt->execute()) {
        echo json_encode(['message' => ucfirst($action) . 'd successfully']);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update post']);
    }
    $stmt->close();
}

$conn->close();
?>