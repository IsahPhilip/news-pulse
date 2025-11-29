<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

if (!isset($_SESSION['user'])) {
    header("Location: ../../index.php");
    exit;
}

$userId = (int) $_SESSION['user']['userId'];
$categories = $conn->query("SELECT categoryId, name FROM categories ORDER BY name");

$errors = [];

// === Load draft if editing ===
$draft = null;
if (isset($_GET['draftId'])) {
    $draftId = (int)$_GET['draftId'];
    $stmt = $conn->prepare("SELECT title, content, categoryId, image FROM posts WHERE postId = ? AND userId = ? AND status = 'draft'");
    $stmt->bind_param('ii', $draftId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $draft = $result->fetch_assoc();
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ... [same POST logic as before] ...
    // (unchanged for brevity)
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Create Post - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css" />
    <link rel="stylesheet" href="../css/create_post.css" />
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.ckeditor.com/ckeditor5/41.0.0/classic/ckeditor.js"></script>
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>

    <main class="container">
        <div class="grid">
            <section aria-labelledby="createHeading">
                <div class="flex justify-between items-center mb-4">
                    <h2 id="createHeading">Create a New Post</h2>
                    <div id="autoSaveStatus" class="auto-save-status" role="status" aria-live="polite">
                        <i class="status-icon" id="statusIcon"></i>
                        <span id="statusText">All changes saved</span>
                    </div>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="error-messages" role="alert">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form id="postForm" action="" method="post" enctype="multipart/form-data" novalidate>
                    <input type="hidden" id="autoSaveId" name="autoSaveId" value="<?php echo $draft['postId'] ?? ''; ?>">

                    <!-- Form fields (same as before) -->
                    <div class="form-row">
                        <label for="title">Title <span class="text-red-500">*</span></label>
                        <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($draft['title'] ?? $_POST['title'] ?? ''); ?>" placeholder="Enter a compelling headline" required>
                    </div>

                    <div class="form-row">
                        <label for="content">Content <span class="text-red-500">*</span></label>
                        <textarea id="content" name="content"><?php echo htmlspecialchars($draft['content'] ?? $_POST['content'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-row">
                        <label for="categoryId">Category <span class="text-red-500">*</span></label>
                        <select id="categoryId" name="categoryId">
                            <option value="">Select a category</option>
                            <?php
                            $cats = $conn->query("SELECT categoryId, name FROM categories ORDER BY name");
                            while ($category = $cats->fetch_assoc()): ?>
                                <option value="<?php echo (int)$category['categoryId']; ?>" 
                                    <?php echo ($draft['categoryId'] ?? $_POST['categoryId'] ?? '') == $category['categoryId'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category['name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="form-row">
                        <label>Feature Image (optional)</label>
                        <div class="file-upload-wrapper">
                            <label class="file-upload-btn">
                                <i class="fas fa-image"></i> Choose image
                                <input type="file" id="image" name="image" accept="image/*" onchange="previewImage(event)">
                            </label>
                            <div class="thumb-wrap">
                                <div class="image-preview-container" id="imageContainer" style="display: <?php echo ($draft['image'] ?? '') ? 'block' : 'none'; ?>;">
                                    <button type="button" class="btn-remove-image" id="removeImage" onclick="removeImage()" title="Remove image">
                                        <i class="fas fa-times"></i>
                                    </button>
                                    <img id="imagePreview" src="<?php echo htmlspecialchars($draft['image'] ?? ''); ?>" alt="Image Preview">
                                </div>
                                <p id="imageMeta" class="text-sm text-gray-500 mt-2" style="display: <?php echo ($draft['image'] ?? '') ? 'block' : 'none'; ?>;">
                                    <?php if ($draft['image'] ?? false): ?>Auto-saved image<?php endif; ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" name="action" value="submit" class="btn-primary" id="submitBtn">Submit Post</button>
                        <button type="submit" name="action" value="draft" class="btn-ghost">Save Draft</button>
                        <a href="../../index.php" class="btn-light">Cancel</a>
                    </div>
                </form>
            </section>

            <aside aria-label="Live preview">
                <h3>Live Preview</h3>
                <div class="preview-card">
                    <h1 id="previewTitle"><?php echo htmlspecialchars($draft['title'] ?? 'Untitled'); ?></h1>
                    <div id="previewBody"><?php echo $draft['content'] ?? '<p>Start writing your content...</p>'; ?></div>
                    <div class="preview-image-wrap">
                        <img id="previewImage" src="<?php echo htmlspecialchars($draft['image'] ?? ''); ?>" alt="Preview Image" class="<?php echo ($draft['image'] ?? '') ? 'show' : ''; ?>">
                    </div>
                </div>
            </aside>
        </div>
    </main>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script>
        let editorInstance = null;
        let autoSaveTimer = null;
        let isSaving = false;
        let hasUnsavedChanges = false;
        const AUTO_SAVE_INTERVAL = 30000;

        // === Save Status States ===
        const STATUS = {
            SAVED: { icon: 'fa-check-circle', color: '#10b981', text: 'All changes saved' },
            SAVING: { icon: 'fa-spinner fa-spin', color: '#f59e0b', text: 'Saving...' },
            UNSAVED: { icon: 'fa-circle', color: '#ef4444', text: 'Unsaved changes' },
            OFFLINE: { icon: 'fa-exclamation-triangle', color: '#ef4444', text: 'Offline – will save when back online' }
        };

        function updateSaveStatus(state) {
            const icon = document.getElementById('statusIcon');
            const text = document.getElementById('statusText');
            const status = STATUS[state];

            icon.className = `status-icon fas ${status.icon}`;
            icon.style.color = status.color;
            text.textContent = status.text;
            text.style.color = status.color;
        }

        // === Auto-Save API ===
        async function autoSave() {
            if (isSaving || !hasUnsavedChanges) return;
            isSaving = true;
            updateSaveStatus('SAVING');

            const formData = new FormData();
            formData.append('title', document.getElementById('title').value);
            formData.append('content', editorInstance ? editorInstance.getData() : '');
            formData.append('categoryId', document.getElementById('categoryId').value);
            formData.append('autoSaveId', document.getElementById('autoSaveId').value);

            try {
                const res = await fetch('../../api/auto_save_draft.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();

                if (data.success) {
                    document.getElementById('autoSaveId').value = data.draftId;
                    updateSaveStatus('SAVED');
                    hasUnsavedChanges = false;
                    setTimeout(() => {
                        if (!hasUnsavedChanges) updateSaveStatus('SAVED');
                    }, 3000);
                } else {
                    updateSaveStatus('OFFLINE');
                }
            } catch (err) {
                updateSaveStatus('OFFLINE');
            } finally {
                isSaving = false;
            }
        }

        // === Trigger Save on Change ===
        function markUnsaved() {
            if (!hasUnsavedChanges) {
                hasUnsavedChanges = true;
                updateSaveStatus('UNSAVED');
            }
            if (autoSaveTimer) clearInterval(autoSaveTimer);
            autoSaveTimer = setInterval(autoSave, AUTO_SAVE_INTERVAL);
            clearTimeout(window.autoSaveTimeout);
            window.autoSaveTimeout = setTimeout(autoSave, 2000);
        }

        // === Initialize ===
        ClassicEditor
            .create(document.querySelector('#content'), {
                toolbar: ['heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', 'insertTable', 'mediaEmbed', 'undo', 'redo'],
                mediaEmbed: { previewsInData: true }
            })
            .then(editor => {
                editorInstance = editor;
                editor.model.document.on('change:data', markUnsaved);
                updatePreview(editor.getData());
                updateSaveStatus('SAVED');

                // Start auto-save
                autoSaveTimer = setInterval(autoSave, AUTO_SAVE_INTERVAL);
                setTimeout(autoSave, 5000);
            })
            .catch(error => console.error('CKEditor init error:', error));

        ['title', 'categoryId'].forEach(id => {
            document.getElementById(id).addEventListener('input', markUnsaved);
        });

        // === Image Handling ===
        function previewImage(event) {
            const file = event.target.files[0];
            const preview = document.getElementById('imagePreview');
            const previewImg = document.getElementById('previewImage');
            const meta = document.getElementById('imageMeta');
            const removeBtn = document.getElementById('removeImage');
            const container = document.getElementById('imageContainer');

            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    previewImg.src = e.target.result;
                    container.classList.add('show');
                    previewImg.classList.add('show');
                    removeBtn.classList.add('show');
                    meta.classList.add('show');
                    meta.textContent = `${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
                    markUnsaved();
                };
                reader.readAsDataURL(file);
            }
        }

        function removeImage() {
            const fileInput = document.getElementById('image');
            const preview = document.getElementById('imagePreview');
            const previewImg = document.getElementById('previewImage');
            const meta = document.getElementById('imageMeta');
            const removeBtn = document.getElementById('removeImage');
            const container = document.getElementById('imageContainer');

            fileInput.value = '';
            container.classList.remove('show');
            previewImg.classList.remove('show');
            removeBtn.classList.remove('show');
            meta.classList.remove('show');
            preview.src = '';
            previewImg.src = '';
            markUnsaved();
        }

        // === Live Preview ===
        function updatePreview(content) {
            const title = document.getElementById('title').value.trim() || 'Untitled';
            document.getElementById('previewTitle').textContent = title;
            document.getElementById('previewBody').innerHTML = content || '<p>Start writing your content...</p>';
        }

        // === Form Submit ===
        document.getElementById('postForm').addEventListener('submit', function(e) {
            const action = e.submitter?.value || 'submit';
            const title = document.getElementById('title').value.trim();
            const content = editorInstance ? editorInstance.getData().trim() : '';

            if (action === 'submit' && (!title || !content || content === '<p></p>')) {
                e.preventDefault();
                alert('Title and content are required to submit the post.');
            }
        });

        document.getElementById('postForm').addEventListener('submit', function() {
            const btn = document.getElementById('submitBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
            clearInterval(autoSaveTimer);
        });

        // === Warn before leaving ===
        window.addEventListener('beforeunload', function(e) {
            if (hasUnsavedChanges) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        // === Initial State ===
        document.addEventListener('DOMContentLoaded', () => {
            updateSaveStatus('SAVED');
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>