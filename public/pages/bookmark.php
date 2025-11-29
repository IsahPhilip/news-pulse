<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

// Redirect if not logged in
if (!isset($_SESSION['user']['userId'])) {
    header('Location: ../../login.php');
    exit;
}

$userId = $_SESSION['user']['userId'];

// ---- Fetch Bookmarked Posts ---------------------------------------
$perPage = 12;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$sql = "
    SELECT 
        p.postId, p.title, p.content, p.image, p.createdAt, p.views, p.likes,
        c.name AS category,
        u.first_name, u.second_name, u.avatar AS authorAvatar,
        b.createdAt AS bookmarkDate
    FROM bookmarks b
    JOIN posts p ON b.postId = p.postId
    JOIN categories c ON p.categoryId = c.categoryId
    JOIN users u ON p.userId = u.userId
    WHERE b.userId = ? AND p.status = 'approved'
    ORDER BY b.createdAt DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);
$stmt->bind_param('iii', $userId, $perPage, $offset);
$stmt->execute();
$result = $stmt->get_result();
$bookmarks = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---- Count total bookmarks ----------------------------------------
$countStmt = $conn->prepare("
    SELECT COUNT(*) AS total 
    FROM bookmarks b 
    JOIN posts p ON b.postId = p.postId 
    WHERE b.userId = ? AND p.status = 'approved'
");
$countStmt->bind_param('i', $userId);
$countStmt->execute();
$totalBookmarks = $countStmt->get_result()->fetch_assoc()['total'];
$countStmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookmarks - NewsPulse</title>

    <!-- Core Styles -->
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/author.css">
    <link rel="stylesheet" href="../css/bookmark.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>

    <main class="author-page">
        <div class="container">
            <section class="content-area">
                <div class="section-header">
                    <h1><i class="fas fa-bookmark"></i> My Bookmarks</h1>
                    <p class="subtitle"><?php echo number_format($totalBookmarks); ?> saved post<?php echo $totalBookmarks !== 1 ? 's' : ''; ?></p>
                </div>

                <?php if (empty($bookmarks)): ?>
                    <div class="empty-state">
                        <i class="fas fa-bookmark empty-icon"></i>
                        <h3>No bookmarks yet</h3>
                        <p>Start saving your favorite stories to read later.</p>
                        <a href="../../index.php" class="btn-primary">Explore Stories</a>
                    </div>
                <?php else: ?>
                    <div class="posts-grid">
                        <?php foreach ($bookmarks as $item): ?>
                            <article class="post-card bookmark-card" data-post-id="<?php echo $item['postId']; ?>">
                                <a href="post.php?postId=<?php echo $item['postId']; ?>" class="post-link">
                                    <div class="post-image">
                                        <img src="<?php echo htmlspecialchars($item['image'] ?? '../img/default-image.jpg'); ?>"
                                             alt="<?php echo htmlspecialchars($item['title']); ?>">
                                        <span class="bookmark-badge" title="Bookmarked on <?php echo date('M j, Y', strtotime($item['bookmarkDate'])); ?>">
                                            <i class="fas fa-bookmark"></i>
                                        </span>
                                    </div>
                                    <div class="post-info">
                                        <div class="author-info-inline">
                                            <img src="<?php echo htmlspecialchars($item['authorAvatar'] ?? '../img/default-image.jpg'); ?>"
                                                 alt="<?php echo htmlspecialchars($item['first_name']); ?>" class="author-avatar">
                                            <span class="author-name">
                                                <?php echo htmlspecialchars($item['first_name'] . ' ' . $item['second_name']); ?>
                                            </span>
                                        </div>
                                        <span class="category"><?php echo htmlspecialchars($item['category']); ?></span>
                                        <h3><?php echo htmlspecialchars($item['title']); ?></h3>
                                        <div class="post-meta">
                                            <span><i class="fas fa-eye"></i> <?php echo number_format($item['views']); ?></span>
                                            <span><i class="fas fa-heart"></i> <?php echo number_format($item['likes']); ?></span>
                                            <time><?php echo date('M j, Y', strtotime($item['createdAt'])); ?></time>
                                        </div>
                                    </div>
                                </a>
                                <button class="remove-bookmark" 
                                        data-post-id="<?php echo $item['postId']; ?>" 
                                        title="Remove from bookmarks">
                                    <i class="fas fa-times"></i>
                                </button>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <!-- Pagination -->
                    <?php
                    $totalPages = ceil($totalBookmarks / $perPage);
                    if ($totalPages > 1):
                    ?>
                        <nav class="pagination">
                            <?php if ($page > 1): ?>
                                <a href="?page=<?php echo $page - 1; ?>" class="page-link">Previous</a>
                            <?php endif; ?>

                            <?php
                            $start = max(1, $page - 2);
                            $end   = min($totalPages, $page + 2);
                            for ($i = $start; $i <= $end; $i++):
                            ?>
                                <a href="?page=<?php echo $i; ?>"
                                   class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php endfor; ?>

                            <?php if ($page < $totalPages): ?>
                                <a href="?page=<?php echo $page + 1; ?>" class="page-link">Next</a>
                            <?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script src="../js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Remove bookmark
            document.querySelectorAll('.remove-bookmark').forEach(btn => {
                btn.addEventListener('click', async function (e) {
                    e.stopPropagation();
                    const postId = this.dataset.postId;
                    const card = this.closest('.bookmark-card');

                    if (!confirm('Remove this post from your bookmarks?')) return;

                    try {
                        const res = await fetch('../../api/bookmark.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ postId, action: 'remove' })
                        });
                        const data = await res.json();

                        if (data.success) {
                            card.style.transition = 'opacity 0.3s ease';
                            card.style.opacity = '0';
                            setTimeout(() => card.remove(), 300);

                            // Update counter
                            const counter = document.querySelector('.subtitle');
                            if (counter) {
                                const current = parseInt(counter.textContent.match(/\d+/)[0], 10);
                                counter.textContent = counter.textContent.replace(/\d+/, current - 1);
                            }
                        } else {
                            alert(data.error || 'Failed to remove bookmark.');
                        }
                    } catch (err) {
                        console.error(err);
                        alert('Network error. Please try again.');
                    }
                });
            });
        });
    </script>
</body>
</html>