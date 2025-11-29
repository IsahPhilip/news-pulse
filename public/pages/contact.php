<?php
session_start();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/contact.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>

    <main class="contact-page">
        <div class="container">
            <header class="contact-header">
                <h1>Contact Us</h1>
                <p class="subtitle">We’d love to hear from you. Send us a message and we’ll respond as soon as possible.</p>
            </header>

            <div class="contact-grid">
                <!-- Contact Info -->
                <aside class="contact-info-card">
                    <div class="info-item">
                        <div class="icon">
                            <i class="fas fa-phone"></i>
                        </div>
                        <div class="details">
                            <h3>Call Us</h3>
                            <a href="tel:+1234567890" class="link">+1 234 567 890</a>
                        </div>
                    </div>

                    <div class="info-item">
                        <div class="icon">
                            <i class="fas fa-envelope"></i>
                        </div>
                        <div class="details">
                            <h3>Email Us</h3>
                            <a href="mailto:support@newspulse.com" class="link">support@newspulse.com</a>
                        </div>
                    </div>

                    <div class="info-item">
                        <div class="icon">
                            <i class="fas fa-map-marker-alt"></i>
                        </div>
                        <div class="details">
                            <h3>Visit Us</h3>
                            <p>123 News Street<br>San Francisco, CA 94105</p>
                        </div>
                    </div>

                    <div class="social-links">
                        <h3>Follow Us</h3>
                        <div class="links">
                            <a href="https://facebook.com" target="_blank" aria-label="Facebook" class="social-btn">
                                <i class="fab fa-facebook-f"></i>
                            </a>
                            <a href="https://twitter.com" target="_blank" aria-label="Twitter" class="social-btn">
                                <i class="fab fa-x-twitter"></i>
                            </a>
                            <a href="https://instagram.com" target="_blank" aria-label="Instagram" class="social-btn">
                                <i class="fab fa-instagram"></i>
                            </a>
                            <a href="https://linkedin.com" target="_blank" aria-label="LinkedIn" class="social-btn">
                                <i class="fab fa-linkedin-in"></i>
                            </a>
                        </div>
                    </div>
                </aside>

                <!-- Contact Form -->
                <section class="contact-form-card">
                    <h2>Send a Message</h2>
                    <form action="../api/contact.php" method="post" class="contact-form" novalidate>
                        <div class="form-group">
                            <label for="name">Full Name</label>
                            <input type="text" id="name" name="name" placeholder="John Doe" required>
                            <span class="error"></span>
                        </div>

                        <div class="form-group">
                            <label for="email">Email Address</label>
                            <input type="email" id="email" name="email" placeholder="john@example.com" required>
                            <span class="error"></span>
                        </div>

                        <div class="form-group">
                            <label for="message">Your Message</label>
                            <textarea id="message" name="message" rows="5" placeholder="How can we help you?" required></textarea>
                            <span class="error"></span>
                        </div>

                        <button type="submit" class="submit-btn">
                            <span>Send Message</span>
                            <i class="fas fa-paper-plane"></i>
                        </button>
                    </form>

                    <div class="form-status" role="alert"></div>
                </section>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script src="../js/main.js"></script>
    <script>
        // Client-side validation + UX
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.querySelector('.contact-form');
            const status = document.querySelector('.form-status');

            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                clearErrors();

                const formData = new FormData(form);
                const payload = Object.fromEntries(formData);

                try {
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(payload)
                    });
                    const data = await res.json();

                    if (data.success) {
                        status.innerHTML = `<p class="success">Thank you! Your message has been sent.</p>`;
                        form.reset();
                    } else {
                        showError('message', data.error || 'Something went wrong.');
                    }
                } catch (err) {
                    showError('message', 'Network error. Please try again.');
                }
            });

            function clearErrors() {
                document.querySelectorAll('.error').forEach(el => el.textContent = '');
                status.innerHTML = '';
            }

            function showError(field, msg) {
                const error = form.querySelector(`[name="${field}"]`).parentElement.querySelector('.error');
                error.textContent = msg;
            }

            // Real-time validation
            ['name', 'email', 'message'].forEach(field => {
                const input = form.querySelector(`[name="${field}"]`);
                input.addEventListener('blur', () => {
                    if (input.validity.valid) {
                        input.parentElement.classList.remove('invalid');
                    } else {
                        input.parentElement.classList.add('invalid');
                    }
                });
            });
        });
    </script>
</body>
</html>