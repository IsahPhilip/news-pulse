<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

$threadId = isset($_GET['threadId']) ? (int)$_GET['threadId'] : 0;
$userId = $_SESSION['user']['userId'] ?? 0;

if (!$threadId) {
    header('Location: forum.php');
    exit;
}

// Fetch Thread
$thread_sql = "SELECT t.threadId, t.title, t.content, t.createdAt, u.first_name, u.second_name, u.avatar
               FROM threads t 
               JOIN users u ON t.userId = u.userId 
               WHERE t.threadId = ?";
$stmt = $conn->prepare($thread_sql);
$stmt->bind_param('i', $threadId);
$stmt->execute();
$thread_result = $stmt->get_result();
$thread = $thread_result->fetch_assoc();
$stmt->close();

if (!$thread) {
    header('Location: forum.php');
    exit;
}

// Fetch Replies
$replies_sql = "SELECT r.replyId, r.content, r.createdAt, u.first_name, u.second_name, u.avatar
                FROM thread_replies r 
                JOIN users u ON r.userId = u.userId 
                WHERE r.threadId = ? 
                ORDER BY r.createdAt ASC";
$stmt = $conn->prepare($replies_sql);
$stmt->bind_param('i', $threadId);
$stmt->execute();
$replies_result = $stmt->get_result();
$replies = [];
while ($reply = $replies_result->fetch_assoc()) {
    $replies[] = $reply;
}
$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($thread['title'] ?? 'Thread'); ?> - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/index.css">
    <script src="https://kit.fontawesome.com/f7fe673b99.js" crossorigin="anonymous"></script>
</head>
<body>
    <?php include __DIR__ . '/../../public/components/header.php'; ?>

    <main>
        <section class="thread-page">
            <h1><?php echo htmlspecialchars($thread['title']); ?></h1>
            <div class="thread-container">
                <div class="thread-details">
                    <div class="author-info">
                        <img src="<?php echo htmlspecialchars($thread['avatar'] ?? '../img/default-image.jpg'); ?>" alt="Author avatar: <?php echo htmlspecialchars($thread['first_name'] . ' ' . $thread['second_name']); ?>">
                        <span><?php echo htmlspecialchars($thread['first_name'] . ' ' . $thread['second_name']); ?></span>
                    </div>
                    <div class="thread-content">
                        <p><?php echo htmlspecialchars($thread['content']); ?></p>
                    </div>
                    <div class="thread-meta">
                        <span><?php echo date('M d, Y, H:i', strtotime($thread['createdAt'])); ?></span>
                        <button class="share" aria-label="Share this thread"><i class="fa-solid fa-arrow-up-from-bracket"></i></button>
                    </div>
                </div>
                <div class="replies-section">
                    <h2>Replies (<?php echo count($replies); ?>)</h2>
                    <?php if (isset($_SESSION['user'])): ?>
                        <div class="create-reply">
                            <h3>Add a Reply</h3>
                            <form action="../api/create_reply.php" method="post">
                                <input type="hidden" name="threadId" value="<?php echo $threadId; ?>">
                                <textarea name="content" placeholder="Your reply..." required aria-label="Reply content"></textarea>
                                <button type="submit" aria-label="Post reply">Post Reply</button>
                            </form>
                        </div>
                    <?php else: ?>
                        <p class="not-available">Please <a href="../../login.php" aria-label="Log in to post a reply">log in</a> to post a reply.</p>
                    <?php endif; ?>
                    <div class="replies-list">
                        <?php if (empty($replies)): ?>
                            <p class="not-available">No replies yet. Be the first to comment!</p>
                        <?php else: ?>
                            <?php foreach ($replies as $reply): ?>
                                <div class="reply" aria-label="Reply by <?php echo htmlspecialchars($reply['first_name'] . ' ' . $reply['second_name']); ?>">
                                    <div class="author-info">
                                        <img src="<?php echo htmlspecialchars($reply['avatar'] ?? '../img/default-image.jpg'); ?>" alt="Author avatar: <?php echo htmlspecialchars($reply['first_name'] . ' ' . $reply['second_name']); ?>">
                                        <span><?php echo htmlspecialchars($reply['first_name'] . ' ' . $reply['second_name']); ?></span>
                                    </div>
                                    <div class="reply-content">
                                        <p><?php echo htmlspecialchars($reply['content']); ?></p>
                                    </div>
                                    <div class="reply-meta">
                                        <span><?php echo date('M d, Y, H:i', strtotime($reply['createdAt'])); ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <div class="search-bar-modal"></div>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script src="../js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Share Functionality
            const shareButton = document.querySelector('.share');
            if (shareButton) {
                shareButton.addEventListener('click', function(e) {
                    e.preventDefault();
                    const threadLink = window.location.href;
                    const threadTitle = document.querySelector('h1').textContent;
                    if (navigator.share) {
                        navigator.share({
                            title: threadTitle,
                            url: threadLink
                        }).catch(error => console.error('Share error:', error));
                    } else {
                        const shareModal = document.createElement('div');
                        shareModal.className = 'share-modal';
                        shareModal.innerHTML = `
                            <div class="share-modal-content">
                                <span class="close-share" aria-label="Close share modal">&times;</span>
                                <h3>Share this thread</h3>
                                <a href="https://twitter.com/intent/tweet?url=${encodeURIComponent(threadLink)}&text=${encodeURIComponent(threadTitle)}" target="_blank" aria-label="Share on Twitter"><i class="fa-brands fa-x-twitter"></i> Twitter</a>
                                <a href="https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(threadLink)}" target="_blank" aria-label="Share on Facebook"><i class="fa-brands fa-facebook-f"></i> Facebook</a>
                                <button onclick="navigator.clipboard.writeText('${threadLink}').then(() => alert('Link copied!'))" aria-label="Copy thread link">Copy Link</button>
                            </div>
                        `;
                        document.body.appendChild(shareModal);
                        shareModal.querySelector('.close-share').addEventListener('click', () => shareModal.remove());
                        document.addEventListener('click', function handler(e) {
                            if (!shareModal.contains(e.target) && !shareButton.contains(e.target)) {
                                shareModal.remove();
                                document.removeEventListener('click', handler);
                            }
                        });
                    }
                });
            }

            // Reply Form Submission
            const replyForm = document.querySelector('.create-reply form');
            if (replyForm) {
                replyForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const formData = new FormData(this);
                    fetch('../api/create_reply.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            window.location.reload(); // Refresh to show new reply
                        } else {
                            alert('Failed to post reply: ' + (data.error || 'Unknown error'));
                        }
                    })
                    .catch(error => {
                        console.error('Reply error:', error);
                        alert('An error occurred while posting the reply.');
                    });
                });
            }
        });
    </script>
</body>
</html>