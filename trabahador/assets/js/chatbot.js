/*
 * TrabaHanap Assistant chat widget.
 *   TrabaChat.mount({ api, base, title, greeting, suggestions, storageKey })          floating widget
 *   TrabaChat.mount({ ..., inline: '#element' })                                         full panel inside an element
 * Bot replies may use **bold** and [label](modules/page.php) links; everything else is shown as plain text.
 */
(function () {
    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // Plain text -> safe HTML with **bold**, [label](modules/...) links and line breaks
    function render(text, base) {
        var html = escapeHtml(text);
        html = html.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        html = html.replace(/\[([^\]]+)\]\((modules\/[a-z_]+\/[a-z_]+\.php(?:[?#][^\s)"<>]*)?)\)/gi, function (_, label, href) {
            if (href.indexOf('..') !== -1) return label;
            return '<a href="' + base + href + '">' + label + '</a>';
        });
        return html.replace(/\n/g, '<br>');
    }

    function store(key, value) {
        try {
            if (value === undefined) return JSON.parse(sessionStorage.getItem(key) || '[]');
            sessionStorage.setItem(key, JSON.stringify(value.slice(-40)));
        } catch (e) { return []; }
    }

    function el(tag, cls, html) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (html !== undefined) e.innerHTML = html;
        return e;
    }

    function mount(opts) {
        var base = opts.base || '/trabahador/';
        var key = opts.storageKey || 'trabachat';
        var inline = opts.inline ? document.querySelector(opts.inline) : null;
        var history = store(key);
        var busy = false;

        // ---- Build the panel ----
        var panel = el('div', 'tc-panel' + (inline ? ' tc-inline' : ''));
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', opts.title || 'Assistant');
        panel.innerHTML =
            '<div class="tc-head">' +
                '<span class="tc-avatar"><i class="fas fa-robot"></i></span>' +
                '<div class="tc-title"><strong></strong><small><span class="tc-online"></span> Online · answers from your data</small></div>' +
                '<button type="button" class="tc-icon tc-clear" title="Clear conversation" aria-label="Clear conversation"><i class="fas fa-rotate-left"></i></button>' +
                (inline ? '' : '<button type="button" class="tc-icon tc-close" title="Close" aria-label="Close">&times;</button>') +
            '</div>' +
            '<div class="tc-body" aria-live="polite"></div>' +
            '<div class="tc-chips"></div>' +
            '<form class="tc-form" autocomplete="off">' +
                '<input type="text" maxlength="500" placeholder="Ask me something..." aria-label="Your question">' +
                '<button type="submit" aria-label="Send"><i class="fas fa-paper-plane"></i></button>' +
            '</form>';
        panel.querySelector('.tc-title strong').textContent = opts.title || 'Assistant';

        var body = panel.querySelector('.tc-body');
        var chips = panel.querySelector('.tc-chips');
        var form = panel.querySelector('.tc-form');
        var input = form.querySelector('input');
        var sendBtn = form.querySelector('button');

        (opts.suggestions || []).forEach(function (s) {
            var b = el('button', 'tc-chip');
            b.type = 'button';
            b.textContent = s;
            b.addEventListener('click', function () { ask(s); });
            chips.appendChild(b);
        });

        function bubble(text, who, save) {
            var row = el('div', 'tc-msg tc-' + who);
            var b = el('div', 'tc-bubble', who === 'bot' ? render(text, base) : escapeHtml(text));
            row.appendChild(b);
            body.appendChild(row);
            body.scrollTop = body.scrollHeight;
            if (save) { history.push({ who: who, text: text }); store(key, history); }
            return row;
        }

        function greet() {
            body.innerHTML = '';
            bubble(opts.greeting || 'Hi! How can I help?', 'bot', false);
            history.forEach(function (m) { bubble(m.text, m.who, false); });
        }

        function ask(text) {
            text = (text || '').trim();
            if (!text || busy) return;
            busy = true;
            sendBtn.disabled = true;
            bubble(text, 'user', true);
            input.value = '';
            var typing = bubble('', 'bot', false);
            typing.querySelector('.tc-bubble').innerHTML = '<span class="tc-dots"><i></i><i></i><i></i></span>';

            var data = new URLSearchParams();
            data.append('message', text);
            fetch(opts.api, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (res) {
                    return res.text().then(function (raw) {
                        try { return JSON.parse(raw).response; }
                        catch (e) { return res.redirected || res.status === 401 ? '🔒 Your session has ended. Please refresh the page and log in again.' : '⚠️ The assistant gave an unexpected answer. Please try again.'; }
                    });
                })
                .catch(function () { return "⚠️ I couldn't reach the server. Check your connection and try again."; })
                .then(function (reply) {
                    typing.remove();
                    bubble(reply || '🤔 I have no answer for that.', 'bot', true);
                    busy = false;
                    sendBtn.disabled = false;
                    input.focus();
                });
        }

        form.addEventListener('submit', function (e) { e.preventDefault(); ask(input.value); });
        panel.querySelector('.tc-clear').addEventListener('click', function () {
            history = [];
            store(key, history);
            greet();
            input.focus();
        });

        greet();

        if (inline) { inline.appendChild(panel); return; }

        // ---- Floating launcher ----
        var launcher = el('button', 'tc-launcher', '<i class="fas fa-robot"></i>');
        launcher.type = 'button';
        launcher.title = opts.title || 'Assistant';
        launcher.setAttribute('aria-label', 'Open ' + (opts.title || 'assistant'));
        document.body.appendChild(panel);
        document.body.appendChild(launcher);

        var openKey = key + '-open';
        function setOpen(open) {
            panel.classList.toggle('tc-open', open);
            launcher.classList.toggle('tc-hidden', open);
            try { sessionStorage.setItem(openKey, open ? '1' : '0'); } catch (e) {}
            if (open) { body.scrollTop = body.scrollHeight; setTimeout(function () { input.focus(); }, 50); }
        }
        launcher.addEventListener('click', function () { setOpen(true); });
        panel.querySelector('.tc-close').addEventListener('click', function () { setOpen(false); launcher.focus(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && panel.classList.contains('tc-open')) setOpen(false); });
        try { if (sessionStorage.getItem(openKey) === '1') setOpen(true); } catch (e) {}
    }

    window.TrabaChat = { mount: mount, render: render };
})();
