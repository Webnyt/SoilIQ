/**
 * SOILIQ API Client
 * Centralized fetch wrapper with CSRF, error handling, and offline detection.
 */

import { assetUrl } from './base.js';

let csrfToken = null;

/**
 * Initialize API client by fetching CSRF token.
 */
export async function initApi() {
  try {
    const data = await request('/auth.php?action=csrf');
    csrfToken = data.csrf_token;
  } catch {
    csrfToken = null;
  }
}

/**
 * Make an API request with standard headers and error handling.
 */
export async function request(endpoint, options = {}) {
  const url = endpoint.startsWith('http')
    ? endpoint
    : assetUrl(endpoint.startsWith('/api') ? endpoint : `/api${endpoint.startsWith('/') ? endpoint : `/${endpoint}`}`);

  const headers = {
    'Accept': 'application/json',
    ...(options.headers || {}),
  };

  if (csrfToken && (options.method === 'POST' || options.method === 'PUT' || options.method === 'DELETE')) {
    headers['X-CSRF-Token'] = csrfToken;
  }

  if (options.body && typeof options.body === 'object' && !(options.body instanceof FormData)) {
    headers['Content-Type'] = 'application/json';
    options.body = JSON.stringify(options.body);
  }

  const response = await safeFetch(url, { credentials: 'same-origin', ...options, headers });

  if (!response.ok) {
    const text = await response.text();
    try {
      const error = JSON.parse(text);
      throw new Error(error.error || `HTTP ${response.status}`);
    } catch (e) {
      if (e instanceof SyntaxError) {
        throw new Error(`Server error (not JSON). Check MAMP is running. Preview: ${text.slice(0, 80)}`);
      }
      throw e;
    }
  }

  const text = await response.text();
  try {
    return JSON.parse(text);
  } catch {
    throw new Error(`Invalid server response. Preview: ${text.slice(0, 80)}`);
  }
}

/**
 * Wrap fetch network errors with a clearer message for local dev.
 */
async function safeFetch(url, options) {
  try {
    return await fetch(url, options);
  } catch (err) {
    if (err instanceof TypeError) {
      throw new Error(
        'Cannot reach the server. Start MAMP and open http://localhost/ — do not open index.html as a file.'
      );
    }
    throw err;
  }
}

/**
 * Fetch current session / profile.
 */
export async function getMe() {
  return request('/auth.php?action=me');
}

/**
 * Login with email and password.
 */
export async function login(email, password) {
  return post('/auth.php?action=login', { email, password });
}

/**
 * Register a new farmer account.
 */
export async function register(payload) {
  return post('/auth.php?action=register', payload);
}

/**
 * Log out current user.
 */
export async function logout() {
  return post('/auth.php?action=logout', {});
}

/**
 * Admin dashboard stats.
 */
export async function getAdminStats() {
  return request(`/admin.php?_=${Date.now()}`);
}

/**
 * Fetch user profile from API.
 */
export async function getProfile() {
  return getMe();
}

/**
 * Fetch weather for coordinates.
 */
export async function getWeather(lat, lon) {
  return request(`/weather.php?lat=${lat}&lon=${lon}`);
}

/**
 * GET request shorthand.
 */
export function get(endpoint) {
  return request(endpoint, { method: 'GET' });
}

/**
 * POST request shorthand.
 */
export function post(endpoint, body) {
  return request(endpoint, { method: 'POST', body });
}

/**
 * Submit image for soil or crop analysis.
 */
export async function analyseImage(type, payload) {
  return post(`/analyse.php?type=${type}`, payload);
}

/**
 * Fetch pest risk assessment for region and crops.
 */
export async function getPestRisks({ region, crops, humidity, temperature, rain_chance, lat, lon }) {
  const params = new URLSearchParams({
    region,
    crops,
    humidity: String(humidity),
    temperature: String(temperature),
    rain_chance: String(rain_chance),
    lat: String(lat),
    lon: String(lon),
  });
  return request(`/pests.php?${params}`);
}

/**
 * Fetch crop calendar with optional crop filter.
 */
export async function getCropCalendar(crops = '') {
  const query = crops ? `?crops=${encodeURIComponent(crops)}` : '';
  return request(`/calendar.php${query}`);
}

/**
 * Send chat message to AI agronomist.
 */
export async function sendChatMessage(payload) {
  return post('/chat.php', payload);
}

/**
 * Load chat history for the logged-in user.
 */
export async function fetchChatHistory() {
  return request('/chat.php?action=history');
}

/**
 * Clear server-side chat history and reset the AI conversation thread.
 */
export async function clearChatHistoryServer() {
  return post('/chat.php?action=clear', {});
}

/**
 * Update farmer profile.
 */
export async function updateProfile(profile) {
  return post('/auth.php?action=update', profile);
}

/**
 * Speech-to-text via Snwolley STT.
 */
export async function speechToText(audioBlob, language = 'en') {
  const url = assetUrl('/api/speech.php?action=stt');
  const form = new FormData();
  form.append('audio', audioBlob, 'recording.webm');
  form.append('language', language);

  const headers = {};
  if (csrfToken) headers['X-CSRF-Token'] = csrfToken;

  const response = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers,
    body: form,
  });

  if (!response.ok) {
    const error = await response.json().catch(() => ({ error: 'STT failed' }));
    throw new Error(error.error || `HTTP ${response.status}`);
  }

  return response.json();
}

/**
 * Text-to-speech via Snwolley TTS — returns audio Blob.
 */
export async function textToSpeech(text) {
  const url = assetUrl('/api/speech.php?action=tts');
  const headers = { 'Content-Type': 'application/json', Accept: 'audio/wav' };
  if (csrfToken) headers['X-CSRF-Token'] = csrfToken;

  const response = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers,
    body: JSON.stringify({ text }),
  });

  if (!response.ok) {
    const error = await response.json().catch(() => ({ error: 'TTS failed' }));
    throw new Error(error.error || `HTTP ${response.status}`);
  }

  return response.blob();
}

/**
 * Reset Snwolley agent conversation on server.
 */
export async function resetChatSession() {
  return post('/chat.php?action=reset', {});
}

/**
 * Get stored CSRF token.
 */
export function getCsrfToken() {
  return csrfToken;
}
