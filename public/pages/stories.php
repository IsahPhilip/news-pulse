<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

$categoryId = isset($_GET['categoryId']) ? (int)$_GET['categoryId'] : null;
$userId = $_SESSION['user']['userId'] ?? 0;

// Fetch Categories
$categories_sql = "SELECT categoryId, name FROM categories ORDER BY name";
$categories_result = $conn->query($categories_sql);
$categories = [];
while ($category = $categories_result->fetch_assoc()) {
    $categories[] = $category;
}

// Fetch Stories
$stories_sql = "SELECT p.postId, p.title, p.content, p.createdAt, p.image, p.views, u.userId AS authorId, u.first_name, u.second_name, u.avatar,
                c.name AS category, CEIL(CHAR_LENGTH(p.content) / 5 / 200) AS readTime,
                (SELECT COUNT(*) FROM bookmarks b WHERE b.postId = p.postId AND b.userId = ?) AS isBookmarked
                FROM posts p 
                JOIN users u ON p.userId = u.userId 
                JOIN categories c ON p.categoryId = c.categoryId 
                WHERE p.status = 'approved'" . 
                ($categoryId ? " AND p.categoryId = ?" : "") . 
                " ORDER BY p.createdAt DESC LIMIT 10";
$stmt = $conn->prepare($stories_sql);
if ($categoryId) {
    $stmt->bind_param('ii', $userId, $categoryId);
} else {
    $stmt->bind_param('i', $userId);
}
$stmt->execute();
$stories_result = $stmt->get_result();
$stories = [];
while ($story = $stories_result->fetch_assoc()) {
    $stories[] = $story;
}
$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stories - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/stories.css">
    <script src="https://kit.fontawesome.com/f7fe673b99.js" crossorigin="anonymous"></script>
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>

    <main>
        <section class="stories-page">
            <h1>All Stories</h1>
            <div class="category-filter">
                <select id="categoryFilter" aria-label="Filter stories by category">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?php echo $category['categoryId']; ?>" <?php echo $categoryId == $category['categoryId'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($category['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="stories-list">
                <?php if (empty($stories)): ?>
                    <p class="not-available">No stories available. Please try again later.</p>
                <?php else: ?>
                    <?php foreach ($stories as $story): ?>
                        <a href="post.php?postId=<?php echo $story['postId']; ?>" class="story-link latest-story" aria-label="Read story: <?php echo htmlspecialchars($story['title'] ?? 'No Title'); ?>">
                            <div class="latest-story-details">
                                <div class="author-info">
                                    <img src="<?php echo htmlspecialchars($story['avatar'] ?? '../img/default-image.jpg'); ?>" alt="Author avatar: <?php echo htmlspecialchars($story['first_name'] . ' ' . $story['second_name']); ?>">
                                    <span><?php echo htmlspecialchars($story['first_name'] . ' ' . $story['second_name']); ?></span>
                                </div>
                                <div class="story-content">
                                    <h3><?php echo htmlspecialchars($story['title']); ?></h3>
                                    <p><?php echo htmlspecialchars(substr($story['content'], 0, 100)) . '...'; ?></p>
                                </div>
                                <div class="story-meta">
                                    <div class="story-time">
                                        <span><?php echo date('M d, Y', strtotime($story['createdAt'])); ?></span>
                                        <span class="read-time"><?php echo $story['readTime'] ?: 1; ?> min read</span>
                                    </div>
                                    <div class="story-actions">
                                        <?php if (isset($_SESSION['user'])): ?>
                                            <button class="bookmark <?php echo $story['isBookmarked'] ? 'bookmarked' : ''; ?>" aria-label="<?php echo $story['isBookmarked'] ? 'Remove bookmark' : 'Add bookmark'; ?>">
                                                <i class="fas fa-bookmark<?php echo $story['isBookmarked'] ? '-solid' : ''; ?>"></i>
                                            </button>
                                        <?php endif; ?>
                                        <button class="share" aria-label="Share this story"><i class="fa-solid fa-arrow-up-from-bracket"></i></button>
                                    </div>
                                </div>
                            </div>
                            <div class="latest-story-image">
                                <img src="<?php echo htmlspecialchars($story['image'] ?? '../img/default-image.jpg'); ?>" alt="Story image: <?php echo htmlspecialchars($story['title'] ?? 'No Title'); ?>">
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="loading-spinner" style="display: none; text-align: center; padding: 1rem;">
                <i class="fas fa-spinner fa-spin"></i> Loading...
            </div>
        </section>
    </main>

    <div class="search-bar-modal"></div>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script src="../js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Category Filter
            const categoryFilter = document.getElementById('categoryFilter');
            if (categoryFilter) {
                categoryFilter.addEventListener('change', function() {
                    window.location.href = 'stories.php?categoryId=' + this.value;
                });
            }

            // Infinite Scroll
            let offset = <?php echo count($stories); ?>;
            let excludeIds = <?php echo json_encode(array_column($stories, 'postId')); ?>;
            const storiesList = document.querySelector('.stories-list');
            const loadingSpinner = document.querySelector('.loading-spinner');
            let isLoading = false;

            window.addEventListener('scroll', () => {
                if (isLoading || !storiesList) return;
                if (window.innerHeight + window.scrollY >= document.body.offsetHeight - 100) {
                    isLoading = true;
                    loadingSpinner.style.display = 'block';
                    fetch(`../api/latest_posts.php?offset=${offset}&categoryId=<?php echo $categoryId ?? ''; ?>&excludeIds=${encodeURIComponent(JSON.stringify(excludeIds))}`)
                        .then(response => response.json())
                        .then(data => {
                            if (data.posts && data.posts.length > 0) {
                                data.posts.forEach(post => {
                                    const storyHtml = `
                                        <a href="post.php?postId=${post.postId}" class="story-link latest-story" aria-label="Read story: ${post.title}">
                                            <div class="latest-story-details">
                                                <div class="author-info">
                                                    <img src="${post.avatar || '../img/default-image.jpg'}" alt="Author avatar: ${post.first_name} ${post.second_name}">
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
                                                <img src="${post.image || '../img/default-image.jpg'}" alt="Story image: ${post.title}">
                                            </div>
                                        </a>
                                    `;
                                    storiesList.insertAdjacentHTML('beforeend', storyHtml);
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
                    fetch('../api/bookmark.php', {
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
                    const postTitle = this.closest('.story-link').querySelector('h3').textContent;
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
        });
    </script>
</body>
</html>