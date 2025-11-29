<?php
session_start();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Store - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/index.css">
    <script src="https://kit.fontawesome.com/f7fe673b99.js" crossorigin="anonymous"></script>
</head>
<body>
    <?php include __DIR__ . '/../../public/components/header.php'; ?>

    <main>
        <section class="store-page">
            <h1>NewsPulse Store</h1>
            <p class="not-available">Our store is coming soon! Stay tuned for exclusive NewsPulse merchandise and subscriptions.</p>
            <?php if (isset($_SESSION['user'])): ?>
                <p>Interested in early access? <a href="contact.php" aria-label="Contact us for store updates">Contact us</a> to join our waitlist!</p>
            <?php else: ?>
                <p><a href="../../login.php" aria-label="Log in to join store waitlist">Log in</a> or <a href="../../register.php" aria-label="Sign up to join store waitlist">sign up</a> to join our waitlist for exclusive updates!</p>
            <?php endif; ?>
        </section>
    </main>

    <div class="search-bar-modal"></div>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script src="../js/main.js"></script>
</body>
</html>