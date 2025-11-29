<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

if (!isset($_SESSION['user'])) {
    header("Location: ../../login.php");
    exit;
}

$userId = $_SESSION['user']['userId'];
$postId = $_GET['postId'] ?? null;

if (!$postId) {
    header("Location: ../pages/drafts.php");
    exit;
}

// Fetch the draft
$stmt = $conn->prepare("SELECT title, content, categoryId, image FROM posts WHERE postId = ? AND userId = ? AND status = 'draft'");
$stmt->bind_param('ii', $postId, $userId);
$stmt->execute();
$draft = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$draft) {
    header("Location: ../pages/drafts.php?message=Draft not found or access denied.");
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $_POST['title'] ?? '';
    $content = $_POST['content'] ?? '';
    $categoryId = $_POST['categoryId'] ?? null;
    $image = $_FILES['image'] ?? null;
    $action = $_POST['action'] ?? 'save'; // 'save' for draft, 'submit' for review

    $errors = [];
    if (empty($title) && $action === 'submit') $errors[] = "Title is required.";
    if (empty($content) && $action === 'submit') $errors[] = "Content is required.";
    if (!$categoryId && $action === 'submit') $errors[] = "Category is required.";

    $imagePath = $draft['image'];
    if ($image && $image['error'] === UPLOAD_ERR_OK) {
        $imageName = uniqid() . '_' . basename($image['name']);
        $targetDir = __DIR__ . '/../../public/uploads/';
        $targetFile = $targetDir . $imageName;
        if (!move_uploaded_file($image['tmp_name'], $targetFile)) {
            $errors[] = "Failed to upload image.";
        } else {
            $imagePath = '/public/uploads/' . $imageName;
            // Optionally delete the old image if it exists
            if ($draft['image'] && file_exists(__DIR__ . '/../../public' . $draft['image'])) {
                unlink(__DIR__ . '/../../public' . $draft['image']);
            }
        }
    }

    if (empty($errors)) {
        $status = ($action === 'save') ? 'draft' : 'pending';
        $stmt = $conn->prepare("UPDATE posts SET title = ?, content = ?, categoryId = ?, image = ?, status = ? WHERE postId = ? AND userId = ?");
        $stmt->bind_param('ssissi', $title, $content, $categoryId, $imagePath, $status, $postId, $userId);
        if ($stmt->execute()) {
            $message = ($action === 'save') ? 'Draft updated successfully.' : 'Draft submitted for review.';
            header("Location: ../pages/drafts.php?message=" . urlencode($message));
            exit;
        } else {
            $errors[] = "Failed to update draft.";
        }
        $stmt->close();
    }
}

