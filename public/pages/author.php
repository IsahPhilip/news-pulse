<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

$userId = $_GET['userId'] ?? null;
if (!$userId) {
    header("Location: ../../index.php");
    exit;
}

// Fetch author details
$sql = "SELECT userId, first_name, second_name, avatar, followers, about, location FROM users WHERE userId = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$author = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$author) {
    header("Location: ../../index.php");
    exit;
}

// Fetch author statistics
$postsCount = $conn->query("SELECT COUNT(*) as count FROM posts WHERE userId = $userId AND status = 'approved'")->fetch_assoc()['count'];
$viewsCount = $conn->query("SELECT COALESCE(SUM(views), 0) as views FROM posts WHERE userId = $userId AND status = 'approved'")->fetch_assoc()['views'];

// Get top categories
$topCategories = $conn->query("
    SELECT c.name, COUNT(*) as count 
    FROM posts p 
    JOIN categories c ON p.categoryId = c.categoryId 
    WHERE p.userId = $userId AND p.status = 'approved'
    GROUP BY c.categoryId 
    ORDER BY count DESC 
    LIMIT 3
")->fetch_all(MYSQLI_ASSOC);

// Get most liked post
$topPost = $conn->query("
    SELECT p.*, c.name as category 
    FROM posts p 
    JOIN categories c ON p.categoryId = c.categoryId 
    WHERE p.userId = $userId AND p.status = 'approved'
    ORDER BY p.likes DESC 
    LIMIT 1
")->fetch_assoc();

// Fetch following count (assuming a follows table with followerId and followedId)
$followingSql = "SELECT COUNT(*) AS following FROM follows WHERE followerId = ?";
$stmt = $conn->prepare($followingSql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$following = $stmt->get_result()->fetch_assoc()['following'];
$stmt->close();

// Fetch total likes across author's posts
$likesSql = "SELECT COALESCE(SUM(likes), 0) AS totalLikes FROM posts WHERE userId = ? AND status = 'approved'";
$stmt = $conn->prepare($likesSql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$totalLikes = $stmt->get_result()->fetch_assoc()['totalLikes'];
$stmt->close();

// Fetch recent followers (limit to 3 for preview)
$followersSql = "SELECT u.userId, u.first_name, u.avatar FROM follows f JOIN users u ON f.followerId = u.userId WHERE f.followedId = ? LIMIT 3";
$stmt = $conn->prepare($followersSql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$followers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Fetch author's posts
$postsSql = "SELECT p.postId, p.title, p.createdAt, p.image, c.name AS category 
             FROM posts p 
             JOIN categories c ON p.categoryId = c.categoryId 
             WHERE p.userId = ? AND p.status = 'approved' 
             ORDER BY p.createdAt DESC LIMIT 4";
$stmt = $conn->prepare($postsSql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$posts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Check if current user is following the author
$isFollowing = false;
$currentUserId = $_SESSION['user']['userId'] ?? null;
if ($currentUserId) {
    $followCheckSql = "SELECT COUNT(*) AS isFollowing FROM follows WHERE followerId = ? AND followedId = ?";
    $stmt = $conn->prepare($followCheckSql);
    $stmt->bind_param('ii', $currentUserId, $userId);
    $stmt->execute();
    $isFollowing = $stmt->get_result()->fetch_assoc()['isFollowing'] > 0;
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($author['first_name'] . ' ' . $author['second_name']); ?> - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/author.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>
    <main class="author-page">
        <div class="container">
            <div class="author-grid">
                <!-- Author Card -->
                <aside class="author-card">
                    <div class="author-header">
                        <div class="cover-photo">
                            <img src="<?php echo htmlspecialchars($author['avatar'] ?? '/public/img/default-cover.jpg'); ?>" alt="">
                        </div>
                        <div class="profile-photo">
                            <img src="<?php echo htmlspecialchars($author['avatar'] ?? '/public/img/default-image.jpg'); ?>" alt="">
                        </div>
                    </div>

                    <div class="author-info">
                        <h1><?php echo htmlspecialchars($author['first_name'] . ' ' . $author['second_name']); ?></h1>
                        
                        <?php if ($author['location']): ?>
                        <div class="location">
                            <i class="fas fa-map-marker-alt"></i>
                            <span><?php echo htmlspecialchars($author['location']); ?></span>
                        </div>
                        <?php endif; ?>

                        <p class="bio"><?php echo htmlspecialchars($author['about'] ?? 'No description available.'); ?></p>

                        <div class="stats">
                            <div class="stat">
                                <span class="value"><?php echo number_format($author['followers']); ?></span>
                                <span class="label">Followers</span>
                            </div>
                            <div class="stat">
                                <span class="value"><?php echo number_format($following); ?></span>
                                <span class="label">Following</span>
                            </div>
                            <div class="stat">
                                <span class="value"><?php echo number_format($postsCount); ?></span>
                                <span class="label">Posts</span>
                            </div>
                        </div>

                        <div class="actions">
                            <?php if ($currentUserId && $currentUserId !== $userId): ?>
                                <button class="btn-follow <?php echo $isFollowing ? 'following' : ''; ?>" data-author-id="<?php echo $userId; ?>">
                                    <i class="fas <?php echo $isFollowing ? 'fa-user-check' : 'fa-user-plus'; ?>"></i>
                                    <span><?php echo $isFollowing ? 'Following' : 'Follow'; ?></span>
                                </button>
                                <button class="btn-message" data-author-id="<?php echo $userId; ?>">
                                    <i class="fas fa-envelope"></i>
                                    <span>Message</span>
                                </button>
                            <?php endif; ?>
                            <button class="btn-share" data-author-id="<?php echo $userId; ?>">
                                <i class="fas fa-share"></i>
                                <span>Share</span>
                            </button>
                        </div>
                    </div>

                    <?php if (!empty($topCategories)): ?>
                    <div class="top-categories">
                        <h3>Top Categories</h3>
                        <div class="category-tags">
                            <?php foreach ($topCategories as $cat): ?>
                                <span class="category-tag">
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                    <small><?php echo $cat['count']; ?></small>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </aside>

                <!-- Main Content -->
                <div class="content-area">
                    <!-- Author Stats -->
                    <div class="stats-cards">
                        <div class="stat-card">
                            <i class="fas fa-eye"></i>
                            <div>
                                <h3><?php echo number_format($viewsCount); ?></h3>
                                <p>Total Views</p>
                            </div>
                        </div>
                        <div class="stat-card">
                            <i class="fas fa-heart"></i>
                            <div>
                                <h3><?php echo number_format($totalLikes); ?></h3>
                                <p>Total Likes</p>
                            </div>
                        </div>
                        <div class="stat-card">
                            <i class="fas fa-newspaper"></i>
                            <div>
                                <h3><?php echo number_format($postsCount); ?></h3>
                                <p>Published Posts</p>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Followers -->
                    <?php if (!empty($followers)): ?>
                    <section class="followers-section">
                        <div class="section-header">
                            <h2>Recent Followers</h2>
                            <a href="followers.php?userId=<?php echo $userId; ?>" class="view-all">View All</a>
                        </div>
                        <div class="followers-grid">
                            <?php foreach ($followers as $follower): ?>
                                <a href="author.php?userId=<?php echo $follower['userId']; ?>" class="follower-card">
                                    <img src="<?php echo htmlspecialchars($follower['avatar'] ?? '/public/img/default-image.jpg'); ?>" alt="">
                                    <span><?php echo htmlspecialchars($follower['first_name']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <?php endif; ?>

                    <!-- Posts Grid -->
                    <section class="posts-section">
                        <div class="section-header">
                            <h2>Recent Posts</h2>
                            <a href="posts.php?userId=<?php echo $userId; ?>" class="view-all">View All Posts</a>
                        </div>
                        
                        <?php if ($topPost): ?>
                        <div class="featured-post">
                            <a href="post.php?postId=<?php echo $topPost['postId']; ?>" class="post-card featured">
                                <div class="post-image">
                                    <img src="<?php echo htmlspecialchars($topPost['image'] ?? '/public/img/default-image.jpg'); ?>" alt="">
                                    <span class="featured-badge">Most Popular</span>
                                </div>
                                <div class="post-info">
                                    <span class="category"><?php echo htmlspecialchars($topPost['category']); ?></span>
                                    <h3><?php echo htmlspecialchars($topPost['title']); ?></h3>
                                    <div class="post-meta">
                                        <span><i class="fas fa-heart"></i> <?php echo number_format($topPost['likes']); ?></span>
                                        <span><i class="fas fa-eye"></i> <?php echo number_format($topPost['views']); ?></span>
                                    </div>
                                </div>
                            </a>
                        </div>
                        <?php endif; ?>

                        <div class="posts-grid">
                            <?php foreach ($posts as $post): ?>
                                <a href="post.php?postId=<?php echo $post['postId']; ?>" class="post-card">
                                    <div class="post-image">
                                        <img src="<?php echo htmlspecialchars($post['image'] ?? '/public/img/default-image.jpg'); ?>" alt="">
                                    </div>
                                    <div class="post-info">
                                        <span class="category"><?php echo htmlspecialchars($post['category']); ?></span>
                                        <h3><?php echo htmlspecialchars($post['title']); ?></h3>
                                        <time><?php echo date('M j, Y', strtotime($post['createdAt'])); ?></time>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../components/footer.php'; ?>
    <script src="../js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const followBtn = document.querySelector('.follow-btn');
            const messageBtn = document.querySelector('.message-btn');
            const shareBtn = document.querySelector('.share-btn');

            if (followBtn) {
                followBtn.addEventListener('click', async function() {
                    const authorId = this.dataset.authorId;
                    const action = this.classList.contains('following') ? 'unfollow' : 'follow';

                    const res = await fetch('../../api/follow.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ authorId, action })
                    });
                    const data = await res.json();

                    if (data.success) {
                        this.classList.toggle('following');
                        this.querySelector('span').textContent = data.isFollowing ? 'Following' : 'Follow';
                        this.querySelector('i').className = data.isFollowing ? 'fas fa-user-check' : 'fas fa-user-plus';

                        // Update follower count in DOM
                        const followerStat = document.querySelector('.stat .value');
                        if (followerStat) {
                            followerStat.textContent = Number(data.followers).toLocaleString();
                        }
                    } else {
                        alert(data.error || 'Action failed.');
                    }
                });
            }

            if (messageBtn) {
                messageBtn.addEventListener('click', async function(e) {
                    e.preventDefault();
                    const authorId = this.getAttribute('data-author-id');
                    const currentUserId = <?php echo $currentUserId ? $currentUserId : 'null'; ?>;
                    if (!currentUserId) {
                        alert('Please log in to send a message.');
                        return;
                    }

                    const url = '../../api/chat.php';
                    const method = 'POST';
                    const body = {
                        userId: currentUserId,
                        authorId: authorId,
                        action: 'start'
                    };

                    const response = await fetch(url, {
                        method: method,
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(body)
                    });
                    const data = await response.json();

                    if (response.ok) {
                        alert(data.message || 'Chat started with ' + '<?php echo htmlspecialchars($author['first_name']); ?>');
                    } else {
                        alert('Error: ' + (data.error || 'Unable to start chat.'));
                    }
                });
            }

            if (shareBtn) {
                let isSharing = false; // Flag to track share state
                shareBtn.addEventListener('click', async function(e) {
                    e.preventDefault();
                    if (isSharing) return; // Prevent multiple clicks

                    const authorId = this.getAttribute('data-author-id');
                    isSharing = true; // Set flag
                    this.disabled = true; // Disable button during operation

                    try {
                        if (navigator.share) {
                            await navigator.share({
                                title: '<?php echo htmlspecialchars($author['first_name'] . ' ' . $author['second_name']); ?> - NewsPulse',
                                text: '<?php echo htmlspecialchars($author['about'] ?? 'Check out this author on NewsPulse!'); ?>',
                                url: window.location.href
                            });
                            alert('Shared successfully!');
                        } else {
                            const shareText = `Check out ${'<?php echo htmlspecialchars($author['first_name'] . ' ' . $author['second_name']); ?>'} on NewsPulse: ${window.location.href}`;
                            await navigator.clipboard.writeText(shareText);
                            alert('Link copied to clipboard!');
                        }
                    } catch (error) {
                        console.error('Share failed:', error);
                        alert('Sharing failed. Please try again or copy the link manually.');
                    } finally {
                        isSharing = false; // Reset flag
                        this.disabled = false; // Re-enable button
                    }
                });
            }

            function number_format(number) {
                return number !== undefined ? number.toLocaleString() : '0';
            }
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>