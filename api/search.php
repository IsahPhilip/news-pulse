<?php
header('Content-Type: application/json');
include __DIR__ . '/../config/db_connect.php';
include __DIR__ . '/../config/config.php';

// JWT Validation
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

isAuthenticated();

$query = $_GET['query'] ?? '';
if (empty($query)) {
    echo json_encode(['error' => 'Search query is required']);
    exit;
}

// Sanitize query
$query = filter_input(INPUT_GET, 'query', FILTER_SANITIZE_STRING);
$query = htmlspecialchars(strip_tags($query));
$searchTerm = "%$query%";

// Search logic for posts, users, and comments
try {
    $results = [];

    // Search posts
    $postsSql = "SELECT postId, title, content, createdAt, image, userId 
                 FROM posts 
                 WHERE status = 'approved' 
                 AND (title LIKE ? OR content LIKE ?) 
                 LIMIT 5";
    $stmt = $conn->prepare($postsSql);
    $stmt->bind_param('ss', $searchTerm, $searchTerm);
    $stmt->execute();
    $postResults = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($postResults as $post) {
        $results[] = [
            'type' => 'post',
            'url' => "../pages/post.php?postId=" . $post['postId'],
            'title' => htmlspecialchars($post['title']),
            'snippet' => htmlspecialchars(substr($post['content'], 0, 100)) . (strlen($post['content']) > 100 ? '...' : ''),
            'date' => date('Y-m-d', strtotime($post['createdAt'])),
            'image' => $post['image'] ? "../" . htmlspecialchars($post['image']) : '../img/default-image.jpg',
            'author' => $post['userId'] // Can be linked to user table for name
        ];
    }

    // Search users
    $usersSql = "SELECT userId, first_name, second_name, email, avatar 
                 FROM users 
                 WHERE first_name LIKE ? OR second_name LIKE ? OR email LIKE ? 
                 LIMIT 5";
    $stmt = $conn->prepare($usersSql);
    $stmt->bind_param('sss', $searchTerm, $searchTerm, $searchTerm);
    $stmt->execute();
    $userResults = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($userResults as $user) {
        $results[] = [
            'type' => 'user',
            'url' => "../pages/author.php?userId=" . $user['userId'],
            'title' => htmlspecialchars($user['first_name'] . ' ' . $user['second_name']),
            'snippet' => htmlspecialchars($user['email']),
            'avatar' => $user['avatar'] ? "../" . htmlspecialchars($user['avatar']) : '../img/default-image.jpg'
        ];
    }

    // Search comments
    $commentsSql = "SELECT c.commentId, c.content, c.createdAt, p.title AS postTitle, u.first_name, u.second_name 
                    FROM comments c 
                    JOIN posts p ON c.postId = p.postId 
                    JOIN users u ON c.userId = u.userId 
                    WHERE c.content LIKE ? AND p.status = 'approved' 
                    LIMIT 5";
    $stmt = $conn->prepare($commentsSql);
    $stmt->bind_param('s', $searchTerm);
    $stmt->execute();
    $commentResults = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($commentResults as $comment) {
        $results[] = [
            'type' => 'comment',
            'url' => "../pages/post.php?postId=" . $comment['postId'] . '#comment-' . $comment['commentId'],
            'title' => 'Comment on ' . htmlspecialchars($comment['postTitle']),
            'snippet' => htmlspecialchars(substr($comment['content'], 0, 100)) . (strlen($comment['content']) > 100 ? '...' : ''),
            'date' => date('Y-m-d', strtotime($comment['createdAt'])),
            'author' => htmlspecialchars($comment['first_name'] . ' ' . $comment['second_name'])
        ];
    }

    echo json_encode(['results' => $results]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Search failed: ' . $e->getMessage()]);
}

$conn->close();
?>

<?php
// Polling endpoint for live updates
if (isset($_GET['poll']) && isset($_GET['lastUpdate'])) {
    $lastUpdate = (int)$_GET['lastUpdate'];
    $results = [];

    // Check for new posts
    $postsSql = "SELECT postId, title, content, createdAt, image, userId 
                 FROM posts 
                 WHERE status = 'approved' 
                 AND createdAt > FROM_UNIXTIME(?) 
                 AND (title LIKE ? OR content LIKE ?) 
                 LIMIT 5";
    $stmt = $conn->prepare($postsSql);
    $stmt->bind_param('iss', $lastUpdate, $searchTerm, $searchTerm);
    $stmt->execute();
    $postResults = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($postResults as $post) {
        $results[] = [
            'type' => 'post',
            'url' => "../pages/post.php?postId=" . $post['postId'],
            'title' => htmlspecialchars($post['title']),
            'snippet' => htmlspecialchars(substr($post['content'], 0, 100)) . (strlen($post['content']) > 100 ? '...' : ''),
            'date' => date('Y-m-d', strtotime($post['createdAt'])),
            'image' => $post['image'] ? "../" . htmlspecialchars($post['image']) : '../img/default-image.jpg',
            'author' => $post['userId']
        ];
    }

    // Check for new comments
    $commentsSql = "SELECT c.commentId, c.content, c.createdAt, p.title AS postTitle, u.first_name, u.second_name 
                    FROM comments c 
                    JOIN posts p ON c.postId = p.postId 
                    JOIN users u ON c.userId = u.userId 
                    WHERE c.createdAt > FROM_UNIXTIME(?) 
                    AND c.content LIKE ? AND p.status = 'approved' 
                    LIMIT 5";
    $stmt = $conn->prepare($commentsSql);
    $stmt->bind_param('is', $lastUpdate, $searchTerm);
    $stmt->execute();
    $commentResults = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($commentResults as $comment) {
        $results[] = [
            'type' => 'comment',
            'url' => "../pages/post.php?postId=" . $comment['postId'] . '#comment-' . $comment['commentId'],
            'title' => 'Comment on ' . htmlspecialchars($comment['postTitle']),
            'snippet' => htmlspecialchars(substr($comment['content'], 0, 100)) . (strlen($comment['content']) > 100 ? '...' : ''),
            'date' => date('Y-m-d', strtotime($comment['createdAt'])),
            'author' => htmlspecialchars($comment['first_name'] . ' ' . $comment['second_name'])
        ];
    }

    echo json_encode(['results' => $results, 'lastUpdate' => time()]);
    exit;
}
?>