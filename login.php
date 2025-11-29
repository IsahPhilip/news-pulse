<?php
session_start();
include __DIR__ . '../config/db_connect.php';
include __DIR__ . '../config/config.php';
require_once __DIR__ . '../vendor/autoload.php';
use Firebase\JWT\JWT;

if (isset($_SESSION['user']['userId'])) {
    header("Location: index.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || empty($password)) {
        $error = "Invalid email or password.";
    } else {
        $stmt = $conn->prepare("SELECT userId, passwordHash, role, avatar, first_name, second_name FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($user = $result->fetch_assoc()) {
            if (password_verify($password, $user['passwordHash'])) {
                $_SESSION['user'] = [
                    'userId' => $user['userId'],
                    'email' => $email,
                    'role' => $user['role'],
                    'avatar' => $user['avatar'],
                    'first_name' => $user['first_name'],
                    'second_name' => $user['second_name']
                ];
                $payload = [
                    'userId' => $user['userId'],
                    'email' => $email,
                    'role' => $user['role'],
                    'avatar' => $user['avatar'],
                    'first_name' => $user['first_name'],
                    'second_name' => $user['second_name'],
                    'exp' => time() + $config['JWT_EXPIRY']
                ];
                $token = JWT::encode($payload, $config['JWT_SECRET'], 'HS256');
                $_SESSION['jwt'] = $token;

                if ($remember) {
                    setcookie('jwt', $token, time() + (30 * 24 * 60 * 60), '/', '', true, true); // 30 days
                }
                header("Location: index.php");
                exit;
            } else {
                $error = "Invalid email or password.";
            }
        } else {
            $error = "User not found.";
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - NewsPulse</title>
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
                        <img src="public/img/1460389800.jpg" alt="News Insight">
                        <h2 class="image-text">Stay Informed with NewsPulse</h2>
                    </div>
                    <div class="image">
                        <img src="public/img/1986040363.jpg" alt="Breaking News">
                        <h2 class="image-text">Breaking News at Your Fingertips</h2>
                    </div>
                    <div class="image">
                        <img src="public/img/2158419663.jpg" alt="Global Updates">
                        <h2 class="image-text">Global Updates, Local Impact</h2>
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
            <form id="loginForm" method="post">
                <h1 class="form-title">Log in an account</h1>
                <p class="no-class">Don't have an account? <a href="register.php">Create account</a></p>
                <?php if (!empty($error)): ?>
                    <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <div class="input">
                    <span><i class="fa-solid fa-envelope"></i></span>
                    <input type="email" name="email" id="email" placeholder="Email address" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                </div>
                <div class="input">
                    <span><i class="fa-solid fa-lock"></i></span>
                    <input type="password" name="password" id="password" placeholder="Password" required>
                    <span class="toggle-password"><i class="fa-solid fa-eye"></i></span>
                </div>
                <label for="remember" class="remember">
                    <input type="checkbox" name="remember" id="remember">
                    <p>Remember me</p>
                </label>
                <button type="submit" class="submit-btn">Log in</button>

                <div class="or">
                    <span></span>
                    <p>Or login with</p>
                    <span></span>
                </div>

                <div class="form-alt">
                    <a href="api/oauth-google-callback.php?state=login" class="social-login" data-provider="google">
                        <img src="public/icons/google-icon.png" alt="google">
                        Google
                    </a>
                    <a href="api/oauth-facebook-callback.php?state=login" class="social-login" data-provider="facebook">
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