<?php
header('Content-Type: application/json; charset=utf-8');
include __DIR__ . '/../config/db_connect.php';
session_start();

$raw = file_get_contents('php://input');
$data = json_decode($raw, true) ?: [];

$userId = isset($_SESSION['user']['userId']) ? (int) $_SESSION['user']['userId'] : null;
$action = $data['action'] ?? null;

if (!$action) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing action']);
    exit;
}

try {
    if (in_array($action, ['like','unlike','bookmark','unbookmark'])) {
        if (!$userId) throw new Exception('Authentication required', 401);
        $postId = (int)($data['postId'] ?? 0);
        if (!$postId) throw new Exception('Invalid post id', 400);

        if ($action === 'like' || $action === 'unlike') {
            // toggle like
            if ($action === 'like') {
                $stmt = $conn->prepare("INSERT IGNORE INTO likes (userId, postId, createdAt) VALUES (?, ?, NOW())");
                $stmt->bind_param('ii', $userId, $postId);
                $stmt->execute();
                $stmt->close();
            } else {
                $stmt = $conn->prepare("DELETE FROM likes WHERE userId = ? AND postId = ?");
                $stmt->bind_param('ii', $userId, $postId);
                $stmt->execute();
                $stmt->close();
            }
            // update likes count
            $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM likes WHERE postId = ?");
            $stmt->bind_param('i', $postId);
            $stmt->execute();
            $likes = (int)$stmt->get_result()->fetch_assoc()['total'];
            $stmt->close();
            $stmt = $conn->prepare("UPDATE posts SET likes = ? WHERE postId = ?");
            $stmt->bind_param('ii', $likes, $postId);
            $stmt->execute();
            $stmt->close();

            $isLiked = ($action === 'like');
            echo json_encode(['ok' => true, 'likes' => $likes, 'isLiked' => $isLiked]);
            exit;
        }

        if ($action === 'bookmark' || $action === 'unbookmark') {
            if ($action === 'bookmark') {
                $stmt = $conn->prepare("INSERT IGNORE INTO bookmarks (userId, postId, createdAt) VALUES (?, ?, NOW())");
                $stmt->bind_param('ii', $userId, $postId);
                $stmt->execute();
                $stmt->close();
                $bookmarked = true;
            } else {
                $stmt = $conn->prepare("DELETE FROM bookmarks WHERE userId = ? AND postId = ?");
                $stmt->bind_param('ii', $userId, $postId);
                $stmt->execute();
                $stmt->close();
                $bookmarked = false;
            }
            echo json_encode(['ok' => true, 'bookmarked' => $bookmarked, 'message' => $bookmarked ? 'Saved to bookmarks' : 'Removed from bookmarks']);
            exit;
        }
    }

    if ($action === 'follow' || $action === 'unfollow') {
        if (!$userId) throw new Exception('Authentication required', 401);
        $authorId = (int)($data['authorId'] ?? 0);
        if (!$authorId || $authorId === $userId) throw new Exception('Invalid author', 400);

        if ($action === 'follow') {
            $stmt = $conn->prepare("INSERT IGNORE INTO follows (followerId, followedId, createdAt) VALUES (?, ?, NOW())");
            $stmt->bind_param('ii', $userId, $authorId);
            $stmt->execute();
            $stmt->close();
            $isFollowing = true;
        } else {
            $stmt = $conn->prepare("DELETE FROM follows WHERE followerId = ? AND followedId = ?");
            $stmt->bind_param('ii', $userId, $authorId);
            $stmt->execute();
            $stmt->close();
            $isFollowing = false;
        }

        // return updated follower count
        $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM follows WHERE followedId = ?");
        $stmt->bind_param('i', $authorId);
        $stmt->execute();
        $followers = (int)$stmt->get_result()->fetch_assoc()['cnt'];
        $stmt->close();

        echo json_encode(['ok' => true, 'isFollowing' => $isFollowing, 'followers' => $followers, 'message' => $isFollowing ? 'Now following' : 'Unfollowed']);
        exit;
    }

    // Comments
    if ($action === 'comment_create') {
        if (!$userId) throw new Exception('Authentication required', 401);
        $postId = (int)($data['postId'] ?? 0);
        $content = trim($data['content'] ?? '');
        if (!$postId || $content === '') throw new Exception('Invalid input', 400);

        $stmt = $conn->prepare("INSERT INTO comments (postId, userId, content, createdAt) VALUES (?, ?, ?, NOW())");
        $stmt->bind_param('iis', $postId, $userId, $content);
        if (!$stmt->execute()) throw new Exception('Failed to save comment', 500);
        $commentId = $stmt->insert_id;
        $stmt->close();

        $stmt = $conn->prepare("SELECT first_name, second_name, avatar FROM users WHERE userId = ?");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $u = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        echo json_encode([
            'ok' => true,
            'commentId' => (int)$commentId,
            'authorName' => trim($u['first_name'].' '.$u['second_name']),
            'authorAvatar' => (strpos($u['avatar'] ?? '', '/') === 0) ? $u['avatar'] : '/'.ltrim($u['avatar'] ?? '/public/img/default-image.jpg','/'),
            'createdAt' => date('c')
        ]);
        exit;
    }

    if ($action === 'comment_edit' || $action === 'comment_delete') {
        if (!$userId) throw new Exception('Authentication required', 401);
        $commentId = (int)($data['commentId'] ?? 0);
        if (!$commentId) throw new Exception('Invalid comment id', 400);

        if ($action === 'comment_edit') {
            $content = trim($data['content'] ?? '');
            if ($content === '') throw new Exception('Empty content', 400);
            $stmt = $conn->prepare("UPDATE comments SET content = ? WHERE commentId = ? AND userId = ?");
            $stmt->bind_param('sii', $content, $commentId, $userId);
            $stmt->execute();
            $changed = $stmt->affected_rows > 0;
            $stmt->close();
            if (!$changed) throw new Exception('Not allowed or no changes', 403);
            echo json_encode(['ok' => true, 'commentId' => $commentId]);
            exit;
        } else {
            $stmt = $conn->prepare("DELETE FROM comments WHERE commentId = ? AND userId = ?");
            $stmt->bind_param('ii', $commentId, $userId);
            $stmt->execute();
            $deleted = $stmt->affected_rows > 0;
            $stmt->close();
            if (!$deleted) throw new Exception('Not allowed or not found', 403);
            echo json_encode(['ok' => true, 'commentId' => $commentId]);
            exit;
        }
    }

    // default
    http_response_code(400);
    echo json_encode(['error' => 'Unknown action']);
} catch (Exception $e) {
    $code = $e->getCode() >= 400 ? $e->getCode() : 500;
    http_response_code($code);
    echo json_encode(['error' => $e->getMessage()]);
}
?>