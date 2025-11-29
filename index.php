<?php
include __DIR__ . '/config/db_connect.php';
session_start();

$currentUserId = isset($_SESSION['user']['userId']) ? (int) $_SESSION['user']['userId'] : 0;

$categoryId = isset($_GET['categoryId']) && $_GET['categoryId'] !== '' ? (int) $_GET['categoryId'] : null;

// Featured Post
$featured_sql = "SELECT p.postId, p.title, p.content, p.createdAt, p.image, p.views, u.email AS author, u.avatar,
                c.name AS category, CEIL(CHAR_LENGTH(p.content) / 5 / 200) AS readTime
                FROM posts p JOIN users u ON p.userId = u.userId 
                JOIN categories c ON p.categoryId = c.categoryId 
                WHERE p.status = 'approved' AND (p.featured = 1 OR p.views = (SELECT MAX(views) FROM posts WHERE status = 'approved'))" . 
                ($categoryId ? " AND p.categoryId = ?" : "") . 
                " ORDER BY p.createdAt DESC LIMIT 1";
$stmt = $conn->prepare($featured_sql);
if ($categoryId !== null) {
    // $categoryId is already a variable
    $stmt->bind_param('i', $categoryId);
}
$stmt->execute();
$featured_result = $stmt->get_result();
$featured_post = $featured_result->fetch_assoc();
$stmt->close();

// Side Featured Posts
$side_sql = "SELECT p.postId, p.title, p.createdAt, p.image, p.views, u.email AS author, u.avatar,
            c.name AS category, CEIL(CHAR_LENGTH(p.content) / 5 / 200) AS readTime,
            (SELECT COUNT(*) FROM bookmarks b WHERE b.postId = p.postId AND b.userId = ?) AS isBookmarked
            FROM posts p JOIN users u ON p.userId = u.userId 
            JOIN categories c ON p.categoryId = c.categoryId 
            WHERE p.status = 'approved' AND p.postId != ?" . ($categoryId ? " AND p.categoryId = ?" : "") . 
            " ORDER BY p.views DESC, RAND() LIMIT 4";
$stmt = $conn->prepare($side_sql);

// prepare variables for bind_param (must be variables, not expressions)
$featuredPostId = isset($featured_post['postId']) ? (int)$featured_post['postId'] : 0;

if ($featured_post && $categoryId !== null) {
    $bindUser = $currentUserId;
    $bindFeatured = $featuredPostId;
    $bindCategory = $categoryId;
    $stmt->bind_param('iii', $bindUser, $bindFeatured, $bindCategory);
} elseif ($featured_post) {
    $bindUser = $currentUserId;
    $bindFeatured = $featuredPostId;
    $stmt->bind_param('ii', $bindUser, $bindFeatured);
} elseif ($categoryId !== null) {
    $bindUser = $currentUserId;
    $bindCategory = $categoryId;
    $stmt->bind_param('ii', $bindUser, $bindCategory);
}
$stmt->execute();
$side_result = $stmt->get_result();
$side_posts = [];
while ($side_post = $side_result->fetch_assoc()) {
    $side_posts[] = $side_post;
}
$stmt->close();

// Top Posts
$top_sql = "SELECT p.postId, p.title, p.content, p.createdAt, p.image, p.views, u.email AS author, u.avatar,
            c.name AS category, CEIL(CHAR_LENGTH(p.content) / 5 / 200) AS readTime,
            (SELECT COUNT(*) FROM bookmarks b WHERE b.postId = p.postId AND b.userId = ?) AS isBookmarked
            FROM posts p 
            JOIN users u ON p.userId = u.userId 
            JOIN categories c ON p.categoryId = c.categoryId 
            WHERE p.status = 'approved' AND p.postId NOT IN (?, ?) AND p.views > 0" . 
            ($categoryId ? " AND p.categoryId = ?" : "") . 
            " ORDER BY p.views DESC LIMIT 5";
$stmt = $conn->prepare($top_sql);