// Fetch categories for the dropdown
$categories = $conn->query("SELECT categoryId, name FROM categories ORDER BY name");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Draft - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="/public/css/style.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
    <script src="https://kit.fontawesome.com/f7fe673b99.js" crossorigin="anonymous"></script>

    <!-- CKEditor 5 CDN -->
    <script src="https://cdn.ckeditor.com/ckeditor5/41.0.0/classic/ckeditor.js"></script>

    <style>
        .edit-draft-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
            display: flex;
            gap: 20px;
        }

        .edit-draft-container h1 {
            font-size: 1.8em;
            color: var(--bold-gray-color);
            margin-bottom: 20px;
            text-align: center;
        }

        .error-messages {
            background: var(--red);
            color: #fff;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 20px;
        }

        .error-messages p {
            margin: 0;
        }

        .draft-form, .preview-panel {
            flex: 1;
        }

        .draft-form {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .form-group label {
            font-weight: 500;
            color: var(--gray-color);
        }

        .form-group input,
        .form-group select {
            padding: 10px;
            border: 1px solid var(--border-color);
            border-radius: 5px;
            font-size: 1em;
            width: 100%;
        }

        .form-group .image-preview {
            margin-top: 10px;
            max-width: 300px;
            max-height: 200px;
            object-fit: cover;
            display: <?php echo $draft['image'] ? 'block' : 'none'; ?>;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 150px;
        }

        .form-group input[type="file"] {
            padding: 5px;
        }

        .button-group {
            display: flex;
            gap: 10px;
        }

        .submit-btn, .save-btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1.1em;
            transition: background 0.3s;
        }

        .submit-btn {
            background: var(--primary-color);
            color: #fff;
        }

        .submit-btn:hover {
            background: #0056b3;
        }

        .save-btn {
            background: var(--gray-color);
            color: #fff;
        }

        .save-btn:hover {
            background: #5a6268;
        }

        .preview-panel {
            border-left: 1px solid var(--border-color);
            padding-left: 20px;
        }

        .preview-panel h3 {
            font-size: 1.5em;
            margin-bottom: 10px;
        }

        .preview-content {
            border: 1px solid var(--border-color);
            padding: 10px;
            border-radius: 5px;
            min-height: 300px;
        }

        @media (max-width: 767px) {
            .edit-draft-container {
                flex-direction: column;
                padding: 15px;
            }
            .preview-panel {
                border-left: none;
                border-top: 1px solid var(--border-color);
                padding-left: 0;
                padding-top: 20px;
            }
            .form-group input,
            .form-group textarea,
            .form-group select {
                font-size: 0.9em;
            }
            .submit-btn, .save-btn {
                font-size: 1em;
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>

    <main>
        <div class="edit-draft-container">
            <div class="draft-form">
                <h1>Edit Draft</h1>
                <?php if (!empty($errors)): ?>
                    <div class="error-messages">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <form action="" method="post" enctype="multipart/form-data" class="draft-form">
                    <input type="hidden" name="postId" value="<?php echo $postId; ?>">
                    <div class="form-group">
                        <label for="title">Title *</label>
                        <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($draft['title'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="content">Content *</label>
                        <textarea id="content" name="content" rows="5" required><?php echo htmlspecialchars($draft['content'] ?? ''); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="categoryId">Category *</label>
                        <select id="categoryId" name="categoryId" required>
                            <?php while ($category = $categories->fetch_assoc()): ?>
                                <option value="<?php echo $category['categoryId']; ?>" <?php echo $category['categoryId'] == $draft['categoryId'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category['name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="image">Image (Optional)</label>
                        <input type="file" id="image" name="image" accept="image/*" onchange="previewImage(event)">
                        <img id="imagePreview" src="<?php echo htmlspecialchars($draft['image'] ? '/public' . $draft['image'] : '../public/img/default-image.jpg'); ?>" alt="Image Preview" class="image-preview">
                    </div>
                    <div class="button-group">
                        <button type="submit" name="action" value="submit" class="submit-btn">Submit for Review</button>
                        <button type="submit" name="action" value="save" class="save-btn">Save Draft</button>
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
        </div>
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
                // Initial update
                updatePreview(editor.getData());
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
                preview.src = '<?php echo htmlspecialchars($draft['image'] ? '/public' . $draft['image'] : '../public/img/default-image.jpg'); ?>';
                preview.style.display = '<?php echo $draft['image'] ? 'block' : 'none'; ?>';
                updatePreviewImage('<?php echo htmlspecialchars($draft['image'] ? '/public' . $draft['image'] : ''); ?>');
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

        // Form Validation
        document.querySelector('.draft-form').addEventListener('submit', function(e) {
            const title = document.getElementById('title').value.trim();
            const content = ClassicEditor.instances['content'].getData().trim();
            const action = this.querySelector('button[type="submit"]:focus')?.value || 'save';

            if (action === 'submit' && (!title || !content)) {
                e.preventDefault();
                alert('Title and content are required for submission.');
            }
        });

        // Initial Preview
        updatePreview('<?php echo htmlspecialchars($draft['content'] ?? ''); ?>');
        updatePreviewImage('<?php echo htmlspecialchars($draft['image'] ? '/public' . $draft['image'] : ''); ?>');
    </script>
</body>
</html>
<?php $conn->close(); ?>