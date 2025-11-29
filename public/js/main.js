// public/js/scripts.js
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('subscribeButton')?.addEventListener('click', subscribe);
    document.getElementById('loginForm')?.addEventListener('submit', login);
    document.getElementById('registerForm')?.addEventListener('submit', register);

    const userProfileTrigger = document.getElementById('userProfileTrigger');
    const userDropdown = document.getElementById('userDropdown');
    const hamburger = document.getElementById('hamburger');
    const navlinks = document.getElementById('navlinks');
    const themeToggle = document.getElementById('themeToggle');
    const searchInput = document.getElementById('searchInput');
    const searchBtn = document.getElementById('searchBtn');

    // User Dropdown
    if (userProfileTrigger && userDropdown) {
        userProfileTrigger.addEventListener('click', function(e) {
            e.preventDefault();
            userDropdown.style.display = userDropdown.style.display === 'block' ? 'none' : 'block';
        });

        document.addEventListener('click', function(e) {
            if (!userProfileTrigger.contains(e.target) && !userDropdown.contains(e.target)) {
                userDropdown.style.display = 'none';
            }
        });
    }

    // Hamburger Menu
    if (hamburger && navlinks) {
        hamburger.addEventListener('click', function() {
            navlinks.classList.toggle('active');
            hamburger.classList.toggle('open');
        });

        // Close hamburger menu when clicking a nav link
        navlinks.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', () => {
                navlinks.classList.remove('active');
                hamburger.classList.remove('open');
            });
        });
    }

    // Theme Toggle
    if (themeToggle) {
        const currentTheme = localStorage.getItem('theme') || 'light';
        document.body.classList.add(currentTheme + '-theme');
        if (currentTheme === 'dark') {
            themeToggle.innerHTML = '<i class="fa-solid fa-sun"></i>';
        }

        themeToggle.addEventListener('click', function() {
            document.body.classList.toggle('light-theme');
            document.body.classList.toggle('dark-theme');
            const newTheme = document.body.classList.contains('dark-theme') ? 'dark' : 'light';
            localStorage.setItem('theme', newTheme);
            themeToggle.innerHTML = newTheme === 'dark' ? '<i class="fa-solid fa-sun"></i>' : '<i class="fa-solid fa-moon"></i>';
        });
    }

    // Logout Function
    function logout(event) {
        event.preventDefault();
        if (confirm('Are you sure you want to logout?')) {
            fetch('api/logout.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Clear local storage if used
                    localStorage.removeItem('jwt');
                    // Redirect to home page
                    window.location.href = 'index.php';
                } else {
                    alert('Logout failed: ' + data.error);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred during logout. Please try again.');
            });
        }
    }

    // Attach logout event listener
    const logoutLink = document.getElementById('logoutLink');
    if (logoutLink) {
        logoutLink.addEventListener('click', logout);
    }

    // Handle button clicks within posts
    document.querySelectorAll('.share, .more, .bookmark').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault(); // Prevents the <a> link from triggering
            e.stopPropagation(); // Stops the event from bubbling up to the <a> tag

            const postId = this.getAttribute('data-postid');
            const buttonClass = this.className;

            // Placeholder actions - replace with your logic
            switch (buttonClass) {
                case 'share':
                    alert(`Sharing post ${postId}`);
                    // Implement share functionality (e.g., copy link, social media share)
                    break;
                case 'more':
                    alert(`More options for post ${postId}`);
                    // Implement more options (e.g., dropdown menu)
                    break;
                case 'bookmark':
                    alert(`Bookmarking post ${postId}`);
                    // Implement bookmark functionality (e.g., save to localStorage or API call)
                    break;
            }
        });
    });

    // Ensure <a> tags still work when not clicking buttons
    document.querySelectorAll('.story-link').forEach(link => {
        link.addEventListener('click', function(e) {
            if (e.target.tagName !== 'BUTTON') {
                // Proceed with the link navigation
                window.location.href = this.href;
            }
        });
    });
});

async function subscribe() {
    const email = document.querySelector('.newsletter input').value;
    if (email) {
        const response = await fetch('api/subscribe.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email })
        });
        const data = await response.json();
        alert(data.message || data.error);
    }
}