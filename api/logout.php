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
        JWT::decode($token, new Key($config['JWT_SECRET'], 'HS256'));
        return true;
    } catch (Exception $e) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid token']);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isAuthenticated()) {
    session_start();
    session_destroy();
    setcookie('jwt', '', time() - 3600, '/', '', true, true); // Clear cookie
    http_response_code(200);
    echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}

$conn->close();
?>