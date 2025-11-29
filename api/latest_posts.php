<?php
session_start();
include __DIR__ . '/../config/db_connect.php';

header('Content-Type: application/json');

$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
$limit = 2; // Match the initial limit in index.php
$categoryId = isset($_GET['categoryId']) ? (int)$_GET['categoryId'] : null;
$excludeIds = isset($_GET['excludeIds']) ? json_decode($_GET['excludeIds'], true) : [];

if (!is_array($excludeIds)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid excludeIds']);
    exit;
}

$placeholders = !empty($excludeIds) ? implode(',', array_fill(0, count($excludeIds), '?')) : '0';
$sql = "SELECT p.postId, p.title, p.content, p.createdAt, p.image, p.views, u.userId AS authorId, 
               u.first_name, u.second_name, u.avatar, c.name AS category, 
               CEIL(CHAR_LENGTH(p.content) / 5 / 200) AS readTime,
               (SELECT COUNT(*) FROM bookmarks b WHERE b.postId = p.postId AND b.userId = ?) AS isBookmarked
        FROM posts p 
        JOIN users u ON p.userId = u.userId 
        JOIN categories c ON p.categoryId = c.categoryId 
        WHERE p.status = 'approved' AND p.postId NOT IN ($placeholders) 
        AND p.createdAt > DATE_SUB(NOW(), INTERVAL 7 DAY)" . 
        ($categoryId ? " AND p.categoryId = ?" : "") . 
        " ORDER BY p.createdAt DESC LIMIT ?";

$stmt = $conn->prepare($sql);
$types = 'i' . str_repeat('i', count($excludeIds)) . ($categoryId ? 'i' : '') . 'i';
$params = array_merge([$_SESSION['user']['userId'] ?? 0], $excludeIds, $categoryId ? [$categoryId] : [], [$limit]);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$posts = [];
while ($row = $result->fetch_assoc()) {
    $posts[] = $row;
}
$stmt->close();
$conn->close();

echo json_encode(['posts' => $posts, 'lastUpdate' => time()]);
?>