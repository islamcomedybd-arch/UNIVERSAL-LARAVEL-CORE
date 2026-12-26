<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>AI Messaging Inbox</title>
    <style>
        :root{color-scheme:light;--ink:#172b3a;--muted:#667887;--line:#dce5eb;--brand:#0b5266;--soft:#eef5f7;--bg:#f5f8fa}
        *{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.5 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
        header{height:68px;background:#082d3b;color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 24px;gap:16px}
        header strong{font-size:17px;letter-spacing:.2px}header a{color:#d8edf2;text-decoration:none}
        main{max-width:1440px;margin:24px auto;padding:0 20px}
        .toolbar{display:flex;justify-content:space-between;align-items:center;gap:14px;margin-bottom:16px;flex-wrap:wrap}
        .toolbar h1{font-size:23px;margin:0}.toolbar select,.search input{border:1px solid var(--line);border-radius:9px;padding:10px 12px;background:#fff;color:var(--ink)}
        .layout{display:grid;grid-template-columns:360px minmax(0,1fr);min-height:690px;background:#fff;border:1px solid var(--line);border-radius:14px;overflow:hidden;box-shadow:0 8px 30px #0b30400a}
        .sidebar{border-right:1px solid var(--line);display:flex;flex-direction:column;min-width:0}
        .filters{display:flex;gap:6px;padding:14px;border-bottom:1px solid var(--line);flex-wrap:wrap}
        .filters button,.action{border:1px solid var(--line);background:#fff;border-radius:8px;padding:7px 10px;color:var(--ink);cursor:pointer}
        .filters button[aria-pressed=true]{background:var(--soft);border-color:#a9cbd3;color:var(--brand);font-weight:650}
        .search{padding:12px 14px;border-bottom:1px solid var(--line)}.search input{width:100%}
        #conversation-list{overflow:auto;max-height:610px}
        .conversation{width:100%;text-align:left;border:0;border-bottom:1px solid #edf1f4;background:#fff;padding:14px;cursor:pointer;color:inherit}
        .conversation:hover,.conversation[aria-current=true]{background:#f1f7f8}
        .conversation .top{display:flex;justify-content:space-between;gap:8px;font-weight:650}.conversation .sub{color:var(--muted);font-size:12px;margin-top:3px}.conversation .preview{color:#465b69;margin-top:7px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .pill{font-size:11px;border-radius:99px;background:#edf2f5;padding:2px 7px;color:#405564;white-space:nowrap}
        .detail{display:flex;flex-direction:column;min-width:0;min-height:690px}
        .detail-head{padding:17px 20px;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap}
        .detail-head h2{font-size:17px;margin:0}.detail-head p{margin:3px 0 0;color:var(--muted);font-size:12px}
        .actions{display:flex;gap:7px;flex-wrap:wrap}.action.primary{background:var(--brand);border-color:var(--brand);color:#fff}
        #messages{padding:20px;display:flex;flex-direction:column;gap:10px;flex:1;overflow:auto;max-height:520px;background:linear-gradient(#fff,#fbfdfe)}
        .message{max-width:min(78%,680px);border:1px solid var(--line);border-radius:12px;padding:10px 12px;white-space:pre-wrap;overflow-wrap:anywhere}
        .message.inbound{align-self:flex-start;background:#f0f5f7}.message.outbound{align-self:flex-end;background:#e8f5f2;border-color:#cce5dc}
        .message small{display:block;color:var(--muted);font-size:11px;margin-top:6px}
        .composer{border-top:1px solid var(--line);padding:14px;display:flex;gap:10px}.composer textarea{flex:1;min-height:48px;max-height:130px;resize:vertical;border:1px solid var(--line);border-radius:9px;padding:11px;font:inherit}
        .composer button{border:0;background:var(--brand);color:white;border-radius:9px;padding:0 18px;font-weight:650;cursor:pointer}.composer button:disabled{opacity:.45;cursor:not-allowed}.template-fields{display:grid;grid-template-columns:1fr 100px;gap:7px;align-items:start;min-width:210px}.template-fields input,.template-fields textarea{width:100%;border:1px solid var(--line);border-radius:7px;padding:8px;font:inherit}.template-fields textarea{grid-column:1/-1}
        .empty{padding:28px;color:var(--muted);text-align:center}.notice{margin:0 0 12px;padding:10px 12px;border-radius:9px;background:#fff4df;color:#735116;display:none}
        @media(max-width:800px){main{padding:0 10px;margin:12px auto}.layout{grid-template-columns:1fr}.sidebar{border-right:0;border-bottom:1px solid var(--line)}#conversation-list{max-height:300px}.detail{min-height:520px}#messages{max-height:420px}.message{max-width:90%}header{padding:0 14px}}
    </style>
</head>
<body>
<header>
    <strong>Universal Core · AI Messaging</strong>
    <nav><a href="{{ url('/admin/ai-messaging/leads') }}?tenant_id={{ $selectedTenantId }}">Lead pipeline</a> · <a href="{{ url('/admin/ai-messaging/channels') }}?tenant_id={{ $selectedTenantId }}">Channel connections</a> · <a href="{{ url('/dashboard') }}">Dashboard</a></nav>
</header>
<main>
    <div class="toolbar">
        <h1>Unified Inbox</h1>
        <label>
            <span class="sr-only">Workspace</span>
            <select id="tenant-select" aria-label="Workspace">
                @foreach ($tenants as $tenant)
                    <option value="{{ $tenant['id'] }}" @selected($tenant['id'] === $selectedTenantId)>{{ $tenant['name'] }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <p id="notice" class="notice" role="status"></p>
    <section class="layout" aria-label="Customer conversations">
        <aside class="sidebar">
            <nav class="filters" aria-label="Conversation status">
                <button type="button" data-status="" aria-pressed="true">All</button>
                <button type="button" data-status="open" aria-pressed="false">Open</button>
                <button type="button" data-status="pending" aria-pressed="false">Pending</button>
                <button type="button" data-status="closed" aria-pressed="false">Closed</button>
            </nav>
            <div class="search"><input id="search" type="search" placeholder="Search customers or contact IDs" aria-label="Search conversations"></div>
            <div id="conversation-list" aria-live="polite"><p class="empty">Loading conversations…</p></div>
        </aside>
        <section class="detail" aria-label="Selected conversation">
            <div class="detail-head">
                <div><h2 id="customer-title">Select a conversation</h2><p id="customer-subtitle">Messages will appear here.</p></div>
                <div id="actions" class="actions"></div>
            </div>
            <div id="messages"><p class="empty">Choose a customer conversation to view the message history.</p></div>
            <form id="composer" class="composer">
                <textarea id="reply" maxlength="4000" placeholder="Write a reply…" aria-label="Reply message" disabled></textarea>
                <details id="template-fields" class="template-fields" hidden>
                    <summary style="grid-column:1/-1;cursor:pointer">WhatsApp approved template</summary>
                    <input id="template-name" maxlength="512" placeholder="Template name" aria-label="WhatsApp template name">
                    <input id="template-language" maxlength="20" value="en_US" placeholder="en_US" aria-label="Template language">
                    <textarea id="template-components" rows="3" placeholder="Optional template components JSON, e.g. []" aria-label="Template components JSON"></textarea>
                </details>
                <label class="action" for="attachment-file" title="Add a private internal file">Attach file</label>
                <input id="attachment-file" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.docx,.xlsx" hidden>
                <button id="send" type="submit" disabled>Send</button>
            </form>
            <p id="attachment-note" class="hint" style="padding:0 14px 12px;margin:0">Attachments are private internal inbox files; they are not sent to customers.</p>
        </section>
    </section>
</main>
<script>
(() => {
    const tenantId = @json($selectedTenantId);
    const userId = @json($userId);
    const canReply = @json($canReply);
    const canAssign = @json($canAssign);
    const canManage = @json($canManage);
    const api = '/api/ai-messaging/inbox';
    const list = document.getElementById('conversation-list');
    const messages = document.getElementById('messages');
    const notice = document.getElementById('notice');
    const reply = document.getElementById('reply');
    const send = document.getElementById('send');
    const actions = document.getElementById('actions');
    let selectedId = null;
    let currentStatus = '';
    let searchTerm = '';
    let busy = false;
    let activeRealtimeChannel = null;

    const headers = {'Accept':'application/json','Content-Type':'application/json','X-Tenant-ID':String(tenantId),'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content};
    const showNotice = (text) => { notice.textContent = text; notice.style.display = text ? 'block' : 'none'; };
    const request = async (url, options = {}) => {
        const response = await fetch(url, {credentials:'same-origin', ...options, headers:{...headers, ...(options.headers || {})}});
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(payload.message || 'The request could not be completed.');
        return payload;
    };
    const time = (value) => value ? new Date(value).toLocaleString() : '';
    const button = (label, callback, primary = false) => {
        const element = document.createElement('button');
        element.type = 'button'; element.className = primary ? 'action primary' : 'action';
        element.textContent = label; element.addEventListener('click', callback); actions.append(element);
    };

    async function loadList() {
        const params = new URLSearchParams({per_page:'50'});
        if (currentStatus) params.set('status', currentStatus);
        if (searchTerm) params.set('q', searchTerm);
        const result = await request(api + '/conversations?' + params.toString());
        list.replaceChildren();
        if (!result.data || result.data.length === 0) {
            const empty = document.createElement('p'); empty.className = 'empty'; empty.textContent = 'No conversations found.';
            list.append(empty); return;
        }
        for (const item of result.data) {
            const element = document.createElement('button');
            element.type = 'button'; element.className = 'conversation';
            element.setAttribute('aria-current', String(item.id === selectedId));
            const top = document.createElement('div'); top.className = 'top';
            const name = document.createElement('span'); name.textContent = item.customer_name || item.external_contact_id;
            const state = document.createElement('span'); state.className = 'pill'; state.textContent = item.status;
            top.append(name, state);
            const sub = document.createElement('div'); sub.className = 'sub'; sub.textContent = item.provider + ' · ' + item.channel_label + ' · ' + time(item.last_message_at);
            const preview = document.createElement('div'); preview.className = 'preview'; preview.textContent = item.external_contact_id;
            element.append(top, sub, preview);
            element.addEventListener('click', () => selectConversation(item.id));
            list.append(element);
        }
    }

    async function loadConversation() {
        if (!selectedId) return;
        const result = await request(api + '/conversations/' + selectedId);
        const record = result.data;
        document.getElementById('customer-title').textContent = record.customer_name || record.external_contact_id;
        document.getElementById('customer-subtitle').textContent = record.channel_label || record.external_contact_id;
        document.getElementById('template-fields').hidden = record.channel_provider !== 'whatsapp';
        messages.replaceChildren();
        const rows = (result.messages || []).slice().reverse();
        if (rows.length === 0) {
            const empty = document.createElement('p'); empty.className = 'empty'; empty.textContent = 'No messages yet.'; messages.append(empty);
        }
        for (const row of rows) {
            const bubble = document.createElement('article');
            bubble.className = 'message ' + (row.direction === 'inbound' ? 'inbound' : 'outbound');
            const body = document.createElement('div'); body.textContent = row.body || '[' + row.message_type + ']';
            const meta = document.createElement('small'); meta.textContent = (row.direction === 'inbound' ? 'Customer' : 'Business') + ' · ' + time(row.created_at) + (row.delivery_status ? ' · ' + row.delivery_status : '');
            bubble.append(body, meta);
            for (const attachment of (row.attachments || [])) {
                const link = document.createElement('a');
                link.href = attachment.download_url;
                link.textContent = '📎 ' + attachment.name + ' (' + Math.ceil(attachment.size_bytes / 1024) + ' KB)';
                link.target = '_blank'; link.rel = 'noopener'; link.style.display = 'block'; link.style.marginTop = '7px';
                bubble.append(link);
            }
            messages.append(bubble);
        }
        messages.scrollTop = messages.scrollHeight;
        actions.replaceChildren();
        if (canAssign && record.assigned_user_id !== userId) {
            button('Assign to me', async () => {
                await request(api + '/conversations/' + selectedId + '/assignment', {method:'POST', body:JSON.stringify({user_id:userId})});
                await refresh();
            });
        }
        if (canManage && record.status !== 'pending') button('Mark pending', () => setStatus('pending'));
        if (canManage && record.status !== 'closed') button('Close', () => setStatus('closed'));
        if (canManage && record.status === 'closed') button('Reopen', () => setStatus('open'));
        reply.disabled = !canReply || record.status === 'closed';
        send.disabled = reply.disabled;
    }

    function subscribeRealtime() {
        if (!window.Echo || !selectedId) return;
        if (activeRealtimeChannel) window.Echo.leave(activeRealtimeChannel);
        activeRealtimeChannel = 'tenants.' + tenantId + '.ai-messaging.' + selectedId;
        window.Echo.private(activeRealtimeChannel).listen('.ai-messaging.inbox.updated', (event) => {
            if (Number(event.tenant_id) === Number(tenantId) && Number(event.conversation_id) === Number(selectedId)) {
                refresh();
            }
        });
    }

    async function selectConversation(id) {
        selectedId = id; showNotice('');
        subscribeRealtime();
        try { await loadList(); await loadConversation(); }
        catch (error) { showNotice(error.message); }
    }

    async function setStatus(status) {
        try {
            await request(api + '/conversations/' + selectedId + '/status', {method:'PATCH', body:JSON.stringify({status})});
            await refresh();
        } catch (error) { showNotice(error.message); }
    }

    async function refresh() {
        if (busy) return;
        busy = true;
        try { await loadList(); if (selectedId) await loadConversation(); }
        catch (error) { showNotice(error.message); }
        finally { busy = false; }
    }

    document.getElementById('tenant-select').addEventListener('change', (event) => {
        window.location.href = '?tenant_id=' + encodeURIComponent(event.target.value);
    });
    document.querySelectorAll('[data-status]').forEach((tab) => tab.addEventListener('click', async () => {
        currentStatus = tab.dataset.status;
        document.querySelectorAll('[data-status]').forEach((item) => item.setAttribute('aria-pressed', String(item === tab)));
        selectedId = null; await refresh();
    }));
    let searchTimer;
    document.getElementById('search').addEventListener('input', (event) => {
        clearTimeout(searchTimer); searchTerm = event.target.value.trim();
        searchTimer = setTimeout(() => { selectedId = null; refresh(); }, 250);
    });
    document.getElementById('attachment-file').addEventListener('change', async (event) => {
        const file = event.target.files && event.target.files[0];
        if (!file || !selectedId) return;
        const form = new FormData();
        form.append('file', file);
        try {
            const response = await fetch(api + '/conversations/' + selectedId + '/attachments', {
                method: 'POST', credentials: 'same-origin',
                headers: {'Accept':'application/json','X-Tenant-ID':String(tenantId),'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},
                body: form
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(payload.message || 'Attachment upload failed.');
            showNotice(payload.notice || 'Private attachment saved.', true);
            await refresh();
        } catch (error) { showNotice(error.message); }
        finally { event.target.value = ''; }
    });

    document.getElementById('composer').addEventListener('submit', async (event) => {
        event.preventDefault();
        const message = reply.value.trim();
        if (!selectedId || !message || !canReply) return;
        send.disabled = true;
        try {
            const payload = {message};
            const templateName = document.getElementById('template-name').value.trim();
            if (templateName && !document.getElementById('template-fields').hidden) {
                let components;
                try { components = JSON.parse(document.getElementById('template-components').value || '[]'); }
                catch (error) { showNotice('Template components must be valid JSON.'); send.disabled = false; return; }
                if (!Array.isArray(components)) { showNotice('Template components must be a JSON array.'); send.disabled = false; return; }
                payload.template = {
                    name: templateName,
                    language: document.getElementById('template-language').value.trim() || 'en_US',
                    components
                };
            }
            await request(api + '/conversations/' + selectedId + '/messages', {method:'POST', body:JSON.stringify(payload)});
            reply.value = ''; await refresh();
        } catch (error) { showNotice(error.message); }
        finally { send.disabled = reply.disabled; }
    });

    refresh();
    // Keep a low-frequency recovery refresh in case the websocket disconnects or an event is missed.
    window.setInterval(refresh, window.Echo ? 30000 : 8000);
})();
</script>
</body>
</html>
