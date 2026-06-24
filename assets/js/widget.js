(() => {
  'use strict';

  if (window.__AI_DOCUMENT_CHATBOT_LOADED__) return;
  window.__AI_DOCUMENT_CHATBOT_LOADED__ = true;

  const script = document.currentScript;
  if (!script || !script.src) return;

  const inferredBase = new URL('../../', script.src).href.replace(/\/$/, '');
  const baseUrl = (script.dataset.baseUrl || inferredBase).replace(/\/$/, '');
  const title = script.dataset.title || 'Ask our documents';
  const greeting = script.dataset.greeting || 'Select a category, then ask a question about its documents.';
  const requestedAccent = script.dataset.accent || '#4f46e5';
  const accent = /^#[0-9a-f]{6}$/i.test(requestedAccent) ? requestedAccent : '#4f46e5';

  const host = document.createElement('div');
  host.id = 'ai-document-chatbot-widget';
  host.style.position = 'fixed';
host.style.right = 'calc(20px + env(safe-area-inset-right, 0px))';
host.style.bottom = 'calc(20px + env(safe-area-inset-bottom, 0px))';
  host.style.zIndex = '2147483647';
  document.body.appendChild(host);

  const root = host.attachShadow({ mode: 'open' });
  root.innerHTML = `
    <style>
      :host { all: initial; }
      *, *::before, *::after { box-sizing: border-box; }
      button, input, select { font: inherit; }
      .launcher {
        width: 58px; height: 58px; border: 0; border-radius: 999px; cursor: pointer;
        display: grid; place-items: center; color: white; background: ${accent};
        box-shadow: 0 14px 35px rgba(15, 23, 42, .28); transition: transform .2s ease;
      }
      .launcher:hover { transform: translateY(-2px); }
      .launcher:focus-visible, .send:focus-visible, select:focus-visible, input:focus-visible, .close:focus-visible {
        outline: 3px solid rgba(99, 102, 241, .28); outline-offset: 2px;
      }
     .panel {
  position: absolute;
  right: 0;
  bottom: 72px;
  width: min(380px, calc(100vw - 28px));
  height: min(610px, calc(100dvh - 110px));
  max-height: calc(100dvh - 110px);
  min-height: 0;

  display: none;
  grid-template-rows: auto auto minmax(0, 1fr) auto;
  overflow: hidden;

  border: 1px solid #e2e8f0;
  border-radius: 20px;
  background: #fff;
  box-shadow: 0 24px 70px rgba(15, 23, 42, .25);
  color: #0f172a;

  font-family: Inter, ui-sans-serif, system-ui, -apple-system,
    BlinkMacSystemFont, "Segoe UI", sans-serif;
}
      .panel.open { display: grid; animation: appear .18s ease-out; }
      @keyframes appear { from { opacity: 0; transform: translateY(8px) scale(.98); } to { opacity: 1; transform: none; } }
      .header { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 18px; color: #fff; background: ${accent}; }
      .header-title { margin: 0; font-size: 16px; font-weight: 750; }
      .header-subtitle { margin: 3px 0 0; font-size: 11px; opacity: .82; }
.close {
  width: 44px;
  height: 44px;
  flex: 0 0 44px;
  border: 0;
  padding: 0;
  cursor: pointer;
  color: white;
  background: transparent;
  border-radius: 10px;
  display: grid;
  place-items: center;
  touch-action: manipulation;
}
      .category-wrap { padding: 12px 14px; border-bottom: 1px solid #e2e8f0; background: #f8fafc; }
      .category-wrap label { display: block; margin-bottom: 6px; font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: .06em; }
      select {
  width: 100%;
  min-height: 44px;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  padding: 9px 10px;
  background: #fff;
  color: #0f172a;
  font-size: 16px;
}
    .messages {
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  -webkit-overflow-scrolling: touch;
  padding: 16px 14px;
  background: #f8fafc;
  scroll-behavior: smooth;
}
      .message { max-width: 86%; margin: 0 0 11px; padding: 10px 12px; border-radius: 14px; font-size: 13px; line-height: 1.48; white-space: pre-wrap; overflow-wrap: anywhere; }
      .bot { margin-right: auto; border: 1px solid #e2e8f0; border-bottom-left-radius: 4px; background: #fff; color: #334155; }
      .user { margin-left: auto; border-bottom-right-radius: 4px; background: ${accent}; color: #fff; }
      .status { color: #64748b; font-style: italic; }
   .composer {
  min-width: 0;
  display: grid;
  grid-template-columns: minmax(0, 1fr) 48px;
  gap: 8px;
  padding: 12px;
  border-top: 1px solid #e2e8f0;
  background: #fff;
}
     input {
  width: 100%;
  min-width: 0;
  min-height: 44px;
  border: 1px solid #cbd5e1;
  border-radius: 11px;
  padding: 10px 11px;
  color: #0f172a;
  background: #fff;
  font-size: 16px;
  line-height: 1.3;
  appearance: none;
  -webkit-appearance: none;
}
      input:disabled { background: #f1f5f9; cursor: not-allowed; }
   .send {
  width: 48px;
  min-width: 48px;
  min-height: 44px;
  border: 0;
  border-radius: 11px;
  padding: 0;
  cursor: pointer;
  background: ${accent};
  color: #fff;
  font-weight: 700;
  display: grid;
  place-items: center;
  touch-action: manipulation;
}
      .send:disabled { cursor: not-allowed; opacity: .55; }
    @media (max-width: 600px) {
  .panel {
    position: fixed;
    top: var(--ai-chat-viewport-top, 0px);
    left: var(--ai-chat-viewport-left, 0px);
    right: auto;
    bottom: auto;

    width: var(--ai-chat-viewport-width, 100vw);
    height: var(--ai-chat-viewport-height, 100dvh);
    max-width: none;
    max-height: none;

    border: 0;
    border-radius: 0;
  }

  .header {
    padding-top: calc(10px + env(safe-area-inset-top, 0px));
    padding-right: calc(12px + env(safe-area-inset-right, 0px));
    padding-left: calc(16px + env(safe-area-inset-left, 0px));
  }

  .category-wrap {
    padding-right: calc(14px + env(safe-area-inset-right, 0px));
    padding-left: calc(14px + env(safe-area-inset-left, 0px));
  }

  .messages {
    padding-right: calc(14px + env(safe-area-inset-right, 0px));
    padding-left: calc(14px + env(safe-area-inset-left, 0px));
  }

  .composer {
    padding-top: 10px;
    padding-right: calc(10px + env(safe-area-inset-right, 0px));
    padding-bottom: calc(10px + env(safe-area-inset-bottom, 0px));
    padding-left: calc(10px + env(safe-area-inset-left, 0px));
  }

  .launcher {
    width: 54px;
    height: 54px;
  }
}
      @media (prefers-reduced-motion: reduce) { * { animation: none !important; transition: none !important; scroll-behavior: auto !important; } }
    </style>
    <section class="panel" role="dialog" aria-modal="false" aria-label="${escapeAttribute(title)}">
      <header class="header">
        <div><h2 class="header-title"></h2><p class="header-subtitle">Grounded in uploaded documents</p></div>
        <button class="close" type="button" aria-label="Close chatbot">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
      </header>
      <div class="category-wrap">
        <label for="ai-chat-category">Category</label>
        <select id="ai-chat-category" disabled><option value="">Loading categories…</option></select>
      </div>
      <div class="messages" aria-live="polite"></div>
      <form class="composer">
        <input type="text" maxlength="1000" placeholder="Select a category first" aria-label="Your question" disabled>
        <button class="send" type="submit" disabled aria-label="Send question">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M21 3L10 14M21 3l-7 18-4-7-7-4 18-7z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </button>
      </form>
    </section>
    <button class="launcher" type="button" aria-label="Open chatbot" aria-expanded="false">
      <svg class="chat-icon" width="26" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M8 10h8M8 14h5M6.5 19l-3 2v-5.5A8.5 8.5 0 1112 20H6.5z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>
  `;

  const panel = root.querySelector('.panel');
  const launcher = root.querySelector('.launcher');
  const close = root.querySelector('.close');
  const heading = root.querySelector('.header-title');
  const select = root.querySelector('select');
  const messages = root.querySelector('.messages');
  const form = root.querySelector('form');
  const input = root.querySelector('input');
  const send = root.querySelector('.send');
  let busy = false;
let pageScrollPosition = 0;
let savedBodyStyles = null;
let savedHtmlOverflow = '';
  heading.textContent = title;
  appendMessage(greeting, 'bot');

launcher.addEventListener('click', () => {
  if (panel.classList.contains('open')) {
    closePanel();
  } else {
    openPanel();
  }
});

close.addEventListener('click', closePanel);
  close.addEventListener('click', () => {
    panel.classList.remove('open');
    launcher.setAttribute('aria-expanded', 'false');
    launcher.focus();
  });

document.addEventListener('keydown', (event) => {
  if (
    event.key === 'Escape' &&
    panel.classList.contains('open')
  ) {
    closePanel();
  }
});
  select.addEventListener('change', () => {
    const enabled = Boolean(select.value);
    input.disabled = !enabled;
    send.disabled = !enabled || busy;
    input.placeholder = enabled ? 'Ask a question…' : 'Select a category first';
    if (enabled) {
      messages.textContent = '';
      appendMessage(`You selected “${select.options[select.selectedIndex].text}”. What would you like to know?`, 'bot');
      input.focus();
    }
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const message = input.value.trim();
    const categoryId = Number(select.value);
    if (!message || !categoryId || busy) return;

    appendMessage(message, 'user');
    input.value = '';
    setBusy(true);
    const pending = appendMessage('Searching the selected documents…', 'bot status');

    try {
      const response = await fetch(`${baseUrl}/api/chat.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ category_id: categoryId, message })
      });
      const data = await response.json().catch(() => ({}));
      pending.remove();

      if (!response.ok) {
        throw new Error(data.error || 'Unable to get an answer.');
      }

      appendMessage(data.answer || 'No answer was returned.', 'bot');
    } catch (error) {
      pending.remove();
      appendMessage(error instanceof Error ? error.message : 'Unable to get an answer.', 'bot');
    } finally {
      setBusy(false);
      input.focus();
    }
  });

function updateMobileViewport() {
  const viewport = window.visualViewport;

  const viewportHeight = viewport
    ? viewport.height
    : window.innerHeight;

  const viewportWidth = viewport
    ? viewport.width
    : window.innerWidth;

  const viewportTop = viewport
    ? viewport.offsetTop
    : 0;

  const viewportLeft = viewport
    ? viewport.offsetLeft
    : 0;

  host.style.setProperty(
    '--ai-chat-viewport-height',
    `${Math.round(viewportHeight)}px`
  );

  host.style.setProperty(
    '--ai-chat-viewport-width',
    `${Math.round(viewportWidth)}px`
  );

  host.style.setProperty(
    '--ai-chat-viewport-top',
    `${Math.round(viewportTop)}px`
  );

  host.style.setProperty(
    '--ai-chat-viewport-left',
    `${Math.round(viewportLeft)}px`
  );

  if (panel.classList.contains('open')) {
    requestAnimationFrame(() => {
      messages.scrollTop = messages.scrollHeight;
    });
  }
}

function isMobileWidget() {
  return window.matchMedia('(max-width: 600px)').matches;
}

function lockPageScroll() {
  if (!isMobileWidget() || savedBodyStyles !== null) {
    return;
  }

  pageScrollPosition = window.scrollY;

  savedBodyStyles = {
    position: document.body.style.position,
    top: document.body.style.top,
    left: document.body.style.left,
    right: document.body.style.right,
    width: document.body.style.width,
    overflow: document.body.style.overflow
  };

  savedHtmlOverflow = document.documentElement.style.overflow;

  document.documentElement.style.overflow = 'hidden';
  document.body.style.position = 'fixed';
  document.body.style.top = `-${pageScrollPosition}px`;
  document.body.style.left = '0';
  document.body.style.right = '0';
  document.body.style.width = '100%';
  document.body.style.overflow = 'hidden';
}

function unlockPageScroll() {
  if (savedBodyStyles === null) {
    return;
  }

  document.documentElement.style.overflow = savedHtmlOverflow;

  document.body.style.position = savedBodyStyles.position;
  document.body.style.top = savedBodyStyles.top;
  document.body.style.left = savedBodyStyles.left;
  document.body.style.right = savedBodyStyles.right;
  document.body.style.width = savedBodyStyles.width;
  document.body.style.overflow = savedBodyStyles.overflow;

  savedBodyStyles = null;

  window.scrollTo(0, pageScrollPosition);
}

function openPanel() {
  updateMobileViewport();
  panel.classList.add('open');
  launcher.setAttribute('aria-expanded', 'true');

  lockPageScroll();

  if (select.value) {
    window.setTimeout(() => input.focus(), 100);
  }
}

function closePanel() {
  panel.classList.remove('open');
  launcher.setAttribute('aria-expanded', 'false');

  unlockPageScroll();
  launcher.focus();
}

updateMobileViewport();

window.addEventListener('resize', updateMobileViewport);
window.addEventListener('orientationchange', updateMobileViewport);

if (window.visualViewport) {
  window.visualViewport.addEventListener(
    'resize',
    updateMobileViewport
  );

  window.visualViewport.addEventListener(
    'scroll',
    updateMobileViewport
  );
}
  loadCategories();

  async function loadCategories() {
    try {
      const response = await fetch(`${baseUrl}/api/categories.php`, { method: 'GET' });
      const data = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(data.error || 'Unable to load categories.');

      select.textContent = '';
      const placeholder = document.createElement('option');
      placeholder.value = '';
      placeholder.textContent = data.categories?.length ? 'Select a category' : 'No categories available';
      select.appendChild(placeholder);

      for (const category of data.categories || []) {
        const option = document.createElement('option');
        option.value = String(category.id);
        option.textContent = category.name;
        select.appendChild(option);
      }
      select.disabled = !(data.categories || []).length;
    } catch (error) {
      select.innerHTML = '<option value="">Categories unavailable</option>';
      select.disabled = true;
      appendMessage(error instanceof Error ? error.message : 'Unable to load categories.', 'bot');
    }
  }

  function appendMessage(text, classes) {
    const node = document.createElement('div');
    node.className = `message ${classes}`;
    node.textContent = text;
    messages.appendChild(node);
    messages.scrollTop = messages.scrollHeight;
    return node;
  }

  function setBusy(value) {
    busy = value;
    select.disabled = value;
    input.disabled = value || !select.value;
    send.disabled = value || !select.value;
  }

  function escapeAttribute(value) {
    return String(value).replace(/[&<>"']/g, (character) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[character]);
  }
})();
