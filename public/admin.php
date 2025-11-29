<?php include '../config/db_connect.php'; session_start(); ?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>NewsPulse - Admin</title><link rel="stylesheet" href="css/styles.css"></head>
<body>
    <header><nav><h1>NewsPulse - Admin</h1><div class="auth-actions"><a href="#" onclick="logout()">Logout</a></div></nav></header>
    <main>
        <h2>Pending Posts</h2>
        <table class="admin-table">
            <thead><tr><th>ID</th><th>Author</th><th>Title</th><th>Content</th><th>Actions</th></tr></thead>
            <tbody>
                <?php
                $sql = "SELECT p.postsTd, p.title, p.content, u.email AS author FROM posts p JOIN users u ON p.userId = u.userId WHERE p.status = 'pending' ORDER BY p.createdAt DESC";
                $result = $conn->query($sql);
                while ($post = $result->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo $post['postsTd']; ?></td>
                        <td><?php echo htmlspecialchars($post['author']); ?></td>
                        <td><?php echo htmlspecialchars($post['title']); ?></td>
                        <td><?php echo htmlspecialchars(substr($post['content'], 0, 50)) . '...'; ?></td>
                        <td><button onclick="approvePost(<?php echo $post['postsTd']; ?>)">Approve</button><button onclick="cancelPost(<?php echo $post['postsTd']; ?>)">Cancel</button></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </main>
    <script src="js/scripts.js"></script>
    <script>
        async function approvePost(postId) {
            await fetch('api/posts.php', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'approve', postId }) });
            location.reload();
        }
        async function cancelPost(postId) {
            await fetch('api/posts.php', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'cancel', postId }) });
            location.reload();
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>