/**
 * SOILIQ Profile Page Component
 * Farmer profile view and edit form.
 */

import { saveProfile } from '../storage.js';
import { updateProfile } from '../api.js';
import { escapeHtml, showToast } from '../ui.js';
import { t, setLanguage } from '../language.js';
import { navigate } from '../router.js';
import { compressImage, toBase64 } from '../camera.js';

const REGIONS = [
  'Ashanti', 'Greater Accra', 'Eastern', 'Central', 'Western',
  'Volta', 'Northern', 'Upper East', 'Upper West', 'Bono', 'Bono East', 'Ahafo',
];
const CROPS = ['maize', 'cassava', 'tomato', 'rice', 'yam', 'pepper', 'cowpea'];

/**
 * Render profile page.
 */
export function renderProfilePage(profile, onProfileUpdate, onLogout) {
  const main = document.getElementById('main-content');
  if (!main) return;

  const crops = profile?.primary_crops ?? ['maize'];
  const initials = (profile?.name || 'F').split(' ').map(w => w[0]).join('').slice(0, 2).toUpperCase();
  const avatarContent = profile?.avatar_url
    ? `<img src="${escapeHtml(profile.avatar_url)}" alt="">`
    : initials;

  main.innerHTML = `
    <div class="profile-page page-enter">
      <div class="profile-hero">
        <div class="profile-avatar" id="profile-avatar">
          ${avatarContent}
          <button class="profile-avatar__edit" id="avatar-edit" aria-label="${escapeHtml(t('profile.change_photo'))}">📷</button>
        </div>
        <h1 class="profile-name">${escapeHtml(profile?.name || '')}</h1>
        <p class="profile-region">📍 ${escapeHtml(profile?.district || '')}${profile?.district && profile?.region ? ', ' : ''}${escapeHtml(profile?.region || 'Ghana')}</p>
        ${profile?.email ? `<p class="profile-email">${escapeHtml(profile.email)}</p>` : ''}
      </div>

      <form class="profile-form card" id="profile-form">
        <div class="form-group">
          <label for="profile-name">${escapeHtml(t('profile.name'))}</label>
          <input type="text" id="profile-name" value="${escapeHtml(profile?.name || '')}" required>
        </div>
        <div class="form-group">
          <label for="profile-phone">${escapeHtml(t('profile.phone'))}</label>
          <input type="tel" id="profile-phone" value="${escapeHtml(profile?.phone || '')}" placeholder="+233...">
        </div>
        <div class="form-group">
          <label for="profile-district">${escapeHtml(t('profile.district'))}</label>
          <input type="text" id="profile-district" value="${escapeHtml(profile?.district || '')}">
        </div>
        <div class="form-group">
          <label for="profile-region">${escapeHtml(t('profile.region'))}</label>
          <select id="profile-region">
            ${REGIONS.map(r => `<option value="${r}" ${profile?.region === r ? 'selected' : ''}>${r}</option>`).join('')}
          </select>
        </div>
        <div class="form-group">
          <label for="profile-farm-size">${escapeHtml(t('profile.farm_size'))}</label>
          <input type="number" id="profile-farm-size" step="0.1" min="0" value="${profile?.farm_size ?? ''}" placeholder="3.5">
        </div>
        <div class="form-group">
          <label>${escapeHtml(t('profile.primary_crops'))}</label>
          <div class="crop-checkboxes" id="crop-checkboxes">
            ${CROPS.map(c => `
              <label class="crop-checkbox">
                <input type="checkbox" name="crops" value="${c}" ${crops.includes(c) ? 'checked' : ''}>
                ${escapeHtml(c.charAt(0).toUpperCase() + c.slice(1))}
              </label>
            `).join('')}
          </div>
        </div>
        <button type="submit" class="btn btn-primary ripple-container">${escapeHtml(t('common.save'))}</button>
      </form>

      <div class="profile-links">
        ${profile?.is_admin ? `
        <button class="profile-link-item" id="link-admin">
          <span class="profile-link-item__icon">📊</span>
          <div class="profile-link-item__text">
            <div class="profile-link-item__title">${escapeHtml(t('admin.title'))}</div>
            <div class="profile-link-item__desc">${escapeHtml(t('admin.desc'))}</div>
          </div>
          <span class="profile-link-item__arrow">›</span>
        </button>` : ''}
        <button class="profile-link-item" id="link-clear-chat">
          <span class="profile-link-item__icon">💬</span>
          <div class="profile-link-item__text">
            <div class="profile-link-item__title">${escapeHtml(t('profile.clear_chat'))}</div>
            <div class="profile-link-item__desc">${escapeHtml(t('profile.clear_chat_desc'))}</div>
          </div>
          <span class="profile-link-item__arrow">›</span>
        </button>
        <button class="profile-link-item profile-link-item--danger" id="link-logout">
          <span class="profile-link-item__icon">🚪</span>
          <div class="profile-link-item__text">
            <div class="profile-link-item__title">${escapeHtml(t('auth.logout'))}</div>
            <div class="profile-link-item__desc">${escapeHtml(t('auth.logout_desc'))}</div>
          </div>
          <span class="profile-link-item__arrow">›</span>
        </button>
      </div>
    </div>
  `;

  bindProfileEvents(profile, onProfileUpdate, onLogout);
}

