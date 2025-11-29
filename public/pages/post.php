<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

// Validate and sanitize postId
$postId = filter_input(INPUT_GET, 'postId', FILTER_VALIDATE_INT);
if (!$postId || $postId <= 0) {
    header("Location: ../../index.php?message=" . urlencode("Invalid post ID."));
    exit;
}

$userId = isset($_SESSION['user']['userId']) ? (int) $_SESSION['user']['userId'] : null;

// Fetch post details with author details
$sql = "SELECT p.postId, p.title, p.content, p.createdAt, p.image, p.views, p.likes, p.userId AS authorId,
               u.first_name, u.second_name, u.avatar, u.followers, u.about,
               c.name AS category, CEIL(CHAR_LENGTH(p.content) / 5 / 200) AS readTime
        FROM posts p 
        JOIN users u ON p.userId = u.userId 
        JOIN categories c ON p.categoryId = c.categoryId 
        WHERE p.postId = ? AND p.status = 'approved'";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $postId);
$stmt->execute();
$result = $stmt->get_result();
$post = $result->fetch_assoc();
$stmt->close();

if (!$post) {
    header("Location: ../../index.php?message=" . urlencode("Post not found or not approved."));
    exit;
}

// normalize image/avatar paths (ensure leading slash)
function normPath($p) {
    if (!$p) return '/public/img/default-image.jpg';
    return (strpos($p, '/') === 0 || preg_match('#^https?://#', $p)) ? $p : '/' . ltrim($p, '/');
}

$post['image'] = normPath($post['image'] ?? '');
$post['avatar'] = normPath($post['avatar'] ?? '/public/img/default-image.jpg');

// Increment views
$views = (int)$post['views'] + 1;
$updateViewsStmt = $conn->prepare("UPDATE posts SET views = ? WHERE postId = ?");
$updateViewsStmt->bind_param('ii', $views, $postId);
$updateViewsStmt->execute();
$updateViewsStmt->close();
$post['views'] = $views;

// Check if user has liked the post
$isLiked = false;
if ($userId) {
    $likeSql = "SELECT COUNT(*) AS liked FROM likes WHERE userId = ? AND postId = ?";
    $stmt = $conn->prepare($likeSql);
    $stmt->bind_param('ii', $userId, $postId);
    $stmt->execute();
    $isLiked = (int)$stmt->get_result()->fetch_assoc()['liked'] > 0;
    $stmt->close();

    // bookmark status
    $bmSql = "SELECT COUNT(*) AS bookmarked FROM bookmarks WHERE userId = ? AND postId = ?";
    $stmt = $conn->prepare($bmSql);
    $stmt->bind_param('ii', $userId, $postId);
    $stmt->execute();
    $isBookmarked = (int)$stmt->get_result()->fetch_assoc()['bookmarked'] > 0;
    $stmt->close();
} else {
    $isBookmarked = false;
}

// Check if user follows the author
$isFollowing = false;
if ($userId && $post['authorId'] != $userId) {
    $followSql = "SELECT COUNT(*) AS following FROM follows WHERE followerId = ? AND followedId = ?";
    $stmt = $conn->prepare($followSql);
    $stmt->bind_param('ii', $userId, $post['authorId']);
    $stmt->execute();
    $isFollowing = (int)$stmt->get_result()->fetch_assoc()['following'] > 0;
    $stmt->close();
}

// Pagination for comments
$perPage = 5;
$page = max(1, filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?? 1);
$offset = ($page - 1) * $perPage;

$commentsSql = "SELECT c.commentId, c.content, c.createdAt, u.first_name, u.second_name, u.avatar, u.userId
                FROM comments c 
                JOIN users u ON c.userId = u.userId 
                WHERE c.postId = ? ORDER BY c.createdAt DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($commentsSql);
$stmt->bind_param('iii', $postId, $perPage, $offset);
$stmt->execute();
$comments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Total comments for pagination
$totalCommentsSql = "SELECT COUNT(*) AS total FROM comments WHERE postId = ?";
$stmt = $conn->prepare($totalCommentsSql);
$stmt->bind_param('i', $postId);
$stmt->execute();
$totalComments = (int)$stmt->get_result()->fetch_assoc()['total'];
$totalPages = (int)ceil($totalComments / $perPage);
$stmt->close();

// Fetch more articles
$moreArticlesSql = "SELECT p.postId, p.title, p.createdAt, p.image, c.name AS category, p.content
                   FROM posts p 
                   JOIN categories c ON p.categoryId = c.categoryId 
                   WHERE p.postId != ? AND p.status = 'approved' 
                   ORDER BY p.createdAt DESC LIMIT 4";
$stmt = $conn->prepare($moreArticlesSql);
$stmt->bind_param('i', $postId);
$stmt->execute();
$moreArticles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($post['title'] ?? 'Story'); ?> - NewsPulse</title>
    <meta name="description" content="<?php echo htmlspecialchars(substr(strip_tags($post['content']), 0, 160)) . '...'; ?>">
    <meta property="og:title" content="<?php echo htmlspecialchars($post['title']); ?> - NewsPulse">
    <meta property="og:description" content="<?php echo htmlspecialchars(substr(strip_tags($post['content']), 0, 160)) . '...'; ?>">
    <meta property="og:image" content="<?php echo htmlspecialchars($post['image']); ?>">
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/post.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>

    <main class="story-page">
        <article class="story-detail">
            <header class="story-header">
                <div class="meta-row">
                    <span class="category"><?php echo htmlspecialchars($post['category'] ?? 'Uncategorized'); ?></span>
                    <span class="dot">•</span>
                    <span><?php echo date('F d, Y', strtotime($post['createdAt'])); ?></span>
                    <span class="dot">•</span>
                    <span class="read-time"><?php echo (int)$post['readTime']; ?> min read</span>
                    <span class="dot">•</span>
                    <span class="views"><?php echo number_format($post['views']); ?> views</span>
                </div>

                <h1 class="story-title"><?php echo htmlspecialchars($post['title']); ?></h1>

                <div class="story-info">
                    <div class="author">
                        <div class="author-img">
                            <img src="<?php echo htmlspecialchars($post['avatar']); ?>" alt="Author image">
                        </div>
                        <div class="author-meta">
                            <a class="author-link" href="../pages/author.php?userId=<?php echo $post['authorId']; ?>">
                                <?php echo htmlspecialchars($post['first_name'] . ' ' . $post['second_name']); ?>
                            </a>
                            <div class="author-sub">
                                <small><?php echo number_format((int)$post['followers']); ?> followers</small>
                            </div>
                        </div>
                    </div>

                    <div class="story-action">
                        <button class="btn-like <?php echo $isLiked ? 'active' : ''; ?>" aria-pressed="<?php echo $isLiked ? 'true' : 'false'; ?>" data-action="like" data-post-id="<?php echo $postId; ?>">
                            <i class="fas fa-heart"></i>
                            <span class="count"><?php echo number_format($post['likes']); ?></span>
                        </button>

                        <?php if ($userId && $userId != $post['authorId']): ?>
                            <button class="btn-follow <?php echo $isFollowing ? 'following' : ''; ?>" data-action="follow" data-author-id="<?php echo $post['authorId']; ?>">
                                <?php echo $isFollowing ? 'Following' : 'Follow'; ?>
                            </button>
                        <?php endif; ?>

                        <button class="btn-bookmark <?php echo $isBookmarked ? 'bookmarked' : ''; ?>" data-action="bookmark" data-post-id="<?php echo $postId; ?>" title="Save for later">
                            <i class="fas fa-bookmark"></i>
                        </button>

                        <button class="btn-share" data-action="share" data-post-id="<?php echo $postId; ?>" title="Share">
                            <i class="fas fa-share"></i>
                        </button>
                    </div>
                </div>
            </header>

            <div class="story-body">
                <figure class="story-image">
                    <img src="<?php echo htmlspecialchars($post['image']); ?>" alt="Story image">
                </figure>

                <div class="story-content">
                    <?php
                        echo $post['content'];
                    ?>
                </div>
            </div>

            <footer class="story-footer">
                <div class="footer-author">
                    <div class="footer-author-image">
                        <img src="<?php echo htmlspecialchars($post['avatar']); ?>" alt="Footer author image">
                    </div>
                    <div class="footer-author-info">
                        <strong>Written by <a class="author-link-inline" href="../pages/author.php?userId=<?php echo $post['authorId']; ?>"><?php echo htmlspecialchars($post['first_name'] . ' ' . $post['second_name']); ?></a></strong>
                        <small><?php echo number_format((int)$post['followers']); ?> followers</small>
                        <p class="about"><?php echo htmlspecialchars($post['about'] ?? ''); ?></p>
                    </div>
                    <?php if ($userId && $userId != $post['authorId']): ?>
                        <div class="footer-actions">
                            <button class="btn-follow <?php echo $isFollowing ? 'following' : ''; ?>" data-action="follow" data-author-id="<?php echo $post['authorId']; ?>">
                                <?php echo $isFollowing ? 'Following' : 'Follow'; ?>
                            </button>
                            <button class="btn-chat" data-action="chat" data-author-id="<?php echo $post['authorId']; ?>"><i class="fas fa-comment"></i></button>
                        </div>
                    <?php endif; ?>
                </div>
            </footer>

            <section class="comment-section">
                <h3>Comments (<?php echo $totalComments; ?>)</h3>

                <?php if ($userId): ?>
                    <form class="comment-form" data-post-id="<?php echo $postId; ?>">
                        <textarea name="content" placeholder="Write a comment..." required></textarea>
                        <div class="comment-actions-row">
                            <button type="submit" class="submit-comment">Post Comment</button>
                        </div>
                    </form>
                <?php else: ?>
                    <p class="not-available">Please <a href="../../login.php">log in</a> to comment.</p>
                <?php endif; ?>

                <div class="comments-list">
                    <?php foreach ($comments as $comment): ?>
                        <div class="comment" data-comment-id="<?php echo $comment['commentId']; ?>">
                            <div class="comment-author">
                                <img src="<?php echo htmlspecialchars(normPath($comment['avatar'] ?? '')); ?>" alt="Comment author">
                                <div class="comment-meta">
                                    <strong><?php echo htmlspecialchars($comment['first_name'] . ' ' . $comment['second_name']); ?></strong>
                                    <small><?php echo date('F d, Y H:i', strtotime($comment['createdAt'])); ?></small>
                                </div>
                            </div>
                            <p><?php echo htmlspecialchars($comment['content'], ENT_QUOTES, 'UTF-8'); ?></p>
                            <?php
                                $isOwnComment = $userId && ($comment['userId'] == $userId);
                                if ($isOwnComment): ?>
                                <div class="comment-controls">
                                    <button class="edit-comment" data-comment-id="<?php echo $comment['commentId']; ?>">Edit</button>
                                    <button class="delete-comment" data-comment-id="<?php echo $comment['commentId']; ?>">Delete</button>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <a href="?postId=<?php echo $postId; ?>&page=<?php echo $i; ?>" class="<?php echo $page === $i ? 'active' : ''; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </section>
        </article>

        <aside class="more-articles-container">
            <h2>More Articles</h2>
            <div class="more-articles">
                <?php foreach ($moreArticles as $article): 
                    $img = normPath($article['image'] ?? '');
                ?>
                    <a href="../pages/post.php?postId=<?php echo (int)$article['postId']; ?>" class="more-article">
                        <div class="more-article-image">
                            <img src="<?php echo htmlspecialchars($img); ?>" alt="">
                        </div>
                        <div class="more-article-meta">
                            <span><?php echo date('M d, Y', strtotime($article['createdAt'])); ?></span>
                            <strong><?php echo htmlspecialchars($article['category']); ?></strong>
                        </div>
                        <div class="more-article-info">
                            <h4><?php echo htmlspecialchars($article['title']); ?></h4>
                            <p><?php echo htmlspecialchars(substr(strip_tags($article['content'] ?? ''), 0, 80)) . '...'; ?></p>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </aside>
    </main>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const apiUrl = '../../api/post_actions.php';
        const userId = <?php echo $userId ? $userId : 'null'; ?>;
        const buttons = document.querySelectorAll('[data-action]');
        const commentForm = document.querySelector('.comment-form');
        const commentsList = document.querySelector('.comments-list');

        function fmt(num) {
            return new Intl.NumberFormat().format(num || 0);
        }

        buttons.forEach(btn => btn.addEventListener('click', async function(e) {
            e.preventDefault();
            const action = this.dataset.action;
            if (!userId && action !== 'share') {
                alert('Please log in to perform this action.');
                return;
            }

            const payload = { action };
            if (this.dataset.postId) payload.postId = parseInt(this.dataset.postId);
            if (this.dataset.authorId) payload.authorId = parseInt(this.dataset.authorId);

            if (action === 'share') {
                if (navigator.share) {
                    navigator.share({ title: document.title, url: window.location.href }).catch(()=>{});
                    return;
                } else {
                    prompt('Copy URL', window.location.href);
                    return;
                }
            }

            try {
                const res = await fetch(apiUrl, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    credentials: 'same-origin',
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (!res.ok) throw data;

                if (action === 'like') {
                    const countEl = this.querySelector('.count');
                    countEl.textContent = fmt(data.likes);
                    this.classList.toggle('active', data.isLiked);
                    this.setAttribute('aria-pressed', data.isLiked ? 'true' : 'false');
                } else if (action === 'bookmark') {
                    this.classList.toggle('bookmarked', data.bookmarked);
                    alert(data.message);
                } else if (action === 'follow') {
                    const followButtons = document.querySelectorAll(`[data-action="follow"][data-author-id="${payload.authorId}"]`);
                    followButtons.forEach(b => {
                        b.classList.toggle('following', data.isFollowing);
                        b.textContent = data.isFollowing ? 'Following' : 'Follow';
                    });
                } else if (action === 'chat') {
                    alert(data.message || 'Chat action not implemented.');
                } else if (action === 'more') {
                    alert('More options');
                }
            } catch (err) {
                console.error(err);
                alert(err.message || 'Action failed.');
            }
        }));

        if (commentForm) {
            commentForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                const textarea = this.querySelector('textarea[name="content"]');
                const content = textarea.value.trim();
                if (!content) { alert('Comment content is required.'); return; }

                try {
                    const res = await fetch(apiUrl, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        credentials: 'same-origin',
                        body: JSON.stringify({ action: 'comment_create', postId: <?php echo $postId; ?>, content })
                    });
                    const data = await res.json();
                    if (!res.ok) throw data;

                    const div = document.createElement('div');
                    div.className = 'comment';
                    div.dataset.commentId = data.commentId;
                    div.innerHTML = `
                        <div class="comment-author">
                            <img src="${data.authorAvatar}" alt="">
                            <div class="comment-meta"><strong>${data.authorName}</strong><small>${new Date(data.createdAt).toLocaleString()}</small></div>
                        </div>
                        <p>${(new DOMParser).parseFromString('<div>'+content+'</div>','text/html').body.textContent}</p>
                        <div class="comment-controls">
                            <button class="edit-comment" data-comment-id="${data.commentId}">Edit</button>
                            <button class="delete-comment" data-comment-id="${data.commentId}">Delete</button>
                        </div>
                    `;
                    commentsList.prepend(div);
                    textarea.value = '';
                } catch (err) {
                    console.error(err);
                    alert(err.message || 'Failed to post comment.');
                }
            });

            // delegated edit/delete
            commentsList.addEventListener('click', async function(e) {
                const editBtn = e.target.closest('.edit-comment');
                const deleteBtn = e.target.closest('.delete-comment');

                if (editBtn) {
                    const commentId = parseInt(editBtn.dataset.commentId);
                    const commentDiv = editBtn.closest('.comment');
                    const textP = commentDiv.querySelector('p');
                    const current = textP.textContent;
                    const newText = prompt('Edit your comment', current);
                    if (!newText || newText.trim() === current) return;
                    try {
                        const res = await fetch(apiUrl, {
                            method: 'POST',
                            headers: {'Content-Type': 'application/json'},
                            credentials: 'same-origin',
                            body: JSON.stringify({ action: 'comment_edit', commentId, content: newText })
                        });
                        const data = await res.json();
                        if (!res.ok) throw data;
                        textP.textContent = newText;
                    } catch (err) {
                        console.error(err);
                        alert(err.message || 'Failed to edit comment.');
                    }
                }

                if (deleteBtn) {
                    if (!confirm('Delete this comment?')) return;
                    const commentId = parseInt(deleteBtn.dataset.commentId);
                    try {
                        const res = await fetch(apiUrl, {
                            method: 'POST',
                            headers: {'Content-Type': 'application/json'},
                            credentials: 'same-origin',
                            body: JSON.stringify({ action: 'comment_delete', commentId })
                        });
                        const data = await res.json();
                        if (!res.ok) throw data;
                        const commentDiv = deleteBtn.closest('.comment');
                        commentDiv.remove();
                    } catch (err) {
                        console.error(err);
                        alert(err.message || 'Failed to delete comment.');
                    }
                }
            });
        }
    });
    </script>
</body>
</html>
<?php $conn->close(); ?>