<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Messaging Channels</title>
    <style>
        :root{--ink:#172b3a;--muted:#667887;--line:#dce5eb;--brand:#0b5266;--soft:#eef5f7;--bg:#f5f8fa}
        *{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.5 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
        header{height:68px;background:#082d3b;color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 24px}header strong{font-size:17px}header a{color:#d8edf2;text-decoration:none}
        main{max-width:1200px;margin:24px auto;padding:0 18px}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px}
        h1{font-size:23px;margin:0}h2{font-size:17px;margin:0 0 12px}.workspace select,input,textarea,select{font:inherit}
        .workspace select,.field input,.field select,.field textarea{width:100%;padding:10px 11px;border:1px solid var(--line);border-radius:8px;background:white;color:var(--ink)}
        .grid{display:grid;grid-template-columns:minmax(300px,420px) minmax(0,1fr);gap:16px;align-items:start}
        .card{background:white;border:1px solid var(--line);border-radius:13px;padding:18px;box-shadow:0 8px 30px #0b30400a}
        .field{display:flex;flex-direction:column;gap:5px;margin-bottom:12px}.field label{font-weight:650}.field small,.hint{color:var(--muted);font-size:12px}
        .field input[type=checkbox]{width:auto}.check{display:flex;gap:8px;align-items:center;margin:9px 0}
        .button{border:1px solid var(--line);background:#fff;border-radius:8px;padding:8px 11px;color:var(--ink);cursor:pointer}
        .button.primary{background:var(--brand);border-color:var(--brand);color:white}.button:disabled{opacity:.5;cursor:not-allowed}
        .row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.notice{padding:10px 12px;border-radius:8px;background:#fff4df;color:#735116;margin-bottom:14px;display:none}.notice.success{background:#eaf7ef;color:#1e6940}
        .channel{border:1px solid var(--line);border-radius:10px;padding:13px;margin-bottom:10px}.channel-head{display:flex;justify-content:space-between;gap:8px;align-items:center}.channel strong{font-size:14px}.meta{color:var(--muted);font-size:12px;margin:4px 0 10px}
        .pill{font-size:11px;border-radius:99px;background:#edf2f5;padding:3px 8px;color:#405564}.pill.enabled{background:#e8f5ed;color:#246a43}.pill.verified{background:#e8f2fb;color:#285a83}
        .code{background:#0b2531;color:#e3f1f5;padding:12px;border-radius:8px;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere;font:12px/1.5 ui-monospace,monospace}
        [hidden]{display:none!important}
        @media(max-width:850px){.grid{grid-template-columns:1fr}main{margin:12px auto;padding:0 10px}header{padding:0 14px}}
    </style>
</head>
<body>
<header><strong>Universal Core · Messaging Channels</strong><nav><a href="{{ url('/admin/ai-messaging/inbox') }}?tenant_id={{ $selectedTenantId }}">Open inbox</a> · <a href="{{ url('/admin/ai-messaging/leads') }}?tenant_id={{ $selectedTenantId }}">Lead pipeline</a></nav></header>
<main>
    <div class="top">
        <h1>Channel connections</h1>
        <label class="workspace">Workspace
            <select id="tenant-select" aria-label="Workspace">
                @foreach ($tenants as $tenant)
                    <option value="{{ $tenant['id'] }}" @selected($tenant['id'] === $selectedTenantId)>{{ $tenant['name'] }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <p id="notice" class="notice" role="status"></p>
    <div class="grid">
        <section class="card">
            <h2>Connect a channel</h2>
            <p class="hint">Credentials are encrypted and never shown again after saving. Every new or updated connection remains disabled until verified.</p>
            <form id="channel-form">
                <div class="field"><label for="provider">Provider</label><select id="provider" required>
                    <option value="messenger">Facebook Messenger</option>
                    <option value="instagram">Instagram Messaging</option>
                    <option value="whatsapp">WhatsApp Cloud API</option>
                    <option value="telegram">Telegram Bot</option>
                    <option value="website">Website Chat</option>
                </select></div>
                <div class="field"><label for="label">Channel name</label><input id="label" maxlength="120" required placeholder="e.g. Main sales inbox"></div>
                <div id="meta-fields">
                    <div class="field" id="account-field"><label id="account-label" for="account-id">Page ID</label><input id="account-id" autocomplete="off"></div>
                    <div class="field"><label for="access-token">Access token</label><input id="access-token" type="password" autocomplete="new-password"></div>
                    <div class="field"><label for="app-secret">Meta app secret</label><input id="app-secret" type="password" autocomplete="new-password"></div>
                    <div class="field"><label for="verify-token">Webhook verify token</label><input id="verify-token" type="password" autocomplete="new-password"><small>Use a long random value; it must match the Meta webhook configuration.</small></div>
                </div>
                <div id="telegram-fields" hidden>
                    <div class="field"><label for="bot-token">Telegram bot token</label><input id="bot-token" type="password" autocomplete="new-password"></div>
                    <div class="field"><label for="telegram-secret">Telegram webhook secret</label><input id="telegram-secret" type="password" autocomplete="new-password"><small>Telegram accepts 1–256 characters; this add-on requires at least 32.</small></div>
                </div>
                <div id="website-fields" hidden>
                    <div class="field"><label for="widget-key">Public widget key</label><input id="widget-key" minlength="32" maxlength="128" autocomplete="off" placeholder="Generate a random key of 32+ characters"></div>
                    <div class="field"><label for="origins">Allowed HTTPS origins</label><textarea id="origins" rows="3" placeholder="https://www.example.com&#10;https://shop.example.com"></textarea><small>One exact origin per line. No paths, ports, wildcards or HTTP.</small></div>
                </div>
                <div id="whatsapp-template-field" hidden>
                    <div class="field"><label for="template-name">Approved WhatsApp follow-up template name</label><input id="template-name" placeholder="customer_follow_up"></div>
                    <div class="field"><label for="template-language">Template language</label><input id="template-language" value="en_US" placeholder="en_US"></div>
                    <div class="field"><label for="template-components">Template components JSON (optional)</label><textarea id="template-components" rows="4" placeholder="[]"></textarea></div>
                    <p class="hint">Only enter templates already approved for this WhatsApp Business account.</p>
                </div>
                <label class="check"><input id="ai-enabled" type="checkbox"> Enable AI replies after channel activation</label>
                <label class="check"><input id="followup-enabled" type="checkbox"> Enable consent-based follow-ups</label>
                <div class="row"><button class="button primary" type="submit">Save channel securely</button><button class="button" type="reset">Clear</button></div>
            </form>
        </section>
        <section class="card">
            <h2>Connected channels</h2>
            <div id="channels"><p class="hint">Loading channel connections…</p></div>
        </section>
    </div>
    <section id="verification-panel" class="card" style="margin-top:16px" hidden>
        <h2>Verification instructions</h2>
        <p id="verification-text" class="hint"></p>
        <pre id="verification-code" class="code"></pre>
        <button id="copy-verification" class="button" type="button">Copy instructions</button>
    </section>
</main>
<script>
(() => {
    const tenantId = @json($selectedTenantId);
    const headers = {'Accept':'application/json','Content-Type':'application/json','X-Tenant-ID':String(tenantId),'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content};
    const notice = document.getElementById('notice');
    const provider = document.getElementById('provider');
    const channels = document.getElementById('channels');
    const verificationPanel = document.getElementById('verification-panel');
    let verificationText = '';
    let verificationCode = '';

    const showNotice = (message, success = false) => {
        notice.textContent = message; notice.className = success ? 'notice success' : 'notice'; notice.style.display = message ? 'block' : 'none';
    };
    const api = async (url, options = {}) => {
        const response = await fetch(url, {credentials:'same-origin', ...options, headers:{...headers, ...(options.headers || {})}});
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(payload.message || 'The request could not be completed.');
        return payload;
    };
    const setVerification = (title, text, code) => {
        verificationText = text; verificationCode = code;
        document.getElementById('verification-text').textContent = title + ' — ' + text;
        document.getElementById('verification-code').textContent = code;
        verificationPanel.hidden = false;
        verificationPanel.scrollIntoView({behavior:'smooth',block:'nearest'});
    };
    const updateFields = () => {
        const value = provider.value;
        document.getElementById('meta-fields').hidden = !['messenger','instagram','whatsapp'].includes(value);
        document.getElementById('telegram-fields').hidden = value !== 'telegram';
        document.getElementById('website-fields').hidden = value !== 'website';
        document.getElementById('whatsapp-template-field').hidden = value !== 'whatsapp';
        const labels = {messenger:'Facebook Page ID',instagram:'Instagram Business Account ID',whatsapp:'WhatsApp Phone Number ID'};
        document.getElementById('account-label').textContent = labels[value] || 'Account ID';
    };
    async function loadChannels() {
        try {
            const result = await api('/api/ai-messaging/channels');
            channels.replaceChildren();
            if (!result.data || result.data.length === 0) {
                const p = document.createElement('p'); p.className='hint'; p.textContent='No channels connected yet.'; channels.append(p); return;
            }
            for (const item of result.data) {
                const card = document.createElement('article'); card.className='channel';
                const head = document.createElement('div'); head.className='channel-head';
                const name = document.createElement('strong'); name.textContent=item.label+' · '+item.provider;
                const state = document.createElement('span'); state.className='pill '+(item.is_enabled?'enabled':''); state.textContent=item.is_enabled?'Enabled':'Disabled';
                head.append(name,state);
                const meta = document.createElement('div'); meta.className='meta';
                meta.textContent=(item.external_account_id || 'No external account ID')+' · '+(item.is_verified?'Verified':'Not verified')+' · AI '+(item.settings.ai_enabled?'on':'off')+' · Follow-ups '+(item.settings.follow_up_enabled?'on':'off');
                const row = document.createElement('div'); row.className='row';
                if (!item.is_enabled && item.is_verified) {
                    const enable = document.createElement('button'); enable.className='button primary'; enable.textContent='Enable';
                    enable.addEventListener('click', async()=>{try{await api('/api/ai-messaging/channels/'+item.id+'/enable',{method:'POST'});showNotice('Channel enabled.',true);await loadChannels();}catch(e){showNotice(e.message);}});
                    row.append(enable);
                }
                if (item.is_enabled) {
                    const disable = document.createElement('button'); disable.className='button'; disable.textContent='Disable';
                    disable.addEventListener('click', async()=>{try{await api('/api/ai-messaging/channels/'+item.id+'/disable',{method:'POST'});showNotice('Channel disabled.',true);await loadChannels();}catch(e){showNotice(e.message);}});
                    row.append(disable);
                }
                if (item.provider === 'telegram' && !item.is_verified) {
                    const verify = document.createElement('button'); verify.className='button'; verify.textContent='Verify Telegram bot';
                    verify.addEventListener('click', async()=>{try{const r=await api('/api/ai-messaging/channels/'+item.id+'/verify-telegram',{method:'POST'});showNotice('Verified Telegram bot '+(r.bot.username?'@'+r.bot.username:''),true);await loadChannels();}catch(e){showNotice(e.message);}});
                    row.append(verify);
                }
                const webhook = document.createElement('button'); webhook.className='button'; webhook.textContent='Webhook URL';
                webhook.addEventListener('click',()=>setVerification('Provider webhook URL','Configure this URL in the provider developer console. Meta GET verification will mark the channel verified; Telegram still requires Bot API setWebhook.',location.origin+'/api/ai-messaging/channels/'+item.id+'/provider-webhook'));
                row.append(webhook);
                card.append(head,meta,row); channels.append(card);
            }
        } catch(error) { showNotice(error.message); }
    }
    document.getElementById('tenant-select').addEventListener('change',e=>{location.href='?tenant_id='+encodeURIComponent(e.target.value);});
    provider.addEventListener('change',updateFields);
    document.getElementById('channel-form').addEventListener('submit',async(event)=>{
        event.preventDefault(); showNotice('');
        const value=provider.value;
        const payload={
            provider:value,
            label:document.getElementById('label').value.trim(),
            settings:{
                ai_enabled:document.getElementById('ai-enabled').checked,
                follow_up_enabled:document.getElementById('followup-enabled').checked
            }
        };
        if(['messenger','instagram','whatsapp'].includes(value)){
            const account=document.getElementById('account-id').value.trim();
            payload.external_account_id=account;
            payload.credentials={
                access_token:document.getElementById('access-token').value,
                app_secret:document.getElementById('app-secret').value,
                webhook_verify_token:document.getElementById('verify-token').value
            };
            if(value==='messenger')payload.credentials.page_id=account;
            if(value==='instagram')payload.credentials.instagram_business_account_id=account;
            if(value==='whatsapp')payload.credentials.phone_number_id=account;
        }else if(value==='telegram'){
            payload.credentials={
                bot_token:document.getElementById('bot-token').value,
                telegram_webhook_secret:document.getElementById('telegram-secret').value
            };
        }else{
            payload.settings.widget_public_key=document.getElementById('widget-key').value.trim();
            payload.settings.allowed_origins=document.getElementById('origins').value.split(/\r?\n/).map(x=>x.trim()).filter(Boolean);
        }
        if(value==='whatsapp'){
            const name=document.getElementById('template-name').value.trim();
            if(name){
                let components;
                try{components=JSON.parse(document.getElementById('template-components').value||'[]');}
                catch(error){showNotice('Template components must be valid JSON.');return;}
                if(!Array.isArray(components)){showNotice('Template components must be a JSON array.');return;}
                payload.settings.whatsapp_follow_up_template={
                    name,
                    language:document.getElementById('template-language').value.trim()||'en_US',
                    components
                };
            }
        }
        try{
            const result=await api('/api/ai-messaging/channels',{method:'POST',body:JSON.stringify(payload)});
            showNotice('Channel credentials saved securely. It remains disabled until verified.',true);
            if(result.website_verification){
                const verifyUrl=location.origin+'/api/ai-messaging/channels/'+result.data.id+'/verify-website?key='+encodeURIComponent(payload.settings.widget_public_key);
                const snippet='// Publish the exact token at '+result.website_verification.file_path+' on your website.\n// Then run this from a browser opened on an allowed origin:\nfetch('+JSON.stringify(verifyUrl)+',{mode:"no-cors"});\n// Reload this admin page after the request.';
                setVerification('Website ownership proof','Publish this one-time token as the file contents, then run the snippet from the allowed website origin.',result.website_verification.token+'\n\n'+snippet);
            }else if(value==='messenger'||value==='instagram'||value==='whatsapp'){
                setVerification('Meta webhook setup','Add this callback URL and the exact verify token in the Meta developer console. A successful GET handshake records verification; then enable the channel.',location.origin+'/api/ai-messaging/channels/'+result.data.id+'/provider-webhook'+'\\nWebhook verify token: '+payload.credentials.webhook_verify_token);
            }else if(value==='telegram'){
                setVerification('Telegram setup','Verify the bot first, then register this webhook URL using Telegram setWebhook and the configured secret token.',location.origin+'/api/ai-messaging/channels/'+result.data.id+'/provider-webhook'+'\\nSecret token: '+payload.credentials.telegram_webhook_secret);
            }
            event.target.reset();updateFields();await loadChannels();
        }catch(error){showNotice(error.message);}
    });
    document.getElementById('copy-verification').addEventListener('click',async()=>{
        try{await navigator.clipboard.writeText(verificationCode);showNotice('Verification instructions copied.',true);}catch(e){showNotice('Copy is unavailable in this browser. Select and copy the text manually.');}
    });
    updateFields();loadChannels();
})();
</script>
</body>
</html>
