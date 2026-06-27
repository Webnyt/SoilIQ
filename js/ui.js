/**
 * SOILIQ UI Module
 * Toast notifications, ripple effects, theme toggle, and DOM utilities.
 */

/**
 * Show a toast notification message.
 */
export function showToast(message, type = 'info', duration = 3500) {
  let container = document.querySelector('.toast-container');
  if (!container) {
    container = document.createElement('div');
    container.className = 'toast-container';
    container.setAttribute('role', 'alert');
    container.setAttribute('aria-live', 'polite');
    document.body.appendChild(container);
  }

  const toast = document.createElement('div');
  toast.className = `toast toast--${type} toast-enter`;
  toast.innerHTML = `<span class="toast__message">${escapeHtml(message)}</span>`;
  container.appendChild(toast);

  setTimeout(() => {
    toast.classList.remove('toast-enter');
    toast.classList.add('toast-exit');
    setTimeout(() => toast.remove(), 300);
  }, duration);
}

/**
 * Escape HTML to prevent XSS in dynamic content.
 */
export function escapeHtml(str) {
  const div = document.createElement('div');
  div.textContent = str;
  return div.innerHTML;
}

/**
 * Create ripple effect on button click.
 */
export function initRipples() {
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('.ripple-container, .btn, .card-action, .fab, .nav-item');
    if (!btn) return;

    const rect = btn.getBoundingClientRect();
    const size = Math.max(rect.width, rect.height);
    const ripple = document.createElement('span');
    ripple.className = 'ripple';
    ripple.style.width = ripple.style.height = `${size}px`;
    ripple.style.left = `${e.clientX - rect.left - size / 2}px`;
    ripple.style.top = `${e.clientY - rect.top - size / 2}px`;

    btn.classList.add('ripple-container');
    btn.appendChild(ripple);
    setTimeout(() => ripple.remove(), 600);
  });
}

/**
 * Toggle dark/light theme and persist preference.
 */
export function initTheme() {
  const saved = localStorage.getItem('soiliq_theme') || 'light';
  document.documentElement.setAttribute('data-theme', saved);

  const toggle = document.getElementById('theme-toggle');
  if (toggle) {
    toggle.textContent = saved === 'dark' ? '☀️' : '🌙';
    toggle.addEventListener('click', () => {
      const current = document.documentElement.getAttribute('data-theme');
      const next = current === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      localStorage.setItem('soiliq_theme', next);
      toggle.textContent = next === 'dark' ? '☀️' : '🌙';
    });
  }
}

/**
 * Show or hide the global loading overlay.
 */
export function setLoading(show) {
  const overlay = document.getElementById('loading-overlay');
  if (overlay) {
    overlay.classList.toggle('loading-overlay--hidden', !show);
  }
}

/**
 * Format relative time from timestamp.
 */
export function timeAgo(timestamp) {
  const seconds = Math.floor((Date.now() - timestamp) / 1000);
  if (seconds < 60) return 'Just now';
  if (seconds < 3600) return `${Math.floor(seconds / 60)}m ago`;
  if (seconds < 86400) return `${Math.floor(seconds / 3600)}h ago`;
  return `${Math.floor(seconds / 86400)}d ago`;
}

/**
 * Get weather emoji from condition string.
 */
export function weatherEmoji(conditions = '', icon = '') {
  const c = conditions.toLowerCase();
  if (c.includes('rain') || c.includes('drizzle')) return '🌧️';
  if (c.includes('storm') || c.includes('thunder')) return '⛈️';
  if (c.includes('cloud')) return '⛅';
  if (c.includes('clear') || c.includes('sun')) return '☀️';
  if (c.includes('mist') || c.includes('fog')) return '🌫️';
  if (icon.includes('n')) return '🌙';
  return '🌤️';
}

/**
 * Render skeleton loading placeholders.
 */
export function renderSkeleton(count = 3) {
  return Array.from({ length: count }, () =>
    `<div class="activity-item">
      <div class="skeleton skeleton-circle" style="width:40px;height:40px"></div>
      <div style="flex:1">
        <div class="skeleton skeleton-text" style="width:70%"></div>
        <div class="skeleton skeleton-text" style="width:40%"></div>
      </div>
    </div>`
  ).join('');
}
