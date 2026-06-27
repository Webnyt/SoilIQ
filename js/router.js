/**
 * SOILIQ Router
 * Hash-based SPA router for lightweight client-side navigation.
 */

const routes = new Map();
let currentRoute = null;

/**
 * Register a route handler.
 */
export function registerRoute(path, handler) {
  routes.set(path, handler);
}

/**
 * Navigate to a route programmatically.
 */
export function navigate(path) {
  window.location.hash = path;
}

/**
 * Get the current route path from hash.
 */
export function getCurrentPath() {
  const hash = window.location.hash.slice(1) || '/';
  return hash.startsWith('/') ? hash : `/${hash}`;
}

/**
 * Initialize router and listen for hash changes.
 */
export function initRouter(defaultHandler) {
  const handleRoute = async () => {
    const path = getCurrentPath();
    const handler = routes.get(path) || defaultHandler;
    currentRoute = path;

    const main = document.getElementById('main-content');
    if (main) {
      main.classList.remove('page-enter');
      void main.offsetWidth;
      main.classList.add('page-enter');
    }

    await handler(path);
    updateNavActiveState(path);
  };

  window.addEventListener('hashchange', handleRoute);
  handleRoute();
}

/**
 * Highlight active bottom nav item.
 */
function updateNavActiveState(path) {
  document.querySelectorAll('.nav-item').forEach(item => {
    const route = item.getAttribute('data-route');
    item.classList.toggle('nav-item--active', route === path);
    item.setAttribute('aria-current', route === path ? 'page' : 'false');
  });
}

/**
 * Get current active route.
 */
export function getRoute() {
  return currentRoute;
}
