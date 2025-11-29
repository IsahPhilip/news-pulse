<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

$userId = $_SESSION['user']['userId'] ?? 0;

// Search query
$search = trim($_GET['search'] ?? '');
$searchClause = '';
$params = [];
$types = '';

if ($search) {
    $searchClause = " AND MATCH(t.title, t.content) AGAINST(? IN BOOLEAN MODE)";
    $params[] = $search;
    $types .= 's';
}

// Fetch Threads (with upvotes)
$threads_sql = "SELECT t.threadId, t.title, t.content, t.createdAt, t.upvotes,
                       u.first_name, u.second_name, u.avatar, u.userId AS authorId,
                       (SELECT COUNT(*) FROM thread_votes v WHERE v.threadId = t.threadId AND v.userId = ?) AS userVoted
                FROM threads t 
                JOIN users u ON t.userId = u.userId 
                WHERE 1=1" . $searchClause . "
                ORDER BY t.createdAt DESC LIMIT 10";
$stmt = $conn->prepare($threads_sql);

// Prepare bind_param arguments: first the types string, then the params, then the userId.
// bind_param requires parameters to be passed by reference when using call_user_func_array.
$bind_params = array_merge([$types . 'i'], $params, [$userId]);
$bind_params_ref = [];
foreach ($bind_params as $key => $value) {
    $bind_params_ref[$key] = &$bind_params[$key];
}
call_user_func_array([$stmt, 'bind_param'], $bind_params_ref);

