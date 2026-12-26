(() => {
    'use strict';

    const script = document.currentScript;
    if (!script) return;

    const channelId = script.dataset.aiMessagingChannel;
    const publicKey = script.dataset.aiMessagingKey;
    if (!channelId || !publicKey) {
        console.error('[AI Messaging] Missing data-ai-messaging-channel or data-ai-messaging-key.');
        return;
    }

    const scriptUrl = new URL(script.src, window.location.href);
    const apiBase = new URL(script.dataset.apiBase || scriptUrl.origin, window.location.href);
    if (apiBase.protocol !== 'https:' && apiBase.hostname !== 'localhost' && apiBase.hostname !== '127.0.0.1') {
        console.error('[AI Messaging] The widget API must use HTTPS.');
        return;
    }

    const endpoint = apiBase.origin + '/api/ai-messaging/widget/' + encodeURIComponent(channelId);
    const storageKey = 'ai-messaging-widget:' + apiBase.origin + ':' + channelId;
    const state = { visitorId: null, token: null, lastId: 0, busy: false, timer: null };

    const host = document.createElement('div');
    host.setAttribute('data-ai-messaging-widget', '');
    document.body.appendChild(host);
    const root = host.attachShadow ? host.attachShadow({ mode: 'open' }) : host;

    const style = document.createElement('style');
    style.textContent = `
        :host { all: initial; }
        .launcher { position: fixed; right: 22px; bottom: 22px; z-index: 2147483000; border: 0; border-radius: 999px; padding: 14px 19px; background: #123c52; color: #fff; font: 600 15px/1.2 system-ui,sans-serif; box-shadow: 0 5px 24px #0003; cursor: pointer; }
        .panel { position: fixed; right: 22px; bottom: 82px; z-index: 2147483000; width: min(360px, calc(100vw - 28px)); height: min(520px, calc(100vh - 115px)); display: none; flex-direction: column; overflow: hidden; border: 1px solid #dbe3e8; border-radius: 16px; background: #fff; box-shadow: 0 12px 44px #0003; font: 14px/1.45 system-ui,sans-serif; color: #172b36; }
        .panel.open { display: flex; }
        .header { padding: 15px 17px; background: #123c52; color: #fff; font-weight: 650; }
        .messages { flex: 1; overflow-y: auto; padding: 14px; background: #f5f8fa; }
        .message { max-width: 86%; width: fit-content; margin: 0 0 10px; padding: 9px 12px; border-radius: 13px; white-space: pre-wrap; overflow-wrap: anywhere; }
        .inbound { margin-left: auto; background: #dcecf4; }
        .outbound { margin-right: auto; background: #fff; border: 1px solid #e2e8ec; }
        .form { display: flex; gap: 8px; padding: 11px; border-top: 1px solid #e5ebef; }
        .input { min-width: 0; flex: 1; border: 1px solid #cbd6dd; border-radius: 10px; padding: 10px; font: inherit; color: inherit; }
        .send { border: 0; border-radius: 10px; padding: 0 14px; background: #e97828; color: #fff; font: 600 14px system-ui,sans-serif; cursor: pointer; }
        .send:disabled { opacity: .55; cursor: wait; }
        .status { padding: 5px 14px; color: #667985; font: 12px system-ui,sans-serif; }
        @media (max-width: 480px) { .launcher { right: 14px; bottom: 14px; } .panel { right: 8px; bottom: 72px; width: calc(100vw - 16px); height: min(70vh, 560px); } }
    `;

    const launcher = document.createElement('button');
    launcher.className = 'launcher';
    launcher.type = 'button';
    launcher.textContent = script.dataset.label || 'Chat with us';
    launcher.setAttribute('aria-expanded', 'false');

    const panel = document.createElement('section');
    panel.className = 'panel';
    panel.setAttribute('aria-label', 'Customer support chat');
    const header = document.createElement('div');
    header.className = 'header';
    header.textContent = script.dataset.title || 'How can we help?';
    const messages = document.createElement('div');
    messages.className = 'messages';
    messages.setAttribute('aria-live', 'polite');
    const status = document.createElement('div');
    status.className = 'status';
    status.textContent = 'Connecting…';
    const form = document.createElement('form');
    form.className = 'form';
    const input = document.createElement('input');
    input.className = 'input';
    input.type = 'text';
    input.maxLength = 4000;
    input.autocomplete = 'off';
    input.placeholder = 'Write a message…';
    input.setAttribute('aria-label', 'Your message');
    const send = document.createElement('button');
    send.className = 'send';
    send.type = 'submit';
    send.textContent = 'Send';
    form.append(input, send);
    panel.append(header, messages, status, form);
    root.append(style, launcher, panel);

    function appendMessage(item) {
        if (!item || !item.id || Number(item.id) <= state.lastId) return;
        state.lastId = Math.max(state.lastId, Number(item.id));
        const bubble = document.createElement('div');
        bubble.className = 'message ' + (item.direction === 'inbound' ? 'inbound' : 'outbound');
        bubble.textContent = String(item.body || '');
        messages.appendChild(bubble);
        messages.scrollTop = messages.scrollHeight;
    }

    async function request(path, options = {}) {
        const response = await fetch(endpoint + path, {
            ...options,
            mode: 'cors',
            credentials: 'omit',
            headers: { 'Accept': 'application/json', ...(options.body ? { 'Content-Type': 'application/json' } : {}), ...(options.headers || {}) }
        });
        if (!response.ok) throw new Error('Request failed (' + response.status + ').');
        return response.status === 204 ? null : response.json();
    }

    async function connect() {
        let saved = {};
        try { saved = JSON.parse(sessionStorage.getItem(storageKey) || '{}'); } catch (_) {}
        const query = new URLSearchParams({ key: publicKey });
        if (saved.visitorId) query.set('visitor_id', saved.visitorId);
        const data = await request('/bootstrap?' + query.toString());
        state.visitorId = data.visitor_id;
        state.token = data.visitor_token;
        sessionStorage.setItem(storageKey, JSON.stringify({ visitorId: state.visitorId }));
        status.textContent = 'Online';
        await poll();
        if (state.timer) clearInterval(state.timer);
        state.timer = setInterval(poll, Math.max(3000, Number(data.poll_interval_ms) || 4000));
    }

    async function poll() {
        if (!state.token) return;
        try {
            const query = new URLSearchParams({ visitor_id: state.visitorId, visitor_token: state.token, after_id: String(state.lastId) });
            const data = await request('/messages?' + query.toString());
            (data.data || []).forEach(appendMessage);
            status.textContent = 'Online';
        } catch (error) {
            status.textContent = 'Reconnecting…';
            if (String(error.message).includes('(401)')) {
                state.token = null;
                try { await connect(); } catch (_) {}
            }
        }
    }

    launcher.addEventListener('click', () => {
        const open = panel.classList.toggle('open');
        launcher.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) input.focus();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const message = input.value.trim();
        if (!message || state.busy || !state.token) return;
        state.busy = true;
        send.disabled = true;
        try {
            await request('/messages', {
                method: 'POST',
                body: JSON.stringify({ visitor_id: state.visitorId, visitor_token: state.token, message })
            });
            input.value = '';
            await poll();
        } catch (_) {
            status.textContent = 'Message not sent. Please try again.';
        } finally {
            state.busy = false;
            send.disabled = false;
            input.focus();
        }
    });

    connect().catch(() => { status.textContent = 'Chat is temporarily unavailable.'; });
})();
