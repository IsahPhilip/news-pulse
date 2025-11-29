<?php
include __DIR__ . '/../../config/db_connect.php';
include __DIR__ . '/../../config/config.php';
session_start();

// JWT Validation
include __DIR__ . '/../../vendor/autoload.php';
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

function isAuthenticated() {
    $headers = apache_request_headers();
    $authHeader = $headers['Authorization'] ?? '';
    $token = str_replace('Bearer ', '', $authHeader);

    if (!$token || !isset($_SESSION['jwt']) || $_SESSION['jwt'] !== $token) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized']);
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
        return $decoded->userId;
    } catch (Exception $e) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid token']);
        exit;
    }
}

function rateLimit($userId) {
    $rateLimitDir = __DIR__ . '/../../rate_limits';
    if (!is_dir($rateLimitDir)) {
        mkdir($rateLimitDir, 0777, true);
    }

    $file = $rateLimitDir . "/{$userId}.txt";
    $limit = 10; // Max 10 requests
    $window = 60; // 1-minute window

    if (file_exists($file)) {
        $data = json_decode(file_get_contents($file), true);
        $now = time();
        if (isset($data['expires']) && $now > $data['expires']) {
            $data = ['count' => 0, 'expires' => $now + $window];
        }
    } else {
        $data = ['count' => 0, 'expires' => time() + $window];
    }

    if ($data['count'] >= $limit) {
        http_response_code(429);
        echo json_encode(['error' => 'Too many requests. Please try again later.']);
        exit;
    }

    $data['count']++;
    file_put_contents($file, json_encode($data));
}

$chatId = $_GET['chatId'] ?? null;
$userId = isAuthenticated();

if (!$chatId) {
    header("Location: ../../index.php");
    exit;
}

// Verify chat belongs to user
$chatSql = "SELECT userId1, userId2 FROM chats WHERE chatId = ?";
$stmt = $conn->prepare($chatSql);
$stmt->bind_param('i', $chatId);
$stmt->execute();
$chat = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$chat || ($chat['userId1'] != $userId && $chat['userId2'] != $userId)) {
    header("Location: ../../index.php");
    exit;
}

// Fetch messages
$messagesSql = "SELECT m.messageId, m.content, m.createdAt, u.first_name, u.second_name, u.avatar 
                FROM messages m 
                JOIN users u ON m.senderId = u.userId 
                WHERE m.chatId = ? ORDER BY m.createdAt ASC";
$stmt = $conn->prepare($messagesSql);
$stmt->bind_param('i', $chatId);
$stmt->execute();
$messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Handle sending message with sanitization and rate limiting
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    rateLimit($userId);
    $content = filter_input(INPUT_POST, 'content', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES);
    $content = htmlspecialchars(strip_tags($content)); // Additional sanitization
    if (empty($content) || strlen($content) > 500) { // Limit to 500 characters
        http_response_code(400);
        echo json_encode(['error' => 'Message must be between 1 and 500 characters.']);
        exit;
    }

    $insertSql = "INSERT INTO messages (chatId, senderId, content) VALUES (?, ?, ?)";
    $stmt = $conn->prepare($insertSql);
    $stmt->bind_param('iis', $chatId, $userId, $content);
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Message sent!', 'content' => $content]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to send message']);
    }
    $stmt->close();
    $conn->close();
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/chat.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>
    <main>
        <div class="container">
            <div class="chat-container">
                <h2>Chat</h2>
                <div class="messages-list" id="messagesList">
                    <?php foreach ($messages as $message): ?>
                        <div class="message <?php echo $message['senderId'] == $userId ? 'sent' : 'received'; ?>" data-message-id="<?php echo $message['messageId']; ?>">
                            <img src="<?php echo htmlspecialchars($message['avatar'] ?? '../img/default-image.jpg'); ?>" alt="Avatar" class="message-avatar">
                            <div class="message-content">
                                <strong><?php echo htmlspecialchars($message['first_name'] . ' ' . $message['second_name']); ?></strong>
                                <p><?php echo htmlspecialchars($message['content']); ?></p>
                                <span class="message-time"><?php echo date('h:i A', strtotime($message['createdAt'])); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <form method="post" class="chat-form" id="chatForm">
                    <textarea name="content" placeholder="Type a message..." required></textarea>
                    <button type="submit" class="send-btn"><i class="fa-solid fa-paper-plane"></i></button>
                </form>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../components/footer.php'; ?>
    <script src="../js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const messagesList = document.getElementById('messagesList');
            const chatForm = document.getElementById('chatForm');
            let lastMessageId = <?php echo json_encode(end($messages)['messageId'] ?? 0); ?>;

            // Polling function
            function pollMessages() {
                fetch(`?chatId=<?php echo $chatId; ?>`, {
                    headers: {
                        'Authorization': 'Bearer ' + <?php echo json_encode($_SESSION['jwt'] ?? ''); ?>
                    }
                })
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        console.error(data.error);
                        return;
                    }
                    const messages = data.messages || [];
                    messages.forEach(message => {
                        if (message.messageId > lastMessageId) {
                            const messageDiv = document.createElement('div');
                            messageDiv.className = `message ${message.senderId == <?php echo $userId; ?> ? 'sent' : 'received'}`;
                            messageDiv.dataset.messageId = message.messageId;
                            messageDiv.innerHTML = `
                                <img src="${message.avatar || '../img/default-image.jpg'}" alt="Avatar" class="message-avatar">
                                <div class="message-content">
                                    <strong>${message.first_name} ${message.second_name}</strong>
                                    <p>${message.content}</p>
                                    <span class="message-time">${new Date(message.createdAt).toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true })}</span>
                                </div>
                            `;
                            messagesList.appendChild(messageDiv);
                            lastMessageId = message.messageId;
                            messagesList.scrollTop = messagesList.scrollHeight; // Auto-scroll
                        }
                    });
                })
                .catch(error => console.error('Polling error:', error));
            }

            // Start polling every 5 seconds
            setInterval(pollMessages, 5000);

            // Handle form submission with AJAX
            chatForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                const content = chatForm.querySelector('textarea[name="content"]').value.trim();

                if (!content) return;

                const response = await fetch('?chatId=<?php echo $chatId; ?>', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Authorization': 'Bearer ' + <?php echo json_encode($_SESSION['jwt'] ?? ''); ?>
                    },
                    body: JSON.stringify({ content })
                });

                const data = await response.json();
                if (data.success) {
                    chatForm.querySelector('textarea').value = '';
                    // New message will be picked up by polling
                } else {
                    alert(data.error || 'Failed to send message');
                }
            });
        });
    </script>
</body>
</html>
<?php
// JSON endpoint for polling
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['chatId'])) {
    $messagesSql = "SELECT m.messageId, m.content, m.createdAt, u.first_name, u.second_name, u.avatar 
                    FROM messages m 
                    JOIN users u ON m.senderId = u.userId 
                    WHERE m.chatId = ? ORDER BY m.createdAt ASC";
    $stmt = $conn->prepare($messagesSql);
    $stmt->bind_param('i', $chatId);
    $stmt->execute();
    $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['messages' => $messages]);
    $stmt->close();
    $conn->close();
    exit;
}
$conn->close();
?>