document.addEventListener('DOMContentLoaded', () => {
    // Carousel Implementation
    const imageWrapper = document.querySelector('.image-wrapper');
    const images = document.querySelectorAll('.image');
    const pagination = document.querySelectorAll('.image-pagination span');
    let currentIndex = 0;
    const intervalTime = 5000;

    function showImage(index) {
        images.forEach((img, i) => img.style.transform = `translateX(-${index * 100}%)`);
        pagination.forEach((dot, i) => dot.classList.toggle('active', i === index));
    }

    function nextImage() {
        currentIndex = (currentIndex + 1) % images.length;
        showImage(currentIndex);
    }

    pagination.forEach((dot, index) => {
        dot.addEventListener('click', () => {
            currentIndex = index;
            showImage(currentIndex);
        });
    });

    let carouselInterval = setInterval(nextImage, intervalTime);

    imageWrapper.addEventListener('mouseover', () => clearInterval(carouselInterval));
    imageWrapper.addEventListener('mouseout', () => carouselInterval = setInterval(nextImage, intervalTime));

    // Password Toggle
    const togglePassword = document.querySelectorAll('.toggle-password');
    togglePassword.forEach(toggle => {
        toggle.addEventListener('click', () => {
            const passwordInput = toggle.parentElement.querySelector('input[type="password"]');
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            toggle.querySelector('i').classList.toggle('fa-eye-slash', type === 'text');
        });
    });

    // Login Form Submission with AJAX
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', (e) => {
            e.preventDefault();

            const formData = new FormData(loginForm);
            const data = {
                email: formData.get('email'),
                password: formData.get('password'),
                action: 'login'
            };

            fetch('api/auth.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(response => response.json())
            .then(result => {
                const errorMessage = loginForm.querySelector('.error-message');

                if (result.error) {
                    if (errorMessage) {
                        errorMessage.innerHTML = `<p>${result.error}</p>`;
                        errorMessage.style.display = 'block';
                    } else {
                        alert(result.error);
                    }
                } else if (result.token) {
                    // Successful login, redirect and store token
                    localStorage.setItem('jwt', result.token);
                    window.location.href = 'index.php';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred. Please try again.');
            });
        });
    }
    // Form Submission with AJAX
    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
        registerForm.addEventListener('submit', (e) => {
            e.preventDefault();

            const formData = new FormData(registerForm);
            const data = {
                email: formData.get('email'),
                password: formData.get('password'),
                first_name: formData.get('first_name'),
                second_name: formData.get('second_name'),
                action: 'register'
            };

            fetch('api/auth.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(response => response.json())
            .then(result => {
                const errorMessage = registerForm.querySelector('.error-message');
                const successMessage = registerForm.querySelector('.success-message');

                if (result.error) {
                    if (errorMessage) {
                        errorMessage.innerHTML = `<p>${result.error}</p>`;
                        errorMessage.style.display = 'block';
                    } else {
                        alert(result.error);
                    }
                    if (successMessage) successMessage.style.display = 'none';
                } else if (result.message) {
                    if (successMessage) {
                        successMessage.textContent = result.message;
                        successMessage.style.display = 'block';
                    } else {
                        alert(result.message);
                    }
                    if (errorMessage) errorMessage.style.display = 'none';
                    registerForm.reset();
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred. Please try again.');
            });
        });
    }

    // Social Login (Redirect to OAuth)
    document.querySelectorAll('.social-login').forEach(link => {
        link.addEventListener('click', (e) => {
            const provider = link.getAttribute('data-provider');
            const state = window.location.pathname.includes('register.php') ? 'register' : 'login';
            const callbackUrl = encodeURIComponent(window.location.origin + 'api/oauth-' + provider + '-callback.php?state=' + state);
            let authUrl = '';

            if (provider === 'google') {
                authUrl = `https://accounts.google.com/o/oauth2/auth?client_id=605429045-d7jmube4c810g9c70sgccuomvn5krgjb.apps.googleusercontent.com&redirect_uri=${callbackUrl}&scope=email%20profile&response_type=code&state=${state}`;
            } else if (provider === 'facebook') {
                authUrl = `https://www.facebook.com/v18.0/dialog/oauth?client_id=776360074989309&redirect_uri=${callbackUrl}&scope=email&response_type=code&state=${state}`;
            }

            if (authUrl) {
                window.location.href = authUrl;
            } else {
                alert(`OAuth for ${provider} is not implemented yet.`);
            }
        });
    });
});