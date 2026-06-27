/**
 * SOILIQ Chat Page Component
 * AI agronomist chat with typing indicator, markdown, and prompts.
 */

import {
  loadChatHistory, appendMessage, sendMessage, renderMarkdown,
  getSuggestedPrompts, getQuickReplies, formatMsgTime, clearChatHistory,
} from '../chat.js';
import { escapeHtml, showToast } from '../ui.js';
import { t, getLanguage } from '../language.js';
import { addActivity } from '../storage.js';
import { isOnline } from '../offline.js';
import { queueForSync } from '../sync.js';
import { speechToText, textToSpeech } from '../api.js';

let isSending = false;
let mediaRecorder = null;
let audioChunks = [];
let isRecording = false;
let lastReplyWasVoice = false;

/**
 * Render the chat page.
 */
export async function renderChatPage(profile) {
  document.body.classList.add('chat-active');

  const main = document.getElementById('main-content');
  if (!main) return;

  main.innerHTML = `
    <div class="chat-page page-enter">
      <div class="chat-header">
        <div class="chat-header__title">🌾 ${escapeHtml(t('chat.title'))}</div>
        <div class="chat-header__status">${escapeHtml(t('chat.subtitle'))}</div>
      </div>
      <div class="chat-messages" id="chat-messages" role="log" aria-live="polite"></div>
      <div class="chat-chips" id="chat-chips"></div>
      <div class="chat-input-bar">
        <div class="chat-input-bar__actions">
          <button class="chat-input-btn chat-input-btn--voice" id="chat-voice" title="${escapeHtml(t('chat.voice'))}" aria-label="${escapeHtml(t('chat.voice'))}">🎤</button>
        </div>
        <textarea id="chat-input" rows="1" placeholder="${escapeHtml(t('chat.placeholder'))}" aria-label="${escapeHtml(t('chat.placeholder'))}"></textarea>
        <div class="chat-input-bar__actions">
          <button class="chat-input-btn chat-input-btn--send ripple-container" id="chat-send" aria-label="${escapeHtml(t('chat.send'))}">➤</button>
        </div>
      </div>
    </div>
  `;

  await renderMessages();
  bindChatEvents(profile);
}

/**
 * Cleanup when leaving chat page.
 */
export function leaveChatPage() {
  document.body.classList.remove('chat-active');
}

/**
 * Render all messages from history.
 */
async function renderMessages() {
  const container = document.getElementById('chat-messages');
  if (!container) return;

  const history = await loadChatHistory();

  if (!history.length) {
    container.innerHTML = `
      <div class="chat-empty">
        <span class="chat-empty__icon">🌾</span>
        <p class="chat-empty__title">${escapeHtml(t('chat.welcome'))}</p>
        <p class="chat-empty__desc">${escapeHtml(t('chat.welcome_desc'))}</p>
      </div>
    `;
    renderPromptChips(getSuggestedPrompts(getLanguage()));
    return;
  }

  container.innerHTML = history.map((msg, i) => buildMessageHtml(msg, i)).join('');
  scrollToBottom();

  container.querySelectorAll('.chat-msg__copy').forEach(btn => {
    btn.addEventListener('click', () => {
      const idx = parseInt(btn.getAttribute('data-idx'), 10);
      const content = history[idx]?.content || '';
      navigator.clipboard.writeText(content);
      showToast(t('chat.copied'), 'success', 2000);
    });
  });

  const lastAssistant = [...history].reverse().find(m => m.role === 'assistant');
  if (lastAssistant) {
    renderPromptChips(getQuickReplies(lastAssistant.content));
  }
}

/**
 * Build HTML for a single message bubble.
 */
function buildMessageHtml(msg, index) {
  const isUser = msg.role === 'user';
  const content = isUser ? escapeHtml(msg.content) : renderMarkdown(msg.content);
  const time = formatMsgTime(msg.timestamp);

  return `
    <div class="chat-msg chat-msg--${msg.role}">
      <div class="chat-msg__bubble">${content}</div>
      <div class="chat-msg__meta">
        <span class="chat-msg__time">${time}</span>
        ${!isUser ? `<button class="chat-msg__copy" data-idx="${index}" aria-label="${escapeHtml(t('chat.copy'))}">📋 ${escapeHtml(t('chat.copy'))}</button>` : ''}
      </div>
    </div>
  `;
}

/**
 * Render suggested prompt or quick reply chips.
 */
function renderPromptChips(prompts) {
  const container = document.getElementById('chat-chips');
  if (!container) return;

  container.innerHTML = prompts.map(p =>
    `<button class="chat-chip" data-prompt="${escapeHtml(p)}">${escapeHtml(p)}</button>`
  ).join('');

  container.querySelectorAll('.chat-chip').forEach(chip => {
    chip.addEventListener('click', () => {
      const input = document.getElementById('chat-input');
      if (input) {
        input.value = chip.getAttribute('data-prompt');
        input.focus();
      }
    });
  });
}

/**
 * Bind chat input and send events.
 */
