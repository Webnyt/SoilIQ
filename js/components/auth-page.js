/**
 * SOILIQ Auth Page — login & register
 */

import { login, register, getMe } from '../api.js';
import { saveProfile } from '../storage.js';
import { escapeHtml, showToast } from '../ui.js';
import { t } from '../language.js';

/**
 * Check if user is logged in.
 */
export async function checkAuth() {
  try {
    const res = await getMe();
    return res.authenticated ? res.user : null;
  } catch {
    return null;
  }
}

/**
 * Render login / register page.
 */
export function renderAuthPage(onSuccess) {
  const main = document.getElementById('main-content');
  const appShell = document.querySelector('.app-shell');
  if (appShell) appShell.classList.add('app-shell--auth');

  if (!main) return;

  main.innerHTML = `
    <div class="auth-page page-enter">
      <div class="auth-card card">
        <div class="auth-logo">🌾</div>
        <h1 class="auth-title">SOILIQ</h1>
        <p class="auth-subtitle">${escapeHtml(t('auth.subtitle'))}</p>

        <div class="auth-tabs">
          <button type="button" class="auth-tab auth-tab--active" data-tab="login">${escapeHtml(t('auth.login'))}</button>
          <button type="button" class="auth-tab" data-tab="register">${escapeHtml(t('auth.register'))}</button>
        </div>

        <form id="auth-login-form" class="auth-form">
          <div class="form-group">
            <label for="login-email">${escapeHtml(t('auth.email'))}</label>
            <input type="email" id="login-email" required autocomplete="email">
          </div>
          <div class="form-group">
            <label for="login-password">${escapeHtml(t('auth.password'))}</label>
            <input type="password" id="login-password" required autocomplete="current-password">
          </div>
          <button type="submit" class="btn btn-primary btn-block ripple-container">${escapeHtml(t('auth.login_btn'))}</button>
        </form>

        <form id="auth-register-form" class="auth-form hidden">
          <div class="form-group">
            <label for="reg-name">${escapeHtml(t('profile.name'))}</label>
            <input type="text" id="reg-name" required autocomplete="name">
          </div>
          <div class="form-group">
            <label for="reg-email">${escapeHtml(t('auth.email'))}</label>
            <input type="email" id="reg-email" required autocomplete="email">
          </div>
          <div class="form-group">
            <label for="reg-phone">${escapeHtml(t('profile.phone'))}</label>
            <input type="tel" id="reg-phone" placeholder="+233..." autocomplete="tel">
          </div>
          <div class="form-group">
            <label for="reg-region">${escapeHtml(t('profile.region'))}</label>
            <select id="reg-region">
              <option value="Ashanti">Ashanti</option>
              <option value="Greater Accra">Greater Accra</option>
              <option value="Eastern">Eastern</option>
              <option value="Northern">Northern</option>
              <option value="Western">Western</option>
            </select>
          </div>
          <div class="form-group">
            <label for="reg-password">${escapeHtml(t('auth.password'))}</label>
            <input type="password" id="reg-password" required minlength="6" autocomplete="new-password">
          </div>
          <button type="submit" class="btn btn-primary btn-block ripple-container">${escapeHtml(t('auth.create_account'))}</button>
        </form>
      </div>
    </div>
  `;

  document.querySelectorAll('.auth-tab').forEach(tab => {
    tab.addEventListener('click', () => {
      const isLogin = tab.dataset.tab === 'login';
      document.querySelectorAll('.auth-tab').forEach(t => t.classList.toggle('auth-tab--active', t === tab));
      document.getElementById('auth-login-form')?.classList.toggle('hidden', !isLogin);
      document.getElementById('auth-register-form')?.classList.toggle('hidden', isLogin);
    });
  });

  document.getElementById('auth-login-form')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    btn.disabled = true;
    try {
      const res = await login(
        document.getElementById('login-email').value.trim(),
        document.getElementById('login-password').value
      );
      await saveProfile(res.user);
      document.querySelector('.app-shell')?.classList.remove('app-shell--auth');
      onSuccess(res.user);
    } catch (err) {
      showToast(err.message || t('auth.login_failed'), 'error');
    } finally {
      btn.disabled = false;
    }
  });

  document.getElementById('auth-register-form')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    btn.disabled = true;
    try {
      const res = await register({
        name: document.getElementById('reg-name').value.trim(),
        email: document.getElementById('reg-email').value.trim(),
        phone: document.getElementById('reg-phone').value.trim(),
        region: document.getElementById('reg-region').value,
        password: document.getElementById('reg-password').value,
        primary_crops: ['maize'],
        language: 'en',
      });
      await saveProfile(res.user);
      document.querySelector('.app-shell')?.classList.remove('app-shell--auth');
      showToast(t('auth.welcome'), 'success');
      onSuccess(res.user);
    } catch (err) {
      showToast(err.message || t('auth.register_failed'), 'error');
    } finally {
      btn.disabled = false;
    }
  });
}
