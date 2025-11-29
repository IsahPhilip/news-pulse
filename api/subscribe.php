<?php
// subscribe.php
header('Content-Type: application/json');
include __DIR__ . '/../config/db_connect.php';
include __DIR__ . '/../config/config.php';

// Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Get email from request body
$data = json_decode(file_get_contents('php://input'), true);
$email = filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL);

if (!$email) {
    http_response_code(400);
    echo json_encode(['error' => 'Valid email is required']);
    exit;
}

$sql = "INSERT INTO subscribers (email, created_at) VALUES (?, NOW()) 
        ON DUPLICATE KEY UPDATE email = VALUES(email)";
$stmt = $conn->prepare($sql);
$stmt->bind_param('s', $email);

if ($stmt->execute()) {
    echo json_encode(['message' => 'Subscription successful!']);
} else {
    http_response_code(500);
    echo json_encode(['error' => 'Subscription failed']);
}

$stmt->close();
$conn->close();
?>