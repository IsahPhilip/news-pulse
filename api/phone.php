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

$stmt = $conn->prepare("SELECT phone FROM users WHERE userId = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$phones = json_decode($user['phone'], true) ?: [];

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $index = $data['index'] ?? count($phones);
    $value = $data['value'] ?? '';
    if (empty($value) || preg_match('/^[0-9]{10,15}$/', $value)) {
        $phones[$index] = $value;
        $phoneJson = json_encode(array_values(array_filter($phones)));
        $stmt = $conn->prepare("UPDATE users SET phone = ? WHERE userId = ?");
        $stmt->bind_param('si', $phoneJson, $userId);
        if ($stmt->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Failed to update phone']);
        }
        $stmt->close();
    } else {
        echo json_encode(['error' => 'Invalid phone number']);
    }
} elseif ($method === 'DELETE') {
    $data = json_decode(file_get_contents('php://input'), true);
    $index = $data['index'] ?? -1;
    if ($index >= 0 && isset($phones[$index])) {
        unset($phones[$index]);
        $phoneJson = json_encode(array_values(array_filter($phones)));
        $stmt = $conn->prepare("UPDATE users SET phone = ? WHERE userId = ?");
        $stmt->bind_param('si', $phoneJson, $userId);
        if ($stmt->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Failed to remove phone']);
        }
        $stmt->close();
    } else {
        echo json_encode(['error' => 'Invalid index']);
    }
}

$conn->close();
?>