function bindChatEvents(profile) {
  const input = document.getElementById('chat-input');
  const sendBtn = document.getElementById('chat-send');

  sendBtn?.addEventListener('click', () => handleSend(profile));
  input?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      handleSend(profile);
    }
  });

  input?.addEventListener('input', () => {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 120) + 'px';
  });

  initVoiceInput(profile);
}

/**
 * Voice input: STT → send → optional TTS reply (Snwolley pipeline).
 */
function initVoiceInput(profile) {
  const voiceBtn = document.getElementById('chat-voice');
  if (!voiceBtn || !navigator.mediaDevices?.getUserMedia) {
    voiceBtn?.setAttribute('disabled', 'true');
    return;
  }

  voiceBtn.addEventListener('click', async () => {
    if (isRecording) {
      stopRecording(profile);
      return;
    }
    await startRecording(profile);
  });
}

async function startRecording(profile) {
  const voiceBtn = document.getElementById('chat-voice');
  try {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
    audioChunks = [];
    mediaRecorder = new MediaRecorder(stream);
    mediaRecorder.ondataavailable = (e) => {
      if (e.data.size > 0) audioChunks.push(e.data);
    };
    mediaRecorder.onstop = async () => {
      stream.getTracks().forEach(t => t.stop());
      const blob = new Blob(audioChunks, { type: 'audio/webm' });
      await handleVoiceInput(blob, profile);
    };
    mediaRecorder.start();
    isRecording = true;
    voiceBtn?.classList.add('chat-input-btn--recording');
    showToast(t('chat.voice_listening'), 'info', 2000);
  } catch {
    showToast(t('chat.voice_error'), 'error');
  }
}

function stopRecording() {
  if (mediaRecorder && isRecording) {
    mediaRecorder.stop();
    isRecording = false;
    document.getElementById('chat-voice')?.classList.remove('chat-input-btn--recording');
  }
}

async function handleVoiceInput(blob, profile) {
  if (!isOnline()) {
    showToast(t('common.offline'), 'warning');
    return;
  }

  try {
    showToast(t('chat.voice_processing'), 'info', 3000);
    const result = await speechToText(blob, getLanguage());
    const input = document.getElementById('chat-input');
    if (input && result.text) {
      input.value = result.text;
      lastReplyWasVoice = true;
      await handleSend(profile);
    }
  } catch (err) {
    showToast(err.message || t('chat.voice_error'), 'error');
  }
}

async function playReplyAudio(text) {
  try {
    const plain = text.replace(/\*\*/g, '').replace(/\*/g, '').replace(/^- /gm, '').slice(0, 500);
    const blob = await textToSpeech(plain);
    const url = URL.createObjectURL(blob);
    const audio = new Audio(url);
    audio.onended = () => URL.revokeObjectURL(url);
    await audio.play();
  } catch {
    // TTS optional — silent fail
  }
}

/**
 * Handle sending a user message.
 */
async function handleSend(profile) {
  if (isSending) return;

  const input = document.getElementById('chat-input');
  const text = input?.value?.trim();
  if (!text) return;

  isSending = true;
  input.value = '';
  input.style.height = 'auto';

  await appendMessage('user', text);
  await renderMessages();
  showTyping(true);

  try {
    if (!isOnline()) {
      showTyping(false);
      await queueForSync('chat', { message: text, language: getLanguage() });
      showToast(t('chat.queued_offline', 'Message queued — will send when online'), 'warning', 4000);
      await renderMessages();
      isSending = false;
      return;
    }

    const response = await sendMessage(text, profile);
    showTyping(false);

    if (response.mock || response.provider === 'demo') {
      const detail = response.api_error ? `: ${response.api_error}` : '';
      showToast((t('chat.demo_mode') || 'Demo mode') + detail, 'info', 5000);
    } else if (response.provider === 'snwolley') {
      showToast(t('chat.snwolley_mode'), 'success', 2000);
    }

    await appendMessage('assistant', response.reply);
    await addActivity('chat_message', t('activity.chat_message'));
    await renderMessages();

    if (lastReplyWasVoice) {
      lastReplyWasVoice = false;
      playReplyAudio(response.reply);
    }
  } catch (err) {
    showTyping(false);
    showToast(err.message || t('common.error'), 'error');
  } finally {
    isSending = false;
  }
}

/**
 * Show or hide typing indicator.
 */
function showTyping(show) {
  const container = document.getElementById('chat-messages');
  if (!container) return;

  const existing = document.getElementById('chat-typing');
  if (existing) existing.remove();

  if (show) {
    container.insertAdjacentHTML('beforeend', `
      <div class="chat-typing" id="chat-typing">
        <div class="chat-typing__dots">
          <span class="chat-typing__dot"></span>
          <span class="chat-typing__dot"></span>
          <span class="chat-typing__dot"></span>
        </div>
        <span style="font-size:var(--font-size-xs);color:var(--color-text-muted)">${escapeHtml(t('chat.typing'))}</span>
      </div>
    `);
    scrollToBottom();
  }
}

/**
 * Scroll messages container to bottom.
 */
function scrollToBottom() {
  const container = document.getElementById('chat-messages');
  if (container) {
    requestAnimationFrame(() => {
      container.scrollTop = container.scrollHeight;
    });
  }
}

/**
 * Export clear for profile page.
 */
export { clearChatHistory };