// safe variables for binding
$sideFirstId = isset($side_posts[0]['postId']) ? (int)$side_posts[0]['postId'] : 0;
$featuredId = isset($featured_post['postId']) ? (int)$featured_post['postId'] : 0;

if ($featured_post && !empty($side_posts) && $categoryId !== null) {
    $a = $currentUserId; $b = $featuredId; $c = $sideFirstId; $d = $categoryId;
    $stmt->bind_param('iiii', $a, $b, $c, $d);
} elseif ($featured_post && !empty($side_posts)) {
    $a = $currentUserId; $b = $featuredId; $c = $sideFirstId;
    $stmt->bind_param('iii', $a, $b, $c);
} elseif ($categoryId !== null) {
    $a = $currentUserId; $b = $categoryId;
    $stmt->bind_param('ii', $a, $b);
}
$stmt->execute();
$top_result = $stmt->get_result();
$top_posts = [];
while ($top_post = $top_result->fetch_assoc()) {
    $top_posts[] = $top_post;
}
$stmt->close();

// Latest Posts
$latest_sql = "SELECT p.postId, p.title, p.content, p.createdAt, p.image, p.views, u.userId AS authorId, u.first_name, u.second_name, u.avatar,
                c.name AS category, CEIL(CHAR_LENGTH(p.content) / 5 / 200) AS readTime,
                (SELECT COUNT(*) FROM bookmarks b WHERE b.postId = p.postId AND b.userId = ?) AS isBookmarked
                FROM posts p 
                JOIN users u ON p.userId = u.userId 
                JOIN categories c ON p.categoryId = c.categoryId 
                WHERE p.status = 'approved' AND p.postId NOT IN (?, ?, ?) AND p.createdAt > DATE_SUB(NOW(), INTERVAL 7 DAY)" . 
                ($categoryId ? " AND p.categoryId = ?" : "") . 
                " ORDER BY p.createdAt DESC LIMIT 2";
$stmt = $conn->prepare($latest_sql);

// prepare safe variables
$topFirstId = isset($top_posts[0]['postId']) ? (int)$top_posts[0]['postId'] : 0;
$sideFirstId = isset($side_posts[0]['postId']) ? (int)$side_posts[0]['postId'] : 0;
$featuredFirstId = isset($featured_post['postId']) ? (int)$featured_post['postId'] : 0;

if ($featured_post && !empty($side_posts) && !empty($top_posts) && $categoryId !== null) {
    $p1 = $currentUserId; $p2 = $featuredFirstId; $p3 = $sideFirstId; $p4 = $topFirstId; $p5 = $categoryId;
    $stmt->bind_param('iiiii', $p1, $p2, $p3, $p4, $p5);
} elseif ($featured_post && !empty($side_posts) && !empty($top_posts)) {
    $p1 = $currentUserId; $p2 = $featuredFirstId; $p3 = $sideFirstId; $p4 = $topFirstId;
    $stmt->bind_param('iiii', $p1, $p2, $p3, $p4);
} elseif ($categoryId !== null) {
    $p1 = $currentUserId; $p2 = $categoryId;
    $stmt->bind_param('ii', $p1, $p2);
}
$stmt->execute();
$latest_result = $stmt->get_result();

// Upcoming Streams
$stream_sql = "SELECT s.streamId, s.title, s.description, s.startTime, s.endTime, s.image, s.streamUrl 
               FROM streams s WHERE s.startTime > NOW() ORDER BY s.startTime LIMIT 4";
