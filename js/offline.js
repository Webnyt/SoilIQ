/**
 * SOILIQ Offline Module
 * Service worker registration, connectivity detection, and sync orchestration.
 */

import { showToast } from './ui.js';
import { t } from './language.js';
import { syncAll, initSyncEngine, registerBackgroundSync } from './sync.js';
import { assetUrl } from './base.js';

let offlineBanner = null;
let swRegistration = null;

/**
 * Register service worker and set up connectivity listeners.
 */
export async function initOffline() {
  offlineBanner = document.getElementById('offline-banner');

  if ('serviceWorker' in navigator) {
    try {
      swRegistration = await navigator.serviceWorker.register(assetUrl('service-worker.js?v=10'));
      initSyncEngine(swRegistration);

      let refreshing = false;
      navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (refreshing) return;
        refreshing = true;
        window.location.reload();
      });

      swRegistration.addEventListener('updatefound', () => {
        const newWorker = swRegistration.installing;
        newWorker?.addEventListener('statechange', () => {
          if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
            newWorker.postMessage({ type: 'SKIP_WAITING' });
          }
        });
      });

      navigator.serviceWorker.addEventListener('message', (event) => {
        if (event.data?.type === 'SYNC_QUEUE') {
          syncAll(true);
        }
      });

      if (swRegistration.waiting) {
        showToast(t('sync.update_available', 'Update available — refresh to apply'), 'info');
      }
    } catch (err) {
      console.warn('Service worker registration failed:', err);
    }
  }

  window.addEventListener('online', handleOnline);
  window.addEventListener('offline', handleOffline);
  window.addEventListener('syncqueue', () => syncAll(true));

  if (!navigator.onLine) {
    handleOffline();
  } else {
    syncAll(true);
  }
}

/**
 * Get service worker registration.
 */
export function getSwRegistration() {
  return swRegistration;
}

/**
 * Handle coming back online — sync pending uploads.
 */
async function handleOnline() {
  hideOfflineBanner();
  showToast(t('common.online', 'Back online'), 'success');
  await registerBackgroundSync();
  await syncAll();
}

/**
 * Handle going offline.
 */
function handleOffline() {
  showOfflineBanner();
  showToast(t('common.offline', 'You are offline'), 'warning', 5000);
}

/**
 * Show offline status banner.
 */
function showOfflineBanner() {
  if (offlineBanner) {
    offlineBanner.classList.add('offline-banner--visible');
    offlineBanner.textContent = t('common.offline', 'You are offline');
  }
}

/**
 * Hide offline status banner.
 */
function hideOfflineBanner() {
  if (offlineBanner) {
    offlineBanner.classList.remove('offline-banner--visible');
  }
}

/**
 * Check if currently online.
 */
export function isOnline() {
  return navigator.onLine;
}

/**
 * Prompt PWA install if available.
 */
export function initInstallPrompt() {
  let deferredPrompt = null;

  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    showInstallBanner();
    window.dispatchEvent(new CustomEvent('installavailable'));
  });

  window.installApp = async () => {
    if (!deferredPrompt) return false;
    await deferredPrompt.prompt();
    const result = await deferredPrompt.userChoice;
    deferredPrompt = null;
    hideInstallBanner();
    return result.outcome === 'accepted';
  };

  window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    hideInstallBanner();
  });
}

/**
 * Show optional install banner (must call prompt() on user click).
 */
function showInstallBanner() {
  if (document.getElementById('install-banner')) return;

  const banner = document.createElement('div');
  banner.id = 'install-banner';
  banner.className = 'install-banner';
  banner.setAttribute('role', 'region');
  banner.setAttribute('aria-label', 'Install app');
  banner.innerHTML = `
    <div class="install-banner__text">
      <strong>Install SOILIQ</strong>
      <span>Add to home screen for offline access</span>
    </div>
    <div class="install-banner__actions">
      <button type="button" class="btn btn-sm btn-primary" id="install-banner-btn">Install</button>
      <button type="button" class="btn btn-sm btn-secondary" id="install-banner-dismiss" aria-label="Dismiss">✕</button>
    </div>
  `;

  document.getElementById('app')?.prepend(banner);

  document.getElementById('install-banner-btn')?.addEventListener('click', () => {
    window.installApp?.();
  });
  document.getElementById('install-banner-dismiss')?.addEventListener('click', hideInstallBanner);
}

function hideInstallBanner() {
  document.getElementById('install-banner')?.remove();
}

export { registerBackgroundSync };