function bindProfileEvents(profile, onProfileUpdate, onLogout) {
  document.getElementById('profile-form')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    await saveProfileData(profile, onProfileUpdate);
  });

  document.getElementById('link-admin')?.addEventListener('click', () => navigate('/admin'));

  document.getElementById('link-logout')?.addEventListener('click', () => onLogout?.());

  document.getElementById('link-clear-chat')?.addEventListener('click', async () => {
    const { clearChatHistory } = await import('../chat.js');
    await clearChatHistory();
    showToast(t('profile.chat_cleared'), 'success');
  });

  document.getElementById('avatar-edit')?.addEventListener('click', async () => {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/jpeg,image/png,image/webp';
    input.onchange = async () => {
      const file = input.files[0];
      if (!file) return;
      try {
        const blob = await compressImage(file, 256, 0.85);
        const base64 = await toBase64(blob);
        const dataUrl = `data:image/jpeg;base64,${base64}`;
        profile.avatar_url = dataUrl;
        document.getElementById('profile-avatar').innerHTML = `
          <img src="${dataUrl}" alt="">
          <button class="profile-avatar__edit" id="avatar-edit" aria-label="${escapeHtml(t('profile.change_photo'))}">📷</button>
        `;
        bindProfileEvents(profile, onProfileUpdate, onLogout);
        showToast(t('profile.photo_updated'), 'success');
      } catch {
        showToast(t('common.error'), 'error');
      }
    };
    input.click();
  });
}

/**
 * Collect form data and save profile.
 */
async function saveProfileData(existingProfile, onProfileUpdate) {
  const crops = [...document.querySelectorAll('input[name="crops"]:checked')].map(c => c.value);

  const updated = {
    ...existingProfile,
    name: document.getElementById('profile-name')?.value?.trim() || '',
    phone: document.getElementById('profile-phone')?.value?.trim() || '',
    district: document.getElementById('profile-district')?.value?.trim() || '',
    region: document.getElementById('profile-region')?.value || 'Ashanti',
    farm_size: parseFloat(document.getElementById('profile-farm-size')?.value) || 0,
    primary_crops: crops,
    language: existingProfile?.language || 'en',
    avatar_url: existingProfile?.avatar_url || null,
  };

  try {
    const response = await updateProfile(updated);
    if (response.user) Object.assign(updated, response.user);
  } catch {
    // Save locally even if API fails
  }

  await saveProfile(updated);
  if (updated.language) await setLanguage(updated.language);
  onProfileUpdate?.(updated);
  showToast(t('profile.saved'), 'success');
}