$stream_result = $conn->query($stream_sql);
$streams = [];
while ($stream = $stream_result->fetch_assoc()) {
    $streams[] = $stream;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NewsPulse</title>
    <link rel="stylesheet" href="public/css/style.css">
    <link rel="stylesheet" href="public/css/index.css">
    <script src="https://kit.fontawesome.com/f7fe673b99.js" crossorigin="anonymous"></script>
</head>
<body>
    <?php include __DIR__ . '/public/components/header.php'; ?>

    <main>
        <?php if (!isset($_SESSION['user'])): ?>
            <div class="account-prompt">
                <p>Create a free account to join discussions! <a href="register.php" aria-label="Sign up for a free NewsPulse account">Sign Up</a></p>
            </div>
        <?php endif; ?>

        <section class="featured-story">
            <div class="main-featured-story">
                <a href="public/pages/post.php?postId=<?php echo $featured_post['postId']; ?>" class="story-link" aria-label="Read featured story: <?php echo htmlspecialchars($featured_post['title'] ?? 'No Featured Story'); ?>">
                    <span class="badge">Featured Story</span>
                    <?php if (!$featured_post): ?>
                        <p class="not-available">No post available. Please try again later.</p>
                    <?php else: ?>
                        <img src="<?php echo htmlspecialchars($featured_post['image'] ?? 'public/img/default-image.jpg'); ?>" alt="Featured story image: <?php echo htmlspecialchars($featured_post['title'] ?? 'No Featured Story'); ?>">
                        <div class="story-details">
                            <div class="story-meta">
                                <span class="category"><?php echo htmlspecialchars($featured_post['category'] ?? 'Uncategorized'); ?></span>
                                <span class="date"><?php echo date('M d, Y', strtotime($featured_post['createdAt'] ?? '1970-01-01')); ?></span>
                            </div>
                            <div class="story-header">
                                <h2><?php echo htmlspecialchars($featured_post['title'] ?? 'No Featured Story'); ?></h2>
                                <button class="share" aria-label="Share this story"><i class="fa-solid fa-arrow-up-from-bracket"></i></button>
                            </div>
                            <p><?php echo htmlspecialchars(substr($featured_post['content'] ?? 'Lorem ipsum...', 0, 150)) . '...'; ?></p>
                            <span class="read-time"><?php echo $featured_post['readTime'] ?: 1; ?> min read</span>
                        </div>
                    <?php endif; ?>
                </a>
            </div>
            <div class="side-featured-stories">
                <?php if (empty($side_posts)): ?>
                    <p class="not-available">No post available. Please try again later.</p>
                <?php else: ?>
                    <?php foreach ($side_posts as $side_post): ?>
                        <a href="public/pages/post.php?postId=<?php echo $side_post['postId']; ?>" class="story-link side-featured-story" aria-label="Read story: <?php echo htmlspecialchars($side_post['title'] ?? 'No Title'); ?>">
                            <article>
                                <div class="image-container">
                                    <img src="<?php echo htmlspecialchars($side_post['image'] ?? 'public/img/default-image.jpg'); ?>" alt="Side story image: <?php echo htmlspecialchars($side_post['title'] ?? 'No Title'); ?>">
                                </div>
                                <div class="story-info">
                                    <div class="story-meta">
                                        <span class="category"><?php echo htmlspecialchars($side_post['category'] ?? 'Uncategorized'); ?></span>
                                        <span class="read-time"><?php echo $side_post['readTime'] ?: 1; ?> min read</span>
                                    </div>
                                    <h3><?php echo htmlspecialchars($side_post['title'] ?? 'No Title'); ?></h3>
                                    <div class="story-actions">
                                        <?php if (isset($_SESSION['user'])): ?>
                                            <button class="bookmark <?php echo $side_post['isBookmarked'] ? 'bookmarked' : ''; ?>" aria-label="<?php echo $side_post['isBookmarked'] ? 'Remove bookmark' : 'Add bookmark'; ?>">
                                                <i class="fas fa-bookmark<?php echo $side_post['isBookmarked'] ? '-solid' : ''; ?>"></i>
                                            </button>
                                        <?php endif; ?>
                                        <button class="share" aria-label="Share this story"><i class="fa-solid fa-arrow-up-from-bracket"></i></button>
                                    </div>
                                </div>
                            </article>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <section class="stories-section">
            <div class="top-stories-section">
                <h2>Top Stories</h2>
                <div class="top-stories">
                    <?php if (empty($top_posts)): ?>
                        <p class="not-available">No post available. Please try again later.</p>
                    <?php else: ?>
                        <?php foreach ($top_posts as $top_post): ?>
                            <a href="public/pages/post.php?postId=<?php echo $top_post['postId']; ?>" class="story-link top-story" aria-label="Read top story: <?php echo htmlspecialchars($top_post['title'] ?? 'No Title'); ?>">
                                <div class="top-story-image">
                                    <img src="<?php echo htmlspecialchars($top_post['image'] ?? 'public/img/default-image.jpg'); ?>" alt="Top story image: <?php echo htmlspecialchars($top_post['title'] ?? 'No Title'); ?>">
                                </div>
                                <div class="story-info">
                                    <div class="story-header">
                                        <h3><?php echo htmlspecialchars($top_post['title'] ?? 'No Title'); ?></h3>
                                        <button class="share" aria-label="Share this story"><i class="fa-solid fa-arrow-up-from-bracket"></i></button>
                                    </div>
                                    <div class="story-text">
                                        <p><?php echo htmlspecialchars(substr($top_post['content'] ?? 'Lorem ipsum...', 0, 50)) . '...'; ?></p>
                                    </div>
                                    <div class="story-meta">
                                        <span><?php echo number_format($top_post['views'] ?? 0); ?> views</span>
                                        <span class="category"><?php echo htmlspecialchars($top_post['category'] ?? 'Uncategorized'); ?></span>
                                        <span class="read-time"><?php echo $top_post['readTime'] ?: 1; ?> min read</span>
                                        <?php if (isset($_SESSION['user'])): ?>
                                            <button class="bookmark <?php echo $top_post['isBookmarked'] ? 'bookmarked' : ''; ?>" aria-label="<?php echo $top_post['isBookmarked'] ? 'Remove bookmark' : 'Add bookmark'; ?>">
                                                <i class="fas fa-bookmark<?php echo $top_post['isBookmarked'] ? '-solid' : ''; ?>"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="latest-stories-section">
                <h2>Latest Stories</h2>
                <div class="latest-stories-highlight">
                    <?php if (empty($latest_posts)): ?>
                        <p class="not-available">No post available. Please try again later.</p>
                    <?php else: ?>
                        <?php foreach ($latest_posts as $latest_post): ?>
                            <a href="public/pages/post.php?postId=<?php echo $latest_post['postId']; ?>" class="story-link latest-story" aria-label="Read latest story: <?php echo htmlspecialchars($latest_post['title'] ?? 'No Title'); ?>">
                                <div class="latest-story-details">
                                    <div class="author-info">
                                        <img src="<?php echo htmlspecialchars($latest_post['avatar'] ?? 'public/img/default-image.jpg'); ?>" alt="Author avatar: <?php echo htmlspecialchars($latest_post['first_name'] . ' ' . $latest_post['second_name']); ?>">
                                        <span><?php echo htmlspecialchars($latest_post['first_name'] . ' ' . $latest_post['second_name']); ?></span>
                                    </div>
                                    <div class="story-content">
                                        <h3><?php echo htmlspecialchars($latest_post['title']); ?></h3>
                                        <p><?php echo htmlspecialchars(substr($latest_post['content'], 0, 100)) . '...'; ?></p>
                                    </div>
                                    <div class="story-meta">
                                        <div class="story-time">
                                            <span><?php echo date('M d, Y', strtotime($latest_post['createdAt'])); ?></span>
                                            <span class="read-time"><?php echo $latest_post['readTime'] ?: 1; ?> min read</span>
                                        </div>
                                        <div class="story-actions">
                                            <?php if (isset($_SESSION['user'])): ?>
                                                <button class="bookmark <?php echo $latest_post['isBookmarked'] ? 'bookmarked' : ''; ?>" aria-label="<?php echo $latest_post['isBookmarked'] ? 'Remove bookmark' : 'Add bookmark'; ?>">
                                                    <i class="fas fa-bookmark<?php echo $latest_post['isBookmarked'] ? '-solid' : ''; ?>"></i>
                                                </button>
                                            <?php endif; ?>
                                            <button class="share" aria-label="Share this story"><i class="fa-solid fa-arrow-up-from-bracket"></i></button>
                                        </div>
                                    </div>
                                </div>
                                <div class="latest-story-image">
                                    <img src="<?php echo htmlspecialchars($latest_post['image'] ?? 'public/img/default-image.jpg'); ?>" alt="Latest story image: <?php echo htmlspecialchars($latest_post['title'] ?? 'No Title'); ?>">
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="loading-spinner" style="display: none; text-align: center; padding: 1rem;">
                    <i class="fas fa-spinner fa-spin"></i> Loading...
                </div>
            </div>

            <div class="upcoming-streams-section">
                <h2>Upcoming Streams</h2>
                <div class="upcoming-streams">
                    <?php if (empty($streams)): ?>
                        <p>Failed to load streams. Please try again later.</p>
                    <?php else: ?>
                        <?php foreach ($streams as $stream): 
                            $currentTime = time();
                            $isLive = strtotime($stream['startTime']) <= $currentTime && $currentTime <= strtotime($stream['endTime']);
                        ?>
                            <a href="<?php echo htmlspecialchars($stream['streamUrl'] ?? '#'); ?>" class="upcoming-stream" aria-label="View stream: <?php echo htmlspecialchars($stream['title'] ?? 'Live News Broadcast'); ?>">
                                <div class="upcoming-stream-image">
                                    <img src="<?php echo htmlspecialchars($stream['image'] ?? 'public/img/default-image.jpg'); ?>" alt="Stream image: <?php echo htmlspecialchars($stream['title'] ?? 'Live News Broadcast'); ?>">
                                </div>
                                <div class="story-info">
                                    <div class="story-meta">
                                        <span class="date" data-start-time="<?php echo htmlspecialchars($stream['startTime']); ?>">
                                            <?php echo date('M d, Y', strtotime($stream['startTime'])); ?>
                                        </span>
                                        <span class="story-time <?php echo $isLive ? 'live' : ''; ?>">
                                            <?php echo $isLive ? 'Live Now' : '<span class="countdown"></span>'; ?>
                                        </span>
                                    </div>
                                    <h3><?php echo htmlspecialchars($stream['title'] ?? 'Live News Broadcast'); ?></h3>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </main>

    <div class="search-bar-modal"></div>

    <footer>
        <div class="subscribe-section">
            <img src="public/img/banner.jpg" alt="Subscribe banner">
            <form action="api/subscribe.php" method="post">
                <h2>Subscribe to get latest stories!</h2>
                <div class="input-group">
                    <span><i class="fa-solid fa-envelope"></i></span>
                    <input type="email" name="email" placeholder="Enter your email..." required aria-label="Email for subscription">
                    <button type="submit" aria-label="Subscribe to newsletter">Subscribe Now</button>
                </div>
            </form>
        </div>
        <div class="footer-links">
            <div class="footer-item departments">
                <h3>Departments</h3>
                <ul>
                    <li><a href="#">Weather</a></li>
                    <li><a href="#">Medical & Surgical</a></li>
                    <li><a href="#">Mental Health Care</a></li>
                    <li><a href="#">Investigations</a></li>
                </ul>
            </div>
            <div class="footer-item team-history">
                <h3>Our Team History</h3>
                <ul>
                    <li><a href="#">Weight Loss</a></li>
                    <li><a href="#">Awards since 2000</a></li>
                    <li><a href="#">Experience Story</a></li>
                </ul>
            </div>
            <div class="footer-item help-support">
                <h3>Help & Support</h3>
                <ul>
                    <li><a href="#">Support Center</a></li>
                    <li><a href="#">Feedback</a></li>
                    <li><a href="#">Accessibility</a></li>
                    <li><a href="#">FAQs</a></li>
                </ul>
            </div>
            <div class="footer-item legal">
                <h3>Legal</h3>
                <ul>
                    <li><a href="#">Terms of Service</a></li>
                    <li><a href="#">Privacy Policy</a></li>
                    <li><a href="#">Cookie Policy</a></li>
                </ul>
            </div>
        </div>
    </footer>

    <script src="public/js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const hamburger = document.getElementById('hamburger');
            const navlinks = document.getElementById('navlinks');

            // Hamburger Menu Accessibility
            if (hamburger && navlinks) {
                hamburger.setAttribute('aria-label', 'Toggle navigation menu');
                hamburger.setAttribute('aria-expanded', 'false');
                hamburger.addEventListener('click', function() {
                    const isExpanded = this.getAttribute('aria-expanded') === 'true';
                    this.setAttribute('aria-expanded', !isExpanded);
                    navlinks.classList.toggle('show');
                });
                navlinks.querySelectorAll('a').forEach(link => {
                    link.addEventListener('click', () => {
                        navlinks.classList.remove('show');
                        hamburger.setAttribute('aria-expanded', 'false');
                    });
                });
            }

            // Infinite Scroll for Latest Stories
            let offset = <?php echo count($latest_posts); ?>;
            let excludeIds = <?php echo json_encode(array_merge(
                [$featured_post['postId'] ?? 0],
                array_column($side_posts, 'postId'),
                array_column($top_posts, 'postId'),
                array_column($latest_posts, 'postId')
            )); ?>;
            const latestStories = document.querySelector('.latest-stories-highlight');
            const loadingSpinner = document.querySelector('.loading-spinner');
            let isLoading = false;

            window.addEventListener('scroll', () => {
                if (isLoading || !latestStories) return;
                if (window.innerHeight + window.scrollY >= document.body.offsetHeight - 100) {
                    isLoading = true;
                    loadingSpinner.style.display = 'block';
                    fetch(`api/latest_posts.php?offset=${offset}&categoryId=<?php echo $categoryId ?? ''; ?>&excludeIds=${encodeURIComponent(JSON.stringify(excludeIds))}`)
                        .then(response => response.json())
                        .then(data => {
                            if (data.posts && data.posts.length > 0) {
                                data.posts.forEach(post => {
                                    const storyHtml = `
                                        <a href="public/pages/post.php?postId=${post.postId}" class="story-link latest-story" aria-label="Read latest story: ${post.title}">
                                            <div class="latest-story-details">
                                                <div class="author-info">
                                                    <img src="${post.avatar || 'public/img/default-image.jpg'}" alt="Author avatar: ${post.first_name} ${post.second_name}">
                                                    <span>${post.first_name} ${post.second_name}</span>
                                                </div>
                                                <div class="story-content">
                                                    <h3>${post.title}</h3>
                                                    <p>${post.content.substring(0, 100)}...</p>
                                                </div>
                                                <div class="story-meta">
                                                    <div class="story-time">
                                                        <span>${new Date(post.createdAt).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })}</span>
                                                        <span class="read-time">${post.readTime || 1} min read</span>
                                                    </div>
                                                    <div class="story-actions">
                                                        <?php if (isset($_SESSION['user'])): ?>
                                                            <button class="bookmark ${post.isBookmarked ? 'bookmarked' : ''}" aria-label="${post.isBookmarked ? 'Remove bookmark' : 'Add bookmark'}">
                                                                <i class="fas fa-bookmark${post.isBookmarked ? '-solid' : ''}"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                        <button class="share" aria-label="Share this story"><i class="fa-solid fa-arrow-up-from-bracket"></i></button>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="latest-story-image">
                                                <img src="${post.image || 'public/img/default-image.jpg'}" alt="Latest story image: ${post.title}">
                                            </div>
                                        </a>
                                    `;
                                    latestStories.insertAdjacentHTML('beforeend', storyHtml);
                                    excludeIds.push(post.postId);
                                });
                                offset += data.posts.length;
                            }
                            isLoading = false;
                            loadingSpinner.style.display = 'none';
                        })
                        .catch(error => {
                            console.error('Infinite scroll error:', error);
                            isLoading = false;
                            loadingSpinner.style.display = 'none';
                        });
                }
            });

            // Bookmark Functionality
            document.querySelectorAll('.bookmark').forEach(button => {
                button.addEventListener('click', function(e) {
                    e.preventDefault();
                    <?php if (!isset($_SESSION['user'])): ?>
                        alert('Please log in to bookmark posts.');
                        return;
                    <?php endif; ?>
                    const postId = this.closest('.story-link').getAttribute('href').match(/postId=(\d+)/)[1];
                    const action = this.classList.contains('bookmarked') ? 'remove' : 'add';
                    fetch('api/bookmark.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ postId, action })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            this.classList.toggle('bookmarked');
                            const icon = this.querySelector('i');
                            icon.className = `fas fa-bookmark${data.action === 'add' ? '-solid' : ''}`;
                            this.setAttribute('aria-label', data.action === 'add' ? 'Remove bookmark' : 'Add bookmark');
                        } else {
                            alert('Failed to update bookmark: ' + (data.error || 'Unknown error'));
                        }
                    })
                    .catch(error => {
                        console.error('Bookmark error:', error);
                        alert('An error occurred while updating the bookmark.');
                    });
                });
            });

            // Share Functionality
            document.querySelectorAll('.share').forEach(button => {
                button.addEventListener('click', function(e) {
                    e.preventDefault();
                    const postLink = this.closest('.story-link').href;
                    const postTitle = this.closest('.story-link').querySelector('h2, h3').textContent;
                    if (navigator.share) {
                        navigator.share({
                            title: postTitle,
                            url: postLink
                        }).catch(error => console.error('Share error:', error));
                    } else {
                        const shareModal = document.createElement('div');
                        shareModal.className = 'share-modal';
                        shareModal.innerHTML = `
                            <div class="share-modal-content">
                                <span class="close-share" aria-label="Close share modal">&times;</span>
                                <h3>Share this story</h3>
                                <a href="https://twitter.com/intent/tweet?url=${encodeURIComponent(postLink)}&text=${encodeURIComponent(postTitle)}" target="_blank" aria-label="Share on Twitter"><i class="fa-brands fa-x-twitter"></i> Twitter</a>
                                <a href="https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(postLink)}" target="_blank" aria-label="Share on Facebook"><i class="fa-brands fa-facebook-f"></i> Facebook</a>
                                <button onclick="navigator.clipboard.writeText('${postLink}').then(() => alert('Link copied!'))" aria-label="Copy story link">Copy Link</button>
                            </div>
                        `;
                        document.body.appendChild(shareModal);
                        shareModal.querySelector('.close-share').addEventListener('click', () => shareModal.remove());
                        document.addEventListener('click', function handler(e) {
                            if (!shareModal.contains(e.target) && !button.contains(e.target)) {
                                shareModal.remove();
                                document.removeEventListener('click', handler);
                            }
                        });
                    }
                });
            });

            // Live Stream Countdown Timer
            document.querySelectorAll('.upcoming-stream').forEach(stream => {
                const startTimeElement = stream.querySelector('.date');
                const startTime = new Date(startTimeElement.dataset.startTime).getTime();
                const timerSpan = stream.querySelector('.countdown');
                if (!timerSpan) return;
                const updateTimer = () => {
                    const now = Date.now();
                    const distance = startTime - now;
                    if (distance <= 0) {
                        timerSpan.textContent = 'Live Now';
                        timerSpan.classList.add('live');
                        stream.querySelector('.story-time').classList.add('live');
                    } else {
                        const hours = Math.floor(distance / (1000 * 60 * 60));
                        const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                        const seconds = Math.floor((distance % (1000 * 60)) / 1000);
                        timerSpan.textContent = `${hours}h ${minutes}m ${seconds}s`;
                    }
                };
                updateTimer();
                setInterval(updateTimer, 1000);
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>