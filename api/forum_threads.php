<?php
include __DIR__ . '/../config/db_connect.php';
session_start();
header('Content-Type: application/json');

$offset = (int)($_GET['offset'] ?? 0);
$limit = 10;
$search = $_GET['search'] ?? '';

$searchClause = '';
$params = [];
$types = '';

if ($search) {
    $searchClause = " AND MATCH(t.title, t.content) AGAINST(? IN BOOLEAN MODE)";
    $params[] = $search;
    $types .= 's';
}

$sql = "SELECT t.threadId, t.title, t.content, t.createdAt, t.upvotes,
               u.first_name, u.second_name, u.avatar, u.userId AS authorId,
               (SELECT COUNT(*) FROM thread_votes v WHERE v.threadId = t.threadId AND v.userId = ?) AS userVoted
        FROM threads t 
        JOIN users u ON t.userId = u.userId 
        WHERE 1=1" . $searchClause . "
        ORDER BY t.createdAt DESC LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);

// build full types string (existing $types plus three integers for userId, limit, offset)
$bindTypes = $types . 'iii';

// build values in the correct placeholder order: search params (if any), userId, limit, offset
$bindValues = [];
foreach ($params as $p) {
    $bindValues[] = $p;
}
$bindValues[] = $_SESSION['user']['userId'] ?? 0;
$bindValues[] = $limit;
$bindValues[] = $offset;

// merge types and values into one array for bind_param and make references
$bindParams = array_merge([$bindTypes], $bindValues);
$refs = [];
foreach ($bindParams as $key => $value) {
    $refs[$key] = &$bindParams[$key];
}

// call bind_param with references
call_user_func_array([$stmt, 'bind_param'], $refs);

$stmt->execute();
$result = $stmt->get_result();
$threads = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$conn->close();

echo json_encode(['threads' => $threads]);
?>