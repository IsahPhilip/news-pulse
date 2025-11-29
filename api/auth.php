<?php
header('Content-Type: application/json');

// Disable HTML error display and enable logging
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/error.log');

include __DIR__ . '/../config/db_connect.php';
include __DIR__ . '/../config/config.php';

require_once __DIR__ . '/../vendor/autoload.php';
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE) {
    error_log('Invalid JSON input: ' . file_get_contents('php://input'));
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON input']);
    exit;
}

$email = $data['email'] ?? '';
$password = $data['password'] ?? '';
$action = $data['action'] ?? '';
$state = $data['state'] ?? ''; // 'login' or 'register' for social

// Handle file upload for avatar (for register only via API)
$avatar = $_FILES['avatar'] ?? null;
$avatarPath = '/public/img/default-image.jpg';

if ($action === 'register' && $avatar && $avatar['error'] === UPLOAD_ERR_OK) {
    $uploadDir = __DIR__ . '/../public/uploads/avatars/';
    if (!file_exists($uploadDir)) {
        if (!mkdir($uploadDir, 0777, true)) {
            error_log('Failed to create upload directory: ' . $uploadDir);
            http_response_code(500);
            echo json_encode(['error' => 'Server error']);
            exit;
        }
    }
    
    $fileName = $email . '_' . time() . '.' . pathinfo($avatar['name'], PATHINFO_EXTENSION);
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
    if (!in_array($avatar['type'], $allowedTypes) || $avatar['size'] > 2 * 1024 * 1024) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid or oversized image file']);
        exit;
    }

    if (move_uploaded_file($avatar['tmp_name'], $uploadDir . $fileName)) {
        $avatarPath = '/public/uploads/avatars/' . $fileName;
    } else {
        error_log('Failed to move uploaded file: ' . $avatar['tmp_name']);
        http_response_code(500);
        echo json_encode(['error' => 'Server error']);
        exit;
    }
}

if (!isValidEmail($email) || !$password || !$action) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid input']);
    exit;
}

if ($action === 'register') {
    $firstName = $data['first_name'] ?? '';
    $secondName = $data['second_name'] ?? '';
    if (empty($firstName) || empty($secondName)) {
        http_response_code(400);
        echo json_encode(['error' => 'First name and second name are required']);
        exit;
    }
    $passwordHash = password_hash($password, PASSWORD_BCRYPT);
    $sql = "INSERT INTO users (email, passwordHash, role, avatar, first_name, second_name) VALUES (?, ?, 'user', ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        error_log('Prepare failed: ' . $conn->error);
        http_response_code(500);
        echo json_encode(['error' => 'Database error']);
        exit;
    }
    $stmt->bind_param('sssss', $email, $passwordHash, $avatarPath, $firstName, $secondName);
    if ($stmt->execute()) {
        echo json_encode(['message' => 'Registration successful, please login']);
    } else {
        error_log('Execute failed: ' . $conn->error);
        http_response_code(400);
        echo json_encode(['error' => 'Email already exists or database error']);
    }
    $stmt->close();
} elseif ($action === 'login') {
    $sql = "SELECT userId, passwordHash, role, avatar, first_name, second_name FROM users WHERE email = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        error_log('Prepare failed: ' . $conn->error);
        http_response_code(500);
        echo json_encode(['error' => 'Database error']);
        exit;
    }
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($user = $result->fetch_assoc()) {
        if (password_verify($password, $user['passwordHash'])) {
            session_start();
            $_SESSION['user'] = [
                'userId' => $user['userId'],
                'email' => $email,
                'role' => $user['role'],
                'avatar' => $user['avatar'],
                'first_name' => $user['first_name'],
                'second_name' => $user['second_name']
            ];
            $payload = [
                'userId' => $user['userId'],
                'email' => $email,
                'role' => $user['role'],
                'avatar' => $user['avatar'],
                'first_name' => $user['first_name'],
                'second_name' => $user['second_name'],
                'exp' => time() + $config['JWT_EXPIRY']
            ];
            if (!isset($config['JWT_SECRET']) || !isset($config['JWT_EXPIRY'])) {
                error_log('Missing JWT configuration');
                http_response_code(500);
                echo json_encode(['error' => 'Server configuration error']);
                exit;
            }
            $token = JWT::encode($payload, $config['JWT_SECRET'], 'HS256');
            echo json_encode(['token' => $token, 'avatar' => $user['avatar']]);
        } else {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid password']);
        }
    } else {
        http_response_code(401);
        echo json_encode(['error' => 'User not found']);
    }
    $stmt->close();
} elseif ($action === 'social') {
    $provider = $data['provider'] ?? '';
    $state = $data['state'] ?? '';
    $googleId = $data['google_id'] ?? '';
    $facebookId = $data['facebook_id'] ?? '';

    if ($provider === 'google' && $googleId) {
        $sql = "SELECT userId, email, role, avatar, first_name, second_name FROM users WHERE google_id = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            error_log('Prepare failed: ' . $conn->error);
            http_response_code(500);
            echo json_encode(['error' => 'Database error']);
            exit;
        }
        $stmt->bind_param('s', $googleId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($user = $result->fetch_assoc()) {
            $_SESSION['user'] = $user;
            $payload = [
                'userId' => $user['userId'],
                'email' => $user['email'],
                'role' => $user['role'],
                'avatar' => $user['avatar'],
                'first_name' => $user['first_name'],
                'second_name' => $user['second_name'],
                'exp' => time() + $config['JWT_EXPIRY']
            ];
            $token = JWT::encode($payload, $config['JWT_SECRET'], 'HS256');
            echo json_encode(['token' => $token, 'message' => 'Google login successful']);
        } else if ($state === 'register') {
            $firstName = $data['first_name'] ?? '';
            $secondName = $data['second_name'] ?? '';
            $email = $data['email'] ?? '';
            $passwordHash = password_hash($data['password'] ?? 'secure_default_hash', PASSWORD_BCRYPT);
            $avatar = $data['avatar'] ?? '/public/img/default-image.jpg';
            $stmt = $conn->prepare("INSERT INTO users (email, passwordHash, role, avatar, first_name, second_name, google_id) VALUES (?, ?, 'user', ?, ?, ?, ?)");
            if ($stmt === false) {
                error_log('Prepare failed: ' . $conn->error);
                http_response_code(500);
                echo json_encode(['error' => 'Database error']);
                exit;
            }
            $stmt->bind_param('ssssss', $email, $passwordHash, $avatar, $firstName, $secondName, $googleId);
            if ($stmt->execute()) {
                $newUserId = $conn->insert_id;
                $_SESSION['user'] = [
                    'userId' => $newUserId,
                    'email' => $email,
                    'role' => 'user',
                    'avatar' => $avatar,
                    'first_name' => $firstName,
                    'second_name' => $secondName
                ];
                $payload = [
                    'userId' => $newUserId,
                    'email' => $email,
                    'role' => 'user',
                    'avatar' => $avatar,
                    'first_name' => $firstName,
                    'second_name' => $secondName,
                    'exp' => time() + $config['JWT_EXPIRY']
                ];
                $token = JWT::encode($payload, $config['JWT_SECRET'], 'HS256');
                echo json_encode(['token' => $token, 'message' => 'Google registration successful']);
            } else {
                error_log('Execute failed: ' . $conn->error);
                http_response_code(400);
                echo json_encode(['error' => 'Registration failed']);
            }
            $stmt->close();
        } else {
            http_response_code(401);
            echo json_encode(['error' => 'User not found for Google login']);
        }
    } elseif ($provider === 'facebook' && $facebookId) {
        $sql = "SELECT userId, email, role, avatar, first_name, second_name FROM users WHERE facebook_id = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            error_log('Prepare failed: ' . $conn->error);
            http_response_code(500);
            echo json_encode(['error' => 'Database error']);
            exit;
        }
        $stmt->bind_param('s', $facebookId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($user = $result->fetch_assoc()) {
            $_SESSION['user'] = $user;
            $payload = [
                'userId' => $user['userId'],
                'email' => $user['email'],
                'role' => $user['role'],
                'avatar' => $user['avatar'],
                'first_name' => $user['first_name'],
                'second_name' => $user['second_name'],
                'exp' => time() + $config['JWT_EXPIRY']
            ];
            $token = JWT::encode($payload, $config['JWT_SECRET'], 'HS256');
            echo json_encode(['token' => $token, 'message' => 'Facebook login successful']);
        } else if ($state === 'register') {
            $firstName = $data['first_name'] ?? '';
            $secondName = $data['second_name'] ?? '';
            $email = $data['email'] ?? '';
            $passwordHash = password_hash($data['password'] ?? 'secure_default_hash', PASSWORD_BCRYPT);
            $avatar = $data['avatar'] ?? '/public/img/default-image.jpg';
            $stmt = $conn->prepare("INSERT INTO users (email, passwordHash, role, avatar, first_name, second_name, facebook_id) VALUES (?, ?, 'user', ?, ?, ?, ?)");
            if ($stmt === false) {
                error_log('Prepare failed: ' . $conn->error);
                http_response_code(500);
                echo json_encode(['error' => 'Database error']);
                exit;
            }
            $stmt->bind_param('ssssss', $email, $passwordHash, $avatar, $firstName, $secondName, $facebookId);
            if ($stmt->execute()) {
                $newUserId = $conn->insert_id;
                $_SESSION['user'] = [
                    'userId' => $newUserId,
                    'email' => $email,
                    'role' => 'user',
                    'avatar' => $avatar,
                    'first_name' => $firstName,
                    'second_name' => $secondName
                ];
                $payload = [
                    'userId' => $newUserId,
                    'email' => $email,
                    'role' => 'user',
                    'avatar' => $avatar,
                    'first_name' => $firstName,
                    'second_name' => $secondName,
                    'exp' => time() + $config['JWT_EXPIRY']
                ];
                $token = JWT::encode($payload, $config['JWT_SECRET'], 'HS256');
                echo json_encode(['token' => $token, 'message' => 'Facebook registration successful']);
            } else {
                error_log('Execute failed: ' . $conn->error);
                http_response_code(400);
                echo json_encode(['error' => 'Registration failed']);
            }
            $stmt->close();
        } else {
            http_response_code(401);
            echo json_encode(['error' => 'User not found for Facebook login']);
        }
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid provider or ID']);
    }
}

$conn->close();
?>