/**
 * SOILIQ Chat Module
 * Message sending, markdown rendering, and per-user history management.
 */

import { getAll, put, get } from './storage.js';
import { sendChatMessage, resetChatSession, fetchChatHistory, clearChatHistoryServer } from './api.js';
import { isOnline } from './offline.js';
import { getLanguage } from './language.js';

let activeUserId = null;

function historyKey(userId = activeUserId) {
  return `chat_history_${userId}`;
}

function requireUserId() {
  if (!activeUserId) {
    throw new Error('Chat user not initialized');
  }
  return activeUserId;
}

/**
 * Bind chat storage to the logged-in user (call after auth).
 */
export function initChatForUser(userId) {
  activeUserId = userId ? Number(userId) : null;
}

/**
 * Load chat history for the current user (server first, then local cache).
 */
export async function loadChatHistory() {
  const userId = requireUserId();
  const key = historyKey(userId);

  if (isOnline()) {
    try {
      const data = await fetchChatHistory();
      if (Array.isArray(data.history)) {
        await put('settings', { key, value: data.history });
        return data.history;
      }
    } catch {
      // Fall back to local cache when offline or request fails.
    }
  }

  const stored = await get('settings', key);
  if (stored && Array.isArray(stored.value)) {
    return stored.value;
  }

  const messages = await getAll('chat_messages', 200);
  return messages
    .filter(m => Number(m.userId) === userId)
    .sort((a, b) => a.timestamp - b.timestamp)
    .slice(-50);
}

/**
 * Save full chat history for the current user.
 */
export async function saveChatHistory(messages) {
  const userId = requireUserId();
  await put('settings', { key: historyKey(userId), value: messages });
}

/**
 * Append a message to history.
 */
export async function appendMessage(role, content) {
  const userId = requireUserId();
  const history = await loadChatHistory();
  const msg = { role, content, timestamp: Date.now(), userId };
  history.push(msg);
  await saveChatHistory(history);
  await put('chat_messages', msg);
  return msg;
}

/**
 * Clear chat history for the current user.
 */
export async function clearChatHistory() {
  requireUserId();
  await saveChatHistory([]);

  try {
    if (isOnline()) {
      await clearChatHistoryServer();
    } else {
      await resetChatSession();
    }
  } catch {
    // Server clear optional when offline.
  }
}

/**
 * Send message to API and return assistant reply.
 */
export async function sendMessage(text, profile = null) {
  const history = await loadChatHistory();
  const language = getLanguage();

  const response = await sendChatMessage({
    message: text,
    language,
    history: history.map(m => ({ role: m.role, content: m.content })),
    context: profile ? {
      name: profile.name,
      region: profile.region,
      district: profile.district,
      farm_size: profile.farm_size,
      primary_crops: profile.primary_crops,
    } : null,
  });

  return response;
}

/**
 * Render simple markdown to safe HTML.
 */
export function renderMarkdown(text) {
  let html = text
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');

  html = html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
  html = html.replace(/\*(.+?)\*/g, '<em>$1</em>');
  html = html.replace(/^- (.+)$/gm, '<li>$1</li>');
  html = html.replace(/(<li>.*<\/li>\n?)+/g, (match) => `<ul>${match}</ul>`);
  html = html.replace(/\n/g, '<br>');

  return html;
}

/**
 * Get suggested prompts for the chat interface.
 */
export function getSuggestedPrompts(lang = 'en') {
  const prompts = {
    en: [
      'What should I plant this season?',
      'How do I improve my soil?',
      'When should I apply fertilizer?',
      'How to control fall armyworm?',
    ],
    twi: [
      'Bɛn na mede sugu afifide yi?',
      'Me dɛn na metumi ama me asase ayɛ?',
      'Bɛn na mede gu afifude mu?',
      'Me dɛn na mebobɔ armyworm?',
    ],
    dagbani: [
      'Shɛli din gbu kpani?',
      'Ni n ti tihi?',
      'Shɛli din fertilizer?',
      'Ni n ti armyworm?',
    ],
  };
  return prompts[lang] || prompts.en;
}

/**
 * Get quick reply chips based on last assistant message.
 */
export function getQuickReplies(lastMessage = '') {
  const lower = lastMessage.toLowerCase();
  if (lower.includes('plant') || lower.includes('season')) {
    return ['Tell me about maize', 'What about cassava?', 'Fertilizer for planting'];
  }
  if (lower.includes('pest') || lower.includes('armyworm')) {
    return ['Organic treatment?', 'When to spray?', 'Prevention tips'];
  }
  if (lower.includes('soil')) {
    return ['NPK recommendation?', 'Organic options?', 'Analyze my soil'];
  }
  return ['Tell me more', 'What about costs?', 'Thanks!'];
}

/**
 * Format message timestamp.
 */
export function formatMsgTime(timestamp) {
  return new Date(timestamp).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

/**
 * Queue message for offline sync.
 */
export async function queueChatMessage(text) {
  await put('upload_queue', {
    type: 'chat',
    data: { message: text, language: getLanguage() },
    status: 'pending',
    createdAt: Date.now(),
  });
}

/**
 * Check if chat can send (online or queue).
 */
export function canSendMessage() {
  return true;
}