$stmt->execute();
$threads_result = $stmt->get_result();
$threads = $threads_result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Community Forum - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/forum.css">
    <script src="https://kit.fontawesome.com/f7fe673b99.js" crossorigin="anonymous"></script>
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>

    <main class="forum-page">
        <div class="container">
            <header class="forum-header">
                <h1>Community Forum</h1>
                <p class="subtitle">Discuss, share, and connect with fellow readers.</p>

                <!-- Create Thread Button -->
                <?php if ($userId): ?>
                    <button id="openCreateModal" class="create-thread-btn">
                        <i class="fas fa-plus"></i> Start a Discussion
                    </button>
                <?php else: ?>
                    <p class="auth-prompt-inline">
                        Please <a href="../../login.php">log in</a> to start a discussion.
                    </p>
                <?php endif; ?>
            </header>

            <!-- Search Bar -->
            <div class="search-section">
                <form id="searchForm" class="search-form">
                    <input type="text" name="search" placeholder="Search threads..." value="<?php echo htmlspecialchars($search); ?>" aria-label="Search threads">
                    <button type="submit" aria-label="Search">
                        <i class="fas fa-search"></i>
                    </button>
                </form>
            </div>

            <!-- Threads List -->
            <section class="threads-section">
                <div class="threads-list" id="threadsList">
                    <?php if (empty($threads)): ?>
                        <div class="empty-state">
                            <i class="fas fa-comments empty-icon"></i>
                            <h3>No threads yet</h3>
                            <p>Be the first to start a conversation!</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($threads as $thread): ?>
                            <article class="thread-card" data-thread-id="<?php echo $thread['threadId']; ?>">
                                <div class="thread-header">
                                    <div class="author-info">
                                        <img src="<?php echo htmlspecialchars($thread['avatar'] ?? '../img/default-image.jpg'); ?>" 
                                             alt="<?php echo htmlspecialchars($thread['first_name'] . ' ' . $thread['second_name']); ?>">
                                        <div class="author-meta">
                                            <a href="../pages/author.php?userId=<?php echo $thread['authorId']; ?>" class="author-name">
                                                <?php echo htmlspecialchars($thread['first_name'] . ' ' . $thread['second_name']); ?>
                                            </a>
                                            <time class="thread-date">
                                                <?php echo date('M j, Y \a\t g:i A', strtotime($thread['createdAt'])); ?>
                                            </time>
                                        </div>
                                    </div>
                                    <div class="thread-actions">
                                        <button class="upvote-btn <?php echo $thread['userVoted'] ? 'voted' : ''; ?>" aria-label="<?php echo $thread['userVoted'] ? 'Unvote' : 'Upvote'; ?>">
                                            <i class="fas fa-arrow-up"></i>
                                            <span class="vote-count"><?php echo number_format($thread['upvotes']); ?></span>
                                        </button>
                                        <button class="share-btn" aria-label="Share thread">
                                            <i class="fas fa-share-alt"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="thread-body">
                                    <h3>
                                        <a href="thread.php?threadId=<?php echo $thread['threadId']; ?>" class="thread-title">
                                            <?php echo htmlspecialchars($thread['title']); ?>
                                        </a>
                                    </h3>
                                    <p class="thread-preview">
                                        <?php echo htmlspecialchars(substr(strip_tags($thread['content']), 0, 160)) . '...'; ?>
                                    </p>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="loading-spinner" id="loadingSpinner" style="display: none;">
                    <i class="fas fa-spinner fa-spin"></i> Loading more threads...
                </div>
            </section>
        </div>
    </main>

    <!-- Create Thread Modal -->
    <?php if ($userId): ?>
    <div id="createThreadModal" class="modal" role="dialog" aria-labelledby="modalTitle" aria-hidden="true">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Create a New Thread</h2>
                <button class="close-modal" aria-label="Close modal">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <form id="createThreadForm" class="create-thread-form">
                <div class="form-group">
                    <label for="threadTitle">Thread Title</label>
                    <input type="text" id="threadTitle" name="title" placeholder="Enter a clear, descriptive title" required maxlength="120">
                </div>
                <div class="form-group">
                    <label for="threadContent">Your Message</label>
                    <textarea id="threadContent" name="content" placeholder="Share your thoughts..." required rows="6" maxlength="2000"></textarea>
                    <button type="button" class="preview-btn" id="previewBtn">Preview</button>
                </div>
                <div class="reply-preview" id="replyPreview" style="display: none;"></div>
                <div class="modal-actions">
                    <button type="submit" class="submit-btn">
                        <span>Post Thread</span>
                        <i class="fas fa-paper-plane"></i>
                    </button>
                    <button type="button" class="cancel-btn close-modal">Cancel</button>
                </div>
            </form>
            <div class="form-status"></div>
        </div>
    </div>
    <?php endif; ?>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script src="../js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('createThreadModal');
            const openBtn = document.getElementById('openCreateModal');
            const closeBtns = document.querySelectorAll('.close-modal');
            const form = document.getElementById('createThreadForm');
            const previewBtn = document.getElementById('previewBtn');
            const previewDiv = document.getElementById('replyPreview');
            const status = document.querySelector('.form-status');
            const threadsList = document.getElementById('threadsList');
            const loadingSpinner = document.getElementById('loadingSpinner');
            let offset = <?php echo count($threads); ?>;
            let isLoading = false;

            // Open Modal
            if (openBtn) {
                openBtn.addEventListener('click', () => {
                    modal.style.display = 'flex';
                    modal.setAttribute('aria-hidden', 'false');
                    document.body.style.overflow = 'hidden';
                    document.getElementById('threadTitle').focus();
                });
            }

            // Close Modal
            closeBtns.forEach(btn => {
                btn.addEventListener('click', closeModal);
            });

            function closeModal() {
                modal.style.display = 'none';
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
                form.reset();
                previewDiv.style.display = 'none';
                clearStatus();
            }

            // Close on backdrop click
            modal.addEventListener('click', (e) => {
                if (e.target === modal) closeModal();
            });

            // ESC key
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && modal.getAttribute('aria-hidden') === 'false') {
                    closeModal();
                }
            });

            // Search Form
            const searchForm = document.getElementById('searchForm');
            searchForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const query = this.querySelector('input[name="search"]').value.trim();
                window.location.href = `forum.php?search=${encodeURIComponent(query)}`;
            });

            // Thread Creation
            if (form) {
                form.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    clearStatus();

                    const formData = new FormData(form);
                    const payload = Object.fromEntries(formData);

                    try {
                        const res = await fetch('../../api/create_thread.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload)
                        });
                        const data = await res.json();

                        if (data.success) {
                            showStatus('Thread created successfully!', 'success');
                            setTimeout(() => {
                                closeModal();
                                prependThread(data.thread);
                            }, 800);
                        } else {
                            showStatus(data.error || 'Failed to create thread.', 'error');
                        }
                    } catch (err) {
                        showStatus('Network error. Please try again.', 'error');
                    }
                });

                // Reply Preview
                if (previewBtn) {
                    previewBtn.addEventListener('click', function() {
                        const content = form.querySelector('textarea[name="content"]').value;
                        if (content.trim()) {
                            previewDiv.innerHTML = `<div class="preview-content">${content.replace(/\n/g, '<br>')}</div>`;
                            previewDiv.style.display = 'block';
                        } else {
                            previewDiv.style.display = 'none';
                        }
                    });
                }
            }

            function showStatus(msg, type) {
                status.innerHTML = `<p class="${type}">${msg}</p>`;
                setTimeout(() => status.innerHTML = '', 5000);
            }

            function clearStatus() {
                status.innerHTML = '';
            }

            function prependThread(thread) {
                const article = document.createElement('article');
                article.className = 'thread-card';
                article.dataset.threadId = thread.threadId;
                article.innerHTML = `
                    <div class="thread-header">
                        <div class="author-info">
                            <img src="${thread.avatar || '../img/default-image.jpg'}" alt="${thread.first_name} ${thread.second_name}">
                            <div class="author-meta">
                                <a href="../pages/author.php?userId=${thread.authorId}" class="author-name">
                                    ${thread.first_name} ${thread.second_name}
                                </a>
                                <time class="thread-date">Just now</time>
                            </div>
                        </div>
                        <div class="thread-actions">
                            <button class="upvote-btn ${thread.userVoted ? 'voted' : ''}" aria-label="${thread.userVoted ? 'Unvote' : 'Upvote'}">
                                <i class="fas fa-arrow-up"></i>
                                <span class="vote-count">${thread.upvotes || 0}</span>
                            </button>
                            <button class="share-btn" aria-label="Share thread">
                                <i class="fas fa-share-alt"></i>
                            </button>
                        </div>
                    </div>
                    <div class="thread-body">
                        <h3><a href="thread.php?threadId=${thread.threadId}" class="thread-title">${thread.title}</a></h3>
                        <p class="thread-preview">${thread.content.substring(0, 160)}...</p>
                    </div>
                `;
                threadsList.prepend(article);
            }

            // Infinite Scroll
            window.addEventListener('scroll', () => {
                if (isLoading || offset === 0) return;
                if (window.innerHeight + window.scrollY >= document.body.offsetHeight - 300) {
                    loadMoreThreads();
                }
            });

            async function loadMoreThreads() {
                isLoading = true;
                loadingSpinner.style.display = 'block';

                try {
                    const search = new URLSearchParams(window.location.search).get('search') || '';
                    const res = await fetch(`../../api/forum_threads.php?offset=${offset}&search=${encodeURIComponent(search)}`);
                    const data = await res.json();

                    if (data.threads && data.threads.length > 0) {
                        data.threads.forEach(thread => {
                            const article = document.createElement('article');
                            article.className = 'thread-card';
                            article.innerHTML = `
                                <div class="thread-header">
                                    <div class="author-info">
                                        <img src="${thread.avatar || '../img/default-image.jpg'}" alt="${thread.first_name} ${thread.second_name}">
                                        <div class="author-meta">
                                            <a href="../pages/author.php?userId=${thread.authorId}" class="author-name">
                                                ${thread.first_name} ${thread.second_name}
                                            </a>
                                            <time class="thread-date">${formatDate(thread.createdAt)}</time>
                                        </div>
                                    </div>
                                    <div class="thread-actions">
                                        <button class="upvote-btn ${thread.userVoted ? 'voted' : ''}" aria-label="${thread.userVoted ? 'Unvote' : 'Upvote'}">
                                            <i class="fas fa-arrow-up"></i>
                                            <span class="vote-count">${thread.upvotes || 0}</span>
                                        </button>
                                        <button class="share-btn" aria-label="Share thread">
                                            <i class="fas fa-share-alt"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="thread-body">
                                    <h3><a href="thread.php?threadId=${thread.threadId}" class="thread-title">${thread.title}</a></h3>
                                    <p class="thread-preview">${thread.content.substring(0, 160)}...</p>
                                </div>
                            `;
                            threadsList.appendChild(article);
                        });
                        offset += data.threads.length;
                    } else {
                        offset = 0;
                    }
                } catch (err) {
                    console.error(err);
                } finally {
                    isLoading = false;
                    loadingSpinner.style.display = 'none';
                }
            }

            function formatDate(dateStr) {
                const date = new Date(dateStr);
                const now = new Date();
                const diff = now - date;
                if (diff < 60000) return 'Just now';
                if (diff < 3600000) return Math.floor(diff / 60000) + ' min ago';
                if (diff < 86400000) return Math.floor(diff / 3600000) + ' hr ago';
                return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
            }

            // Upvote System
            document.addEventListener('click', function(e) {
                if (e.target.closest('.upvote-btn')) {
                    const btn = e.target.closest('.upvote-btn');
                    const threadId = btn.closest('.thread-card').dataset.threadId;
                    const action = btn.classList.contains('voted') ? 'unvote' : 'upvote';

                    fetch('../../api/thread_vote.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ threadId, action })
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            btn.classList.toggle('voted', data.voted);
                            btn.querySelector('.vote-count').textContent = data.upvotes;
                            btn.setAttribute('aria-label', data.voted ? 'Unvote' : 'Upvote');
                        } else {
                            alert(data.error || 'Vote failed.');
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        alert('Network error.');
                    });
                }
            });

            // Share Modal
            document.addEventListener('click', function (e) {
                if (e.target.closest('.share-btn')) {
                    const btn = e.target.closest('.share-btn');
                    const card = btn.closest('.thread-card');
                    const link = card.querySelector('.thread-title').href;
                    const title = card.querySelector('.thread-title').textContent;

                    if (navigator.share) {
                        navigator.share({ title, url: link }).catch(() => {});
                        return;
                    }

                    const modal = document.createElement('div');
                    modal.className = 'share-modal';
                    modal.innerHTML = `
                        <div class="share-modal-content">
                            <span class="close">&times;</span>
                            <h3>Share Thread</h3>
                            <a href="https://twitter.com/intent/tweet?url=${encodeURIComponent(link)}&text=${encodeURIComponent(title)}" target="_blank">
                                <i class="fab fa-x-twitter"></i> Twitter
                            </a>
                            <a href="https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(link)}" target="_blank">
                                <i class="fab fa-facebook-f"></i> Facebook
                            </a>
                            <button class="copy-link">Copy Link</button>
                        </div>
                    `;
                    document.body.appendChild(modal);

                    modal.querySelector('.close').onclick = () => modal.remove();
                    modal.querySelector('.copy-link').onclick = () => {
                        navigator.clipboard.writeText(link).then(() => alert('Link copied!'));
                    };

                    document.addEventListener('click', function handler(ev) {
                        if (!modal.contains(ev.target) && !btn.contains(ev.target)) {
                            modal.remove();
                            document.removeEventListener('click', handler);
                        }
                    });
                }
            });

            // Notification Polling (every 5s for new replies/upvotes)
            let notificationInterval;
            function startNotifications() {
                if (!<?php echo $userId ? $userId : 'null'; ?>) return;
                notificationInterval = setInterval(async () => {
                    try {
                        const res = await fetch('../../api/forum_notifications.php');
                        const data = await res.json();
                        if (data.unread > 0) {
                            // Update bell icon in header (assume #notificationBell exists)
                            const bell = document.getElementById('notificationBell');
                            if (bell) {
                                bell.querySelector('.badge').textContent = data.unread;
                                bell.classList.add('has-notifications');
                            }
                        }
                    } catch (err) {
                        console.error('Notification poll error:', err);
                    }
                }, 5000);
            }
            startNotifications();
        });
    </script>
</body>
</html>