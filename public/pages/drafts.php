<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

if (!isset($_SESSION['user'])) {
    header("Location: ../../login.php");
    exit;
}

$userId = $_SESSION['user']['userId'];

// Handle draft deletion
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $postId = (int)($_POST['postId'] ?? 0);
    if ($postId) {
        $stmt = $conn->prepare("DELETE FROM posts WHERE postId = ? AND userId = ? AND status = 'draft'");
        $stmt->bind_param('ii', $postId, $userId);
        if ($stmt->execute()) {
            $message = ['text' => 'Draft deleted successfully.', 'type' => 'success'];
        } else {
            $message = ['text' => 'Failed to delete draft.', 'type' => 'error'];
        }
        $stmt->close();
    }
}

// Fetch drafts
$sql = "SELECT p.postId, p.title, p.createdAt, c.name AS category, p.image, p.content
        FROM posts p 
        JOIN categories c ON p.categoryId = c.categoryId 
        WHERE p.userId = ? AND p.status = 'draft' 
        ORDER BY p.createdAt DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$drafts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Drafts - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/drafts.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>

    <main class="drafts-page">
        <div class="container">
            <header class="drafts-header">
                <h1>My Drafts</h1>
                <p class="subtitle">Your unpublished ideas, ready to be shaped.</p>
            </header>

            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message['type']; ?>" role="alert">
                    <?php echo htmlspecialchars($message['text']); ?>
                </div>
            <?php endif; ?>

            <?php if (empty($drafts)): ?>
                <div class="empty-state">
                    <i class="fas fa-file-alt empty-icon"></i>
                    <h3>No drafts yet</h3>
                    <p>Start writing and save your ideas for later.</p>
                    <a href="../pages/create_post.php" class="create-btn">
                        <i class="fas fa-plus"></i> New Post
                    </a>
                </div>
            <?php else: ?>
                <div class="drafts-grid">
                    <?php foreach ($drafts as $draft): ?>
                        <article class="draft-card" data-post-id="<?php echo $draft['postId']; ?>">
                            <div class="draft-image-wrapper">
                                <img src="<?php echo htmlspecialchars($draft['image'] ?? '../img/default-image.jpg'); ?>" 
                                     alt="Draft thumbnail" class="draft-image">
                                <div class="image-overlay">
                                    <span class="category-tag"><?php echo htmlspecialchars($draft['category']); ?></span>
                                </div>
                            </div>
                            <div class="draft-content">
                                <h3 class="draft-title">
                                    <?php echo htmlspecialchars($draft['title'] ?: 'Untitled Draft'); ?>
                                </h3>
                                <p class="draft-preview">
                                    <?php echo htmlspecialchars(substr(strip_tags($draft['content']), 0, 100)) . (strlen(strip_tags($draft['content'])) > 100 ? '...' : ''); ?>
                                </p>
                                <div class="draft-meta">
                                    <time datetime="<?php echo $draft['createdAt']; ?>">
                                        <i class="fas fa-calendar-alt"></i>
                                        <?php echo date('M j, Y \a\t g:i A', strtotime($draft['createdAt'])); ?>
                                    </time>
                                </div>
                            </div>
                            <div class="draft-actions">
                                <a href="../pages/edit_draft.php?postId=<?php echo $draft['postId']; ?>" class="action-btn edit-btn" aria-label="Edit draft">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <button class="action-btn delete-btn" aria-label="Delete draft" data-post-id="<?php echo $draft['postId']; ?>">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal" role="dialog" aria-labelledby="modalTitle" aria-hidden="true">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Delete Draft?</h2>
                <button class="close-modal" aria-label="Close modal">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <p>This action <strong>cannot be undone</strong>. Are you sure you want to permanently delete this draft?</p>
            </div>
            <div class="modal-actions">
                <form id="deleteForm" method="post">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="postId" id="deletePostId" value="">
                    <button type="submit" class="submit-btn danger">
                        <i class="fas fa-trash"></i> Delete
                    </button>
                </form>
                <button type="button" class="cancel-btn close-modal">Cancel</button>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('deleteModal');
            const deleteBtns = document.querySelectorAll('.delete-btn');
            const closeBtns = document.querySelectorAll('.close-modal');
            const deleteForm = document.getElementById('deleteForm');
            const postIdInput = document.getElementById('deletePostId');

            // Open Modal
            deleteBtns.forEach(btn => {
                btn.addEventListener('click', function () {
                    const postId = this.dataset.postId;
                    postIdInput.value = postId;
                    modal.style.display = 'flex';
                    modal.setAttribute('aria-hidden', 'false');
                    document.body.style.overflow = 'hidden';
                });
            });

            // Close Modal
            closeBtns.forEach(btn => {
                btn.addEventListener('click', closeModal);
            });

            function closeModal() {
                modal.style.display = 'none';
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
                postIdInput.value = '';
            }

            // Close on backdrop
            modal.addEventListener('click', (e) => {
                if (e.target === modal) closeModal();
            });

            // ESC key
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && modal.getAttribute('aria-hidden') === 'false') {
                    closeModal();
                }
            });

            // Auto-dismiss alerts
            document.querySelectorAll('.alert').forEach(alert => {
                setTimeout(() => {
                    alert.style.opacity = '0';
                    setTimeout(() => alert.remove(), 300);
                }, 4000);
            });
        });
    </script>
</body>
</html>