<link rel="stylesheet" href="../css/header.css">
<header class="header">
    <!-- Top Bar -->
    <div class="top-bar">
        <div class="social-links">
            Follow us:
            <a href="https://facebook.com" target="_blank" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
            <a href="https://twitter.com" target="_blank" aria-label="Twitter"><i class="fab fa-twitter"></i></a>
            <a href="https://instagram.com" target="_blank" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
        </div>
        <div class="contact-info">
            <a href="tel:+1234567890" aria-label="Call us">
                <i class="fas fa-phone"></i> +1 234 567 890
            </a>
        </div>
    </div>

    <!-- Main Nav -->
    <nav class="main-nav">
        <a href="../../index.php" class="brand" aria-label="NewsPulse Home">NewsPulse</a>

        <ul class="nav-links">
            <li><a href="../../index.php" class="<?= $current_page ?? '' === 'home' ? 'active' : '' ?>">Home</a></li>
            <li><a href="../pages/stories.php">Stories</a></li>
            <li><a href="../pages/forum.php">Forum</a></li>
            <li><a href="../pages/store.php">Store</a></li>
            <li><a href="../pages/contact.php">Contact</a></li>
        </ul>

        <div class="auth-actions">
            <button class="icon-btn theme-toggle" id="themeToggle" aria-label="Toggle dark mode">
                <i class="fas fa-moon"></i>
            </button>
            <button class="icon-btn" id="searchBtn" aria-label="Open search">
                <i class="fas fa-magnifying-glass"></i>
            </button>

            <?php if (isset($_SESSION['user'])): ?>
                <a href="../pages/create_post.php" class="nav-btn">Create Post</a>

                <div class="user-profile">
                    <button id="userProfileTrigger" aria-label="User menu" aria-haspopup="true" aria-expanded="false">
                        <img src="<?php echo htmlspecialchars($_SESSION['user']['avatar'] ?? '../img/default-image.jpg'); ?>">
                    </button>

                    <div class="user-dropdown" id="userDropdown">
                        <div class="user-info">
                            <span><?php echo htmlspecialchars($_SESSION['user']['first_name'] . ' ' . $_SESSION['user']['second_name']) ?></span>
                            <p><?php echo htmlspecialchars($_SESSION['user']['email']) ?></p>
                        </div>
                        <ul class="dropdown-menu">
                            <li><a href="../pages/settings.php#profile"><i class="fas fa-user"></i> Profile</a></li>
                            <li><a href="../pages/bookmark.php"><i class="fas fa-bookmark"></i> Bookmark</a></li>
                            <li><a href="../pages/drafts.php"><i class="fas fa-pen"></i> Drafts</a></li>
                            <li><a href="../pages/settings.php"><i class="fas fa-gear"></i> Settings</a></li>
                            <li><a href="#" id="logoutLink" class="logout"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                        </ul>
                    </div>
                </div>
            <?php else: ?>
                <a href="../../login.php" class="nav-btn">Get Started</a>
            <?php endif; ?>

            <button class="hamburger" id="hamburger" aria-label="Toggle menu" aria-expanded="false">
                <span></span><span></span><span></span>
            </button>
        </div>
    </nav>
</header>

<!-- Search Modal -->
<div id="searchModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Search NewsPulse</h2>
            <button class="close-modal" aria-label="Close">×</button>
        </div>
        <div class="search-container">
            <input type="text" id="modalSearchInput" placeholder="Search stories, forums, users..." aria-label="Search">
            <button id="modalSearchBtn" aria-label="Search"><i class="fas fa-magnifying-glass"></i></button>
        </div>
        <div id="searchResults" class="search-results"></div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const themeToggle = document.getElementById('themeToggle');
        const html = document.documentElement;
        const userProfileTrigger = document.getElementById('userProfileTrigger');
        const userDropdown = document.getElementById('userDropdown');
        const searchBtn = document.getElementById('searchBtn');
        const searchModal = document.getElementById('searchModal');
        const closeModal = document.querySelector('.close-modal');
        const modalSearchInput = document.getElementById('modalSearchInput');
        const modalSearchBtn = document.getElementById('modalSearchBtn');
        const searchResults = document.getElementById('searchResults');
        let pollingInterval;

        // === Theme Toggle ===
        const currentTheme = localStorage.getItem('theme') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        html.dataset.theme = currentTheme;
        themeToggle.innerHTML = currentTheme === 'dark' ? '<i class="fas fa-sun"></i>' : '<i class="fas fa-moon"></i>';

        themeToggle.addEventListener('click', () => {
            const isDark = html.dataset.theme === 'dark';
            html.dataset.theme = isDark ? 'light' : 'dark';
            localStorage.setItem('theme', html.dataset.theme);
            themeToggle.innerHTML = html.dataset.theme === 'dark' ? '<i class="fas fa-sun"></i>' : '<i class="fas fa-moon"></i>';
        });

        // === User Dropdown ===
        if (userProfileTrigger) {
            userProfileTrigger.addEventListener('click', (e) => {
                e.stopPropagation();
                const expanded = userProfileTrigger.getAttribute('aria-expanded') === 'true';
                userProfileTrigger.setAttribute('aria-expanded', !expanded);
                userDropdown.classList.toggle('show', !expanded);
            });

            document.addEventListener('click', (e) => {
                if (!userProfileTrigger.contains(e.target) && !userDropdown.contains(e.target)) {
                    userDropdown.classList.remove('show');
                    userProfileTrigger.setAttribute('aria-expanded', 'false');
                }
            });
        }

        // === Search Modal ===
        searchBtn?.addEventListener('click', () => {
            searchModal.classList.add('show');
            setTimeout(() => modalSearchInput.focus(), 100);
            pollSearchResults();
        });

        closeModal?.addEventListener('click', closeSearch);
        searchModal?.addEventListener('click', (e) => { if (e.target === searchModal) closeSearch(); });

        function closeSearch() {
            searchModal.classList.remove('show');
            searchResults.innerHTML = '';
            clearInterval(pollingInterval);
        }

        modalSearchBtn?.addEventListener('click', performSearch);
        modalSearchInput?.addEventListener('keypress', (e) => { if (e.key === 'Enter') performSearch(); });

        function performSearch() {
            const query = modalSearchInput.value.trim();
            if (!query) return;
            fetch(`../pages/search.php?query=${encodeURIComponent(query)}`, {
                headers: { 'Authorization': 'Bearer ' + <?= json_encode($_SESSION['jwt'] ?? '') ?> }
            })
            .then(r => r.json())
            .then(data => renderResults(data))
            .catch(() => searchResults.innerHTML = '<p class="text-center text-red-500">Search failed.</p>');
        }

        function pollSearchResults() {
            clearInterval(pollingInterval);
            pollingInterval = setInterval(performSearch, 5000);
        }

        function renderResults(data) {
            if (data.error) {
                searchResults.innerHTML = `<p class="text-red-600">${data.error}</p>`;
                return;
            }
            searchResults.innerHTML = data.results?.map(r => `
                <div class="search-result">
                    <a href="${r.url}">${r.title}</a>
                    ${r.snippet ? `<p>${r.snippet}</p>` : ''}
                    <div class="result-meta">
                        ${r.date ? `<span>${r.date}</span>` : ''}
                        ${r.author ? `<span>by ${r.author}</span>` : ''}
                    </div>
                </div>
            `).join('') || '<p class="text-gray-500">No results.</p>';
        }

        // === Logout ===
        document.getElementById('logoutLink')?.addEventListener('click', (e) => {
            e.preventDefault();
            if (confirm('Logout?')) {
                fetch('../../api/logout.php', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + <?= json_encode($_SESSION['jwt'] ?? '') ?> }
                })
                .then(r => r.json())
                .then(d => d.success ? location.href = '../../index.php' : alert('Logout failed'))
                .catch(() => alert('Error'));
            }
        });
    });
</script>