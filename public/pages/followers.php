<?php
include __DIR__ . '/../../config/db_connect.php';
session_start();

$userId = $_GET['userId'] ?? null;
if (!$userId) {
    header("Location: ../../index.php");
    exit;
}

// Fetch author details to verify existence and display name
$authorSql = "SELECT first_name, second_name FROM users WHERE userId = ?";
$stmt = $conn->prepare($authorSql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$author = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$author) {
    header("Location: ../../index.php");
    exit;
}

// Fetch all followers
$followersSql = "SELECT u.userId, u.first_name, u.avatar FROM follows f JOIN users u ON f.followerId = u.userId WHERE f.followedId = ?";
$stmt = $conn->prepare($followersSql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$followers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Followers of <?php echo htmlspecialchars($author['first_name'] . ' ' . $author['second_name']); ?> - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/followers.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>
    <main>
        <div class="container">
            <h2>Followers of <?php echo htmlspecialchars($author['first_name'] . ' ' . $author['second_name']); ?></h2>
            <div class="followers-list">
                <?php if (empty($followers)): ?>
                    <p>No followers yet.</p>
                <?php else: ?>
                    <?php foreach ($followers as $follower): ?>
                        <div class="follower">
                            <a href="../pages/author.php?userId=<?php echo $follower['userId']; ?>">
                                <img src="<?php echo htmlspecialchars($follower['avatar'] ?? '../img/default-image.jpg'); ?>" alt="Follower image" class="follower-image">
                            </a>
                            <h4 class="follower-name"><?php echo htmlspecialchars($follower['first_name']); ?></h4>
                            <?php if (isset($_SESSION['user']['userId'])): ?>
                                <button class="message-btn" data-user-id="<?php echo $follower['userId']; ?>"><i class="fa-solid fa-message"></i></button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../components/footer.php'; ?>
    <script src="../js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const messageButtons = document.querySelectorAll('.message-btn');
            messageButtons.forEach(button => {
                button.addEventListener('click', async function(e) {
                    e.preventDefault();
                    const userId = this.getAttribute('data-user-id');
                    const currentUserId = <?php echo isset($_SESSION['user']['userId']) ? $_SESSION['user']['userId'] : 'null'; ?>;
                    if (!currentUserId) {
                        alert('Please log in to send a message.');
                        return;
                    }

                    const url = '../../api/chat.php';
                    const method = 'POST';
                    const body = {
                        userId: currentUserId,
                        recipientId: userId,
                        action: 'start'
                    };

                    const response = await fetch(url, {
                        method: method,
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(body)
                    });
                    const data = await response.json();

                    if (response.ok) {
                        alert(data.message || `Chat started with ${'<?php echo htmlspecialchars($follower['first_name']); ?>'}`);
                        // Optionally redirect to a chat page or open a modal
                    } else {
                        alert('Error: ' + (data.error || 'Unable to start chat.'));
                    }
                });
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>