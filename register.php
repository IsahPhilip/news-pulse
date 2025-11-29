<?php
session_start();
include __DIR__ . '../config/db_connect.php'; // Fixed path
include __DIR__ . '../config/config.php';     // Fixed path

if (isset($_SESSION['user']['userId'])) {
    header("Location: index.php");
    exit;
}

$errors = [];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = filter_input(INPUT_POST, 'first_name', FILTER_SANITIZE_STRING);
    $secondName = filter_input(INPUT_POST, 'second_name', FILTER_SANITIZE_STRING);
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';
    $agreement = isset($_POST['agreement']);

    if (empty($firstName)) $errors[] = "First name is required.";
    if (empty($secondName)) $errors[] = "Second name is required.";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email address.";
    if (empty($password) || strlen($password) < 6) $errors[] = "Password must be at least 6 characters.";
    if (!$agreement) $errors[] = "You must agree to the Terms & Conditions.";

    if (empty($errors)) {
        $data = [
            'email' => $email,
            'password' => $password,
            'first_name' => $firstName,
            'second_name' => $secondName,
            'action' => 'register'
        ];

        $ch = curl_init('api/auth.php');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        $response = curl_exec($ch);
        curl_close($ch);

        $result = json_decode($response, true);
        if (isset($result['message'])) {
            $message = $result['message'];
        } elseif (isset($result['error'])) {
            $errors[] = $result['error'];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - NewsPulse</title>
    <link rel="stylesheet" href="public/css/form.css">
    <link rel="stylesheet" href="public/css/style.css">
    <script src="https://kit.fontawesome.com/f7fe673b99.js" crossorigin="anonymous"></script>
</head>
<body>
    <div class="container">
        <div class="form-image">
            <div class="image-carousel">
                <a href="index.php" class="back-to-website">Back to website <i class="fa-solid fa-arrow-right"></i></a>
                <div class="image-wrapper">
                    <div class="image">
                        <img src="public/img/2092321781.jpg" alt="News Insight">
                        <h2 class="image-text">Join the Conversation</h2>
                    </div>
                    <div class="image">
                        <img src="public/img/1384463553.jpg" alt="Breaking News">
                        <h2 class="image-text">Create Your Account</h2>
                    </div>
                    <div class="image">
                        <img src="public/img/1395419120.jpg" alt="Global Updates">
                        <h2 class="image-text">Start Sharing Stories</h2>
                    </div>
                </div>
                <div class="image-pagination">
                    <span class="active"></span>
                    <span></span>
                    <span></span>
                </div>
            </div>
        </div>
        <div class="form-container">
            <form id="registerForm" method="post">
                <h1 class="form-title">Create an account</h1>
                <p class="no-class">Already have an account? <a href="login.php">Log in</a></p>
                <?php if (isset($message)): ?>
                    <div class="success-message"><?php echo htmlspecialchars($message); ?></div>
                <?php elseif (!empty($errors)): ?>
                    <div class="error-message">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="input-group">
                    <div class="input">
                        <span><i class="fa-solid fa-user"></i></span>
                        <input type="text" name="first_name" id="first-name" placeholder="First name" value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>" required>
                    </div>
                    <div class="input">
                        <span><i class="fa-solid fa-user"></i></span>
                        <input type="text" name="second_name" id="second-name" placeholder="Second name" value="<?php echo htmlspecialchars($_POST['second_name'] ?? ''); ?>" required>
                    </div>
                </div>
                <div class="input">
                    <span><i class="fa-solid fa-envelope"></i></span>
                    <input type="email" name="email" id="email" placeholder="Email address" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                </div>
                <div class="input">
                    <span><i class="fa-solid fa-lock"></i></span>
                    <input type="password" name="password" id="password" placeholder="Password" required>
                    <span class="toggle-password"><i class="fa-solid fa-eye"></i></span>
                </div>
                <label for="agreement" class="agreement">
                    <input type="checkbox" name="agreement" id="agreement">
                    <p>I agree to the <a href="#">Terms & Conditions</a></p>
                </label>
                <button type="submit" class="submit-btn">Create account</button>
                <div class="or">
                    <span></span>
                    <p>Or register with</p>
                    <span></span>
                </div>
                <div class="form-alt">
                    <a href="api/oauth-google-callback.php?state=register" class="social-login" data-provider="google">
                        <img src="public/icons/google-icon.png" alt="google">
                        Google
                    </a>
                    <a href="api/oauth-facebook-callback.php?state=register" class="social-login" data-provider="facebook">
                        <img src="public/icons/facebook-icon.png" alt="facebook">
                        Facebook
                    </a>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <div class="subscribe-section">
            <img src="public/img/banner.jpg" alt="">
            <form action="api/subscribe.php" method="post">
                <h2>Subscribe to get latest stories!</h2>
                <div class="input-group">
                    <span><i class="fa-solid fa-envelope"></i></span>
                    <input type="email" name="email" placeholder="Enter your email..." required>
                    <button type="submit">Subscribe Now</button>
                </div>
            </form>
        </div>

        <div class="footer-links">
            <div class="footer-item departments">
                <h3>Departments</h3>
                <ul>
                    <li><a href="#">Weather</a></li>
                    <li><a href="#">Medical & Surgical</a></li>
                    <li><a href="#">Mental Health Care</a></li>
                    <li><a href="#">Investigations</a></li>
                </ul>
            </div>
            <div class="footer-item team-history">
                <h3>Our Team History</h3>
                <ul>
                    <li><a href="#">Weight Loss</a></li>
                    <li><a href="#">Awards since 2000</a></li>
                    <li><a href="#">Experience Story</a></li>
                </ul>
            </div>
            <div class="footer-item help-support">
                <h3>Help & Support</h3>
                <ul>
                    <li><a href="#">Support Center</a></li>
                    <li><a href="#">Feedback</a></li>
                    <li><a href="#">Accessibility</a></li>
                    <li><a href="#">FAQs</a></li>
                </ul>
            </div>
            <div class="footer-item legal">
                <h3>Legal</h3>
                <ul>
                    <li><a href="#">Terms of Service</a></li>
                    <li><a href="#">Privacy Policy</a></li>
                    <li><a href="#">Cookie Policy</a></li>
                </ul>
            </div>
        </div>
    </footer>
    <script src="public/js/form.js"></script>
</body>
</html>
<?php $conn->close(); ?>