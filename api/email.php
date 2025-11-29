<?php
header('Content-Type: application/json');
include __DIR__ . '/../config/db_connect.php';
session_start();

if (!isset($_SESSION['user']['userId'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId = $_SESSION['user']['userId'];
$method = $_SERVER['REQUEST_METHOD'];

$stmt = $conn->prepare("SELECT email FROM users WHERE userId = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$emails = json_decode($user['email'], true) ?: [$user['email']];

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $index = $data['index'] ?? count($emails);
    $value = $data['value'] ?? '';
    if (!empty($value) && filter_var($value, FILTER_VALIDATE_EMAIL)) {
        $emails[$index] = $value;
        $emailJson = json_encode(array_values(array_filter($emails)));
        $stmt = $conn->prepare("UPDATE users SET email = ? WHERE userId = ?");
        $stmt->bind_param('si', $emailJson, $userId);
        if ($stmt->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Failed to update email']);
        }
        $stmt->close();
    } else {
        echo json_encode(['error' => 'Invalid email']);
    }
} elseif ($method === 'DELETE') {
    $data = json_decode(file_get_contents('php://input'), true);
    $index = $data['index'] ?? -1;
    if ($index >= 0 && isset($emails[$index])) {
        unset($emails[$index]);
        $emailJson = json_encode(array_values(array_filter($emails)));
        $stmt = $conn->prepare("UPDATE users SET email = ? WHERE userId = ?");
        $stmt->bind_param('si', $emailJson, $userId);
        if ($stmt->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Failed to remove email']);
        }
        $stmt->close();
    } else {
        echo json_encode(['error' => 'Invalid index']);
    }
}

$conn->close();
?>