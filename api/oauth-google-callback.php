<?php
session_start();
include __DIR__ . '/../config/db_connect.php';
include __DIR__ . '/../vendor/autoload.php';
use League\OAuth2\Client\Provider\Google;
use Firebase\JWT\JWT;

$provider = new Google([
    'clientId' => '605429045-d7jmube4c810g9c70sgccuomvn5krgjb.apps.googleusercontent.com',
    'clientSecret' => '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',
    'redirectUri' => 'http://localhost/NewsPulse/public/pages/oauth-google-callback.php',
    'hostedDomain' => '',
    'scopes' => ['email', 'profile']
]);

if (!empty($_GET['state'])) {
    $state = $_GET['state']; // 'login' or 'register'
}

if (!empty($_GET['code'])) {
    $accessToken = $provider->getAccessToken('authorization_code', ['code' => $_GET['code']]);
    $user = $provider->getResourceOwner($accessToken);
    $email = $user->getEmail();
    $firstName = $user->getFirstName();
    $secondName = $user->getLastName();
    $googleId = $user->getId();
    $avatar = $user->getAvatarUrl() ?? '/public/img/default-image.jpg';

    // Check if user exists
    $stmt = $conn->prepare("SELECT userId FROM users WHERE google_id = ? OR email = ?");
    $stmt->bind_param('ss', $googleId, $email);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($userExists = $result->fetch_assoc()) {
        // Login
        $sql = "SELECT userId, email, role, avatar, first_name, second_name FROM users WHERE userId = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $userExists['userId']);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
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
        $_SESSION['jwt'] = $token;
        header("Location: /index.php");
        exit;
    } else {
        if ($state === 'register') {
            // Register
            $passwordHash = password_hash(uniqid(), PASSWORD_BCRYPT); // Secure default
            $stmt = $conn->prepare("INSERT INTO users (email, passwordHash, role, avatar, first_name, second_name, google_id) VALUES (?, ?, 'user', ?, ?, ?, ?)");
            $stmt->bind_param('ssssss', $email, $passwordHash, $avatar, $firstName, $secondName, $googleId);
            if ($stmt->execute()) {
                $newUserId = $conn->insert_id;
                $user = ['userId' => $newUserId, 'email' => $email, 'role' => 'user', 'avatar' => $avatar, 'first_name' => $firstName, 'second_name' => $secondName];
                $_SESSION['user'] = $user;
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
                $_SESSION['jwt'] = $token;
                header("Location: /index.php");
                exit;
            } else {
                header("Location: /register.php?error=Registration failed");
                exit;
            }
        } else {
            header("Location: /login.php?error=User not found");
            exit;
        }
    }
    $stmt->close();
} else {
    header("Location: /login.php?error=Authorization failed");
    exit;
}

$conn->close();
?>