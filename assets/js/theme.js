(function () {
  const key = 'cw-theme';
  let savedTheme = null;
  try { savedTheme = localStorage.getItem(key); } catch (_) {}
  if (savedTheme === 'dark' || (savedTheme === null && window.matchMedia?.('(prefers-color-scheme: dark)').matches)) {
    document.documentElement.dataset.theme = 'dark';
  }

  function syncThemeButtons() {
    const isDark = document.documentElement.dataset.theme === 'dark';
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
      button.setAttribute('aria-pressed', isDark ? 'true' : 'false');
      button.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
      button.title = isDark ? 'Switch to light mode' : 'Switch to dark mode';
      button.innerHTML = isDark
        ? '<i class="fas fa-sun" aria-hidden="true"></i><span class="theme-toggle-label">Light mode</span>'
        : '<i class="fas fa-moon" aria-hidden="true"></i><span class="theme-toggle-label">Dark mode</span>';
    });
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-theme-toggle]');
    if (!button) return;

    const nextTheme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = nextTheme;
    try { localStorage.setItem(key, nextTheme); } catch (_) {}
    syncThemeButtons();
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', syncThemeButtons, { once: true });
  } else {
    syncThemeButtons();
  }
})();
