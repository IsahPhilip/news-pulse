<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

if (!isset($_SESSION['user'])) {
    header("Location: ../../index.php");
    exit;
}

$userId = $_SESSION['user']['userId'];
$postId = $_GET['postId'] ?? null;

if (!$postId) {
    header("Location: ../../index.php");
    exit;
}

// Fetch existing post
$stmt = $conn->prepare("SELECT title, content, categoryId, image, status FROM posts WHERE postId = ? AND userId = ?");
$stmt->bind_param('ii', $postId, $userId);
$stmt->execute();
$post = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$post) {
    header("Location: ../../index.php?message=" . urlencode("Post not found or unauthorized."));
    exit;
}

$categories = $conn->query("SELECT categoryId, name FROM categories ORDER BY name");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $categoryId = $_POST['categoryId'] ?? null;
    $image = $_FILES['image'] ?? null;
    $deleteImage = isset($_POST['deleteImage']) ? true : false;
    $action = $_POST['action'] ?? 'submit'; // 'submit' or 'draft'

    $errors = [];

    // Robust Validation
    $maxTitleLength = 200;
    $maxContentLength = 10000;
    $maxImageSize = 5 * 1024 * 1024; // 5MB
    $allowedImageTypes = ['image/jpeg', 'image/png', 'image/gif'];

    if (empty($title) && $action === 'submit') {
        $errors[] = "Title is required.";
    } elseif (strlen($title) > $maxTitleLength) {
        $errors[] = "Title must not exceed $maxTitleLength characters.";
    }

    if (empty($content) && $action === 'submit') {
        $errors[] = "Content is required.";
    } elseif (strlen($content) > $maxContentLength) {
        $errors[] = "Content must not exceed $maxContentLength characters.";
    }

    if (!$categoryId && $action === 'submit') {
        $errors[] = "Category is required.";
    }

    if ($image && $image['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($image['error'] !== UPLOAD_ERR_OK) {
            $errors[] = "Error uploading image.";
        } elseif ($image['size'] > $maxImageSize) {
            $errors[] = "Image size must not exceed 5MB.";
        } elseif (!in_array($image['type'], $allowedImageTypes)) {
            $errors[] = "Only JPEG, PNG, and GIF images are allowed.";
        }
    }

    if (empty($errors)) {
        $imagePath = $post['image']; // Default to existing image
        if ($deleteImage && $post['image']) {
            if (file_exists(__DIR__ . '/../../public' . $post['image'])) {
                unlink(__DIR__ . '/../../public' . $post['image']);
            }
            $imagePath = null; // Remove image
        } elseif ($image && $image['error'] === UPLOAD_ERR_OK) {
            $imageName = uniqid() . '_' . basename($image['name']);
            $targetDir = __DIR__ . '/../../public/uploads/';
            $targetFile = $targetDir . $imageName;
            if (!move_uploaded_file($image['tmp_name'], $targetFile)) {
                $errors[] = "Failed to upload image.";
            } else {
                $imagePath = '/public/uploads/' . $imageName;
                // Delete old image if it exists
                if ($post['image'] && file_exists(__DIR__ . '/../../public' . $post['image'])) {
                    unlink(__DIR__ . '/../../public' . $post['image']);
                }
            }
        }

        if (empty($errors)) {
            $status = ($action === 'draft') ? 'draft' : 'pending';
            $stmt = $conn->prepare("UPDATE posts SET title = ?, content = ?, categoryId = ?, image = ?, status = ? WHERE postId = ? AND userId = ?");
            $stmt->bind_param('ssissi', $title, $content, $categoryId, $imagePath, $status, $postId, $userId);
            if ($stmt->execute()) {
                $viewLink = "pages/post.php?postId=" . $postId;
                $message = ($action === 'draft') 
                    ? "Draft updated successfully. <a href='$viewLink'>View Post #$postId</a>"
                    : "Post updated and submitted for review. <a href='$viewLink'>View Post #$postId</a>";
                header("Location: ../../index.php?message=" . urlencode($message));
                exit;
            } else {
                $errors[] = "Failed to update post.";
            }
            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Post - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/create_post.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
    <script src="https://kit.fontawesome.com/f7fe673b99.js" crossorigin="anonymous"></script>
    <script src="https://cdn.ckeditor.com/ckeditor5/41.0.0/classic/ckeditor.js"></script>
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>

    <main>
        <section class="create-post">
            <div class="post-form">
                <h2>Edit Post</h2>
                <?php if (!empty($errors)): ?>
                    <div class="error-messages">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <form action="" method="post" enctype="multipart/form-data" class="post-form">
                    <div class="form-group">
                        <label for="title">Title *</label>
                        <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($post['title'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="content">Content *</label>
                        <textarea id="content" name="content" rows="5" required><?php echo htmlspecialchars($post['content'] ?? ''); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="categoryId">Category *</label>
                        <select id="categoryId" name="categoryId" required>
                            <option value="">Select a category</option>
                            <?php while ($category = $categories->fetch_assoc()): ?>
                                <option value="<?php echo $category['categoryId']; ?>" <?php echo $post['categoryId'] == $category['categoryId'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category['name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Image (Optional)</label>
                        <?php if ($post['image']): ?>
                            <p>Current Image: <img src="<?php echo htmlspecialchars($post['image']); ?>" alt="Current Image" class="current-image-preview" style="max-width: 100px;"></p>
                            <div class="form-group">
                                <input type="checkbox" id="deleteImage" name="deleteImage">
                                <label for="deleteImage">Remove current image</label>
                            </div>
                        <?php endif; ?>
                        <input type="file" id="image" name="image" accept="image/*" onchange="previewImage(event)">
                        <img id="imagePreview" class="image-preview" alt="Image Preview">
                    </div>
                    <div class="button-group">
                        <button type="submit" name="action" value="submit" class="submit-btn">Update and Submit</button>
                        <button type="submit" name="action" value="draft" class="draft-btn">Save as Draft</button>
                    </div>
                </form>
            </div>
            <div class="preview-panel">
                <h3>Preview</h3>
                <div class="preview-content" id="previewContent">
                    <h1 id="previewTitle"></h1>
                    <div id="previewBody"></div>
                    <img id="previewImage" src="" alt="Preview Image" style="max-width: 100%; display: none;">
                </div>
            </div>
        </section>
    </main>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script src="/public/js/main.js"></script>
    <script>
        // Initialize CKEditor
        ClassicEditor
            .create(document.querySelector('#content'), {
                toolbar: ['heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', 'insertTable', 'mediaEmbed', 'undo', 'redo'],
                mediaEmbed: {
                    previewsInData: true
                }
            })
            .then(editor => {
                editor.model.document.on('change:data', () => {
                    updatePreview(editor.getData());
                });
                // Set initial content
                editor.setData('<?php echo htmlspecialchars($post['content'] ?? '', ENT_QUOTES); ?>');
            })
            .catch(error => {
                console.error('CKEditor initialization error:', error);
            });

        // Image Preview
        function previewImage(event) {
            const file = event.target.files[0];
            const preview = document.getElementById('imagePreview');
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                    updatePreviewImage(e.target.result);
                };
                reader.readAsDataURL(file);
            } else {
                preview.style.display = 'none';
                // Revert to current image if no new file and deleteImage is not checked
                const currentImage = document.querySelector('.current-image-preview');
                const deleteImage = document.getElementById('deleteImage');
                updatePreviewImage((!deleteImage || !deleteImage.checked) && currentImage ? currentImage.src : '');
            }
        }

        // Update Preview
        function updatePreview(content) {
            const title = document.getElementById('title').value;
            const previewTitle = document.getElementById('previewTitle');
            const previewBody = document.getElementById('previewBody');
            previewTitle.textContent = title || 'Untitled';
            previewBody.innerHTML = content || '<p>Start writing your content...</p>';
        }

        function updatePreviewImage(src) {
            const previewImage = document.getElementById('previewImage');
            if (src) {
                previewImage.src = src;
                previewImage.style.display = 'block';
            } else {
                previewImage.style.display = 'none';
            }
        }

        // Real-time Title Preview
        document.getElementById('title').addEventListener('input', function() {
            updatePreview(ClassicEditor.instances['content'].getData());
        });

        // Form Validation and Draft Feedback
        document.querySelector('.post-form').addEventListener('submit', function(e) {
            const title = document.getElementById('title').value.trim();
            const content = ClassicEditor.instances['content'].getData().trim();
            const action = this.querySelector('button[type="submit"]:focus')?.value || 'submit';

            if (action === 'submit' && (!title || !content)) {
                e.preventDefault();
                alert('Title and content are required for submission.');
            } else if (action === 'draft') {
                alert('Draft updated successfully.');
            }
        });

        // Initial Preview
        updatePreview('<?php echo htmlspecialchars($post['content'] ?? '', ENT_QUOTES); ?>');
        <?php if ($post['image']): ?>
            updatePreviewImage('<?php echo htmlspecialchars($post['image']); ?>');
        <?php endif; ?>
    </script>
</body>
</html>
<?php $conn->close(); ?>