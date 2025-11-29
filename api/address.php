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

$stmt = $conn->prepare("SELECT address FROM users WHERE userId = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$addresses = json_decode($user['address'], true) ?: [];

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $index = $data['index'] ?? count($addresses);
    $value = $data['value'] ?? '';
    if (empty($value) || strlen($value) <= 255) {
        $addresses[$index] = $value;
        $addressJson = json_encode(array_values(array_filter($addresses)));
        $stmt = $conn->prepare("UPDATE users SET address = ? WHERE userId = ?");
        $stmt->bind_param('si', $addressJson, $userId);
        if ($stmt->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Failed to update address']);
        }
        $stmt->close();
    } else {
        echo json_encode(['error' => 'Address must not exceed 255 characters']);
    }
} elseif ($method === 'DELETE') {
    $data = json_decode(file_get_contents('php://input'), true);
    $index = $data['index'] ?? -1;
    if ($index >= 0 && isset($addresses[$index])) {
        unset($addresses[$index]);
        $addressJson = json_encode(array_values(array_filter($addresses)));
        $stmt = $conn->prepare("UPDATE users SET address = ? WHERE userId = ?");
        $stmt->bind_param('si', $addressJson, $userId);
        if ($stmt->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Failed to remove address']);
        }
        $stmt->close();
    } else {
        echo json_encode(['error' => 'Invalid index']);
    }
}

$conn->close();
?>