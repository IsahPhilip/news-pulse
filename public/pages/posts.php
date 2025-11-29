<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

$userId = $_GET['userId'] ?? null;
if (!$userId || !is_numeric($userId)) {
    header('Location: ../../index.php');
    exit;
}

// ---- Fetch author -------------------------------------------------
$sql = "SELECT userId, first_name, second_name, avatar, about, location, followers
        FROM users WHERE userId = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$author = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$author) {
    header('Location: ../../index.php');
    exit;
}

// ---- Count total approved posts -----------------------------------
$cntStmt = $conn->prepare("SELECT COUNT(*) AS total
                           FROM posts WHERE userId = ? AND status = 'approved'");
$cntStmt->bind_param('i', $userId);
$cntStmt->execute();
$totalPosts = $cntStmt->get_result()->fetch_assoc()['total'];
$cntStmt->close();

// ---- Pagination ---------------------------------------------------
$perPage = 12;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

// ---- Fetch posts --------------------------------------------------
$postsSql = "SELECT p.postId, p.title, p.content, p.image, p.createdAt,
                    p.views, p.likes, c.name AS category
             FROM posts p
             JOIN categories c ON p.categoryId = c.categoryId
             WHERE p.userId = ? AND p.status = 'approved'
             ORDER BY p.createdAt DESC
             LIMIT ? OFFSET ?";
$stmt = $conn->prepare($postsSql);
$stmt->bind_param('iii', $userId, $perPage, $offset);
$stmt->execute();
$postsResult = $stmt->get_result();
$posts = $postsResult->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars("{$author['first_name']} {$author['second_name']} – All Posts"); ?> - NewsPulse</title>

    <!-- Core styles -->
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/author.css"> <!-- reuse author.css -->
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>

    <main class="author-page">
        <div class="container">
            <!-- Author mini-card (same as author.php) -->
            <aside class="author-card">
                <div class="author-header">
                    <div class="cover-photo">
                        <img src="<?php echo htmlspecialchars($author['avatar'] ?? '../img/default-cover.jpg'); ?>" alt="Cover">
                    </div>
                    <div class="profile-photo">
                        <img src="<?php echo htmlspecialchars($author['avatar'] ?? '../img/default-image.jpg'); ?>" alt="Avatar">
                    </div>
                </div>

                <div class="author-info">
                    <h1><?php echo htmlspecialchars("{$author['first_name']} {$author['second_name']}"); ?></h1>

                    <?php if ($author['location']): ?>
                        <div class="location">
                            <i class="fas fa-map-marker-alt"></i>
                            <span><?php echo htmlspecialchars($author['location']); ?></span>
                        </div>
                    <?php endif; ?>

                    <p class="bio"><?php echo htmlspecialchars($author['about'] ?? 'No bio yet.'); ?></p>

                    <div class="stats">
                        <div class="stat">
                            <span class="value"><?php echo number_format($author['followers']); ?></span>
                            <span class="label">Followers</span>
                        </div>
                        <div class="stat">
                            <span class="value"><?php echo number_format($totalPosts); ?></span>
                            <span class="label">Posts</span>
                        </div>
                    </div>

                    <?php if (isset($_SESSION['user']) && $_SESSION['user']['userId'] != $userId): ?>
                        <?php
                        // Quick follow-check for the mini-card
                        $isFollowing = false;
                        if (isset($_SESSION['user']['userId'])) {
                            $chk = $conn->prepare("SELECT 1 FROM follows WHERE followerId = ? AND followedId = ?");
                            $chk->bind_param('ii', $_SESSION['user']['userId'], $userId);
                            $chk->execute();
                            $isFollowing = $chk->get_result()->num_rows > 0;
                            $chk->close();
                        }
                        ?>
                        <div class="actions">
                            <button class="btn-follow <?php echo $isFollowing ? 'following' : ''; ?>"
                                    data-author-id="<?php echo $userId; ?>">
                                <i class="fas <?php echo $isFollowing ? 'fa-user-check' : 'fa-user-plus'; ?>"></i>
                                <span><?php echo $isFollowing ? 'Following' : 'Follow'; ?></span>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </aside>

            <!-- Posts list -->
            <section class="content-area">
                <div class="section-header">
                    <h2>All Posts (<?php echo number_format($totalPosts); ?>)</h2>
                </div>

                <?php if (empty($posts)): ?>
                    <p class="not-available">This author has no published posts yet.</p>
                <?php else: ?>
                    <div class="posts-grid">
                        <?php foreach ($posts as $post): ?>
                            <a href="post.php?postId=<?php echo $post['postId']; ?>" class="post-card">
                                <div class="post-image">
                                    <img src="<?php echo htmlspecialchars($post['image'] ?? '../img/default-image.jpg'); ?>"
                                         alt="<?php echo htmlspecialchars($post['title']); ?>">
                                </div>
                                <div class="post-info">
                                    <span class="category"><?php echo htmlspecialchars($post['category']); ?></span>
                                    <h3><?php echo htmlspecialchars($post['title']); ?></h3>
                                    <div class="post-meta">
                                        <span><i class="fas fa-eye"></i> <?php echo number_format($post['views']); ?></span>
                                        <span><i class="fas fa-heart"></i> <?php echo number_format($post['likes']); ?></span>
                                        <time><?php echo date('M j, Y', strtotime($post['createdAt'])); ?></time>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <!-- Pagination -->
                    <?php
                    $totalPages = ceil($totalPosts / $perPage);
                    if ($totalPages > 1):
                    ?>
                        <nav class="pagination">
                            <?php if ($page > 1): ?>
                                <a href="?userId=<?php echo $userId; ?>&page=<?php echo $page - 1; ?>" class="page-link">Previous</a>
                            <?php endif; ?>

                            <?php
                            $start = max(1, $page - 2);
                            $end   = min($totalPages, $page + 2);
                            for ($i = $start; $i <= $end; $i++):
                            ?>
                                <a href="?userId=<?php echo $userId; ?>&page=<?php echo $i; ?>"
                                   class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php endfor; ?>

                            <?php if ($page < $totalPages): ?>
                                <a href="?userId=<?php echo $userId; ?>&page=<?php echo $page + 1; ?>" class="page-link">Next</a>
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
        // -----------------------------------------------------------------
        // Follow button (same logic as author.php)
        // -----------------------------------------------------------------
        document.querySelectorAll('.btn-follow').forEach(btn => {
            btn.addEventListener('click', async function () {
                const authorId = this.dataset.authorId;
                const action   = this.classList.contains('following') ? 'unfollow' : 'follow';

                const res = await fetch('../../api/follow.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({authorId, action})
                });
                const data = await res.json();

                if (data.success) {
                    this.classList.toggle('following');
                    this.querySelector('span').textContent = data.isFollowing ? 'Following' : 'Follow';
                    this.querySelector('i').className = data.isFollowing
                        ? 'fas fa-user-check' : 'fas fa-user-plus';

                    // Update follower count in the mini-card
                    const followerStat = document.querySelector('.author-card .stat .value');
                    if (followerStat) followerStat.textContent = Number(data.followers).toLocaleString();
                } else {
                    alert(data.error || 'Something went wrong.');
                }
            });
        });
    </script>
</body>
</html>