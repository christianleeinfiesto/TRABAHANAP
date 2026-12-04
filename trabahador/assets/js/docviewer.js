/*
 * TrabaHanap document viewer (client, worker and admin pages).
 *
 * Usage: any element with data-doc-viewer opens the viewer on click.
 *   <button data-doc-viewer data-docs='["../../assets/uploads/a.png","../../assets/uploads/b.pdf"]'
 *           data-index="0" data-title="Verification documents">…</button>
 *
 * The viewer is attached to <body>, so it is never trapped behind a card,
 * an animation or a Bootstrap modal backdrop. Images, PDFs and .docx files
 * are previewed; other files get Open / Download buttons.
 */
(function () {
    'use strict';

    var MAMMOTH_URL = 'https://cdnjs.cloudflare.com/ajax/libs/mammoth/1.6.0/mammoth.browser.min.js';
    // docx-preview draws Word files as real pages (page size, margins, fonts, colours, images in place)
    var JSZIP_URL = 'https://cdn.jsdelivr.net/npm/jszip@3.10.1/dist/jszip.min.js';
    var DOCX_PREVIEW_URL = 'https://cdn.jsdelivr.net/npm/docx-preview@0.3.5/dist/docx-preview.min.js';
    var scriptPromises = {};
    var IMAGE = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
    var state = { docs: [], index: 0, title: '', zoom: false, lastFocus: null };
    var el = {};
    var mammothPromise = null;

    function ext(url) {
        var clean = String(url).split('?')[0].split('#')[0];
        var dot = clean.lastIndexOf('.');
        return dot === -1 ? '' : clean.slice(dot + 1).toLowerCase();
    }
    function fileName(url) {
        var clean = String(url).split('?')[0].split('#')[0];
        try { return decodeURIComponent(clean.slice(clean.lastIndexOf('/') + 1)); } catch (e) { return clean.slice(clean.lastIndexOf('/') + 1); }
    }
    function icon(name) { return '<i class="fas ' + name + '" aria-hidden="true"></i>'; }

    function loadScript(src) {
        if (!scriptPromises[src]) {
            scriptPromises[src] = new Promise(function (resolve, reject) {
                var s = document.createElement('script');
                s.src = src;
                s.onload = resolve;
                s.onerror = function () { delete scriptPromises[src]; reject(new Error('failed to load ' + src)); };
                document.head.appendChild(s);
            });
        }
        return scriptPromises[src];
    }
    function loadDocxPreview() {
        if (window.docx && window.docx.renderAsync) return Promise.resolve(window.docx);
        return (window.JSZip ? Promise.resolve() : loadScript(JSZIP_URL))
            .then(function () { return loadScript(DOCX_PREVIEW_URL); })
            .then(function () { if (!window.docx || !window.docx.renderAsync) throw new Error('docx-preview missing'); return window.docx; });
    }
    /** Render a .docx ArrayBuffer into `box` keeping the original page layout; falls back to plain text layout. */
    window.renderDocxPages = function (buf, box) {
        box.innerHTML = '';
        box.classList.add('dv-docx-pages');
        return loadDocxPreview().then(function (docx) {
            return docx.renderAsync(buf, box, null, {
                className: 'docx', inWrapper: true, ignoreWidth: false, ignoreHeight: false,
                ignoreFonts: false, breakPages: true, renderHeaders: true, renderFooters: true,
                renderFootnotes: true, useBase64URL: true, experimental: true
            });
        }).catch(function () {
            // Fallback: simpler text layout
            box.classList.remove('dv-docx-pages');
            return loadMammoth().then(function (m) { return m.convertToHtml({ arrayBuffer: buf }); }).then(function (out) {
                var page = document.createElement('div');
                page.className = 'dv-docx';
                page.innerHTML = out.value || '<p><em>This document is empty.</em></p>';
                box.appendChild(page);
            });
        }).then(function () {
            box.querySelectorAll('script,iframe,object,embed').forEach(function (n) { n.remove(); });
        });
    };

    function loadMammoth() {
        if (window.mammoth) return Promise.resolve(window.mammoth);
        if (!mammothPromise) {
            mammothPromise = new Promise(function (resolve, reject) {
                var s = document.createElement('script');
                s.src = MAMMOTH_URL;
                s.onload = function () { window.mammoth ? resolve(window.mammoth) : reject(new Error('mammoth missing')); };
                s.onerror = function () { mammothPromise = null; reject(new Error('mammoth failed to load')); };
                document.head.appendChild(s);
            });
        }
        return mammothPromise;
    }

    function build() {
        if (el.root) return;
        var root = document.createElement('div');
        root.className = 'dv-overlay';
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.setAttribute('aria-labelledby', 'dvTitle');
        root.hidden = true;
        root.innerHTML =
            '<div class="dv-box">' +
            '  <div class="dv-head">' +
            '    <div class="dv-titles"><div class="dv-title" id="dvTitle"></div><div class="dv-file"></div></div>' +
            '    <div class="dv-tools">' +
            '      <button type="button" class="dv-btn dv-zoom" title="Zoom">' + icon('fa-magnifying-glass-plus') + '</button>' +
            '      <a class="dv-btn dv-open" target="_blank" rel="noopener" title="Open in new tab">' + icon('fa-up-right-from-square') + '</a>' +
            '      <a class="dv-btn dv-download" title="Download">' + icon('fa-download') + '</a>' +
            '      <button type="button" class="dv-btn dv-close" title="Close (Esc)">' + icon('fa-xmark') + '</button>' +
            '    </div>' +
            '  </div>' +
            '  <div class="dv-stage">' +
            '    <button type="button" class="dv-nav dv-prev" aria-label="Previous document">' + icon('fa-chevron-left') + '</button>' +
            '    <div class="dv-content"></div>' +
            '    <button type="button" class="dv-nav dv-next" aria-label="Next document">' + icon('fa-chevron-right') + '</button>' +
            '  </div>' +
            '  <div class="dv-foot"><div class="dv-dots"></div><span class="dv-count"></span></div>' +
            '</div>';
        document.body.appendChild(root);

        el.root = root;
        el.title = root.querySelector('.dv-title');
        el.file = root.querySelector('.dv-file');
        el.content = root.querySelector('.dv-content');
        el.prev = root.querySelector('.dv-prev');
        el.next = root.querySelector('.dv-next');
        el.open = root.querySelector('.dv-open');
        el.download = root.querySelector('.dv-download');
        el.zoom = root.querySelector('.dv-zoom');
        el.dots = root.querySelector('.dv-dots');
        el.count = root.querySelector('.dv-count');
        el.close = root.querySelector('.dv-close');

        el.close.addEventListener('click', close);
        el.prev.addEventListener('click', function () { go(-1); });
        el.next.addEventListener('click', function () { go(1); });
        el.zoom.addEventListener('click', function () { state.zoom = !state.zoom; applyZoom(); });
        root.addEventListener('click', function (e) { if (e.target === root) close(); });
        el.dots.addEventListener('click', function (e) {
            var b = e.target.closest('[data-i]');
            if (b) { state.index = +b.getAttribute('data-i'); show(); }
        });
    }

    function applyZoom() {
        var img = el.content.querySelector('img');
        el.content.classList.toggle('dv-zoomed', state.zoom && !!img);
        el.zoom.innerHTML = icon(state.zoom ? 'fa-magnifying-glass-minus' : 'fa-magnifying-glass-plus');
        el.zoom.title = state.zoom ? 'Fit to screen' : 'Zoom';
    }

    function message(iconName, text, url) {
        return '<div class="dv-msg">' + icon(iconName + ' fa-3x') +
            '<p>' + text + '</p>' +
            (url ? '<a class="btn btn-light btn-sm" href="' + url + '" download>' + icon('fa-download') + ' Download file</a>' : '') +
            '</div>';
    }

    function show() {
        var url = state.docs[state.index];
        var type = ext(url);
        var safeUrl = url.replace(/"/g, '%22');
        var many = state.docs.length > 1;

        el.title.textContent = state.title || 'Document';
        el.file.textContent = fileName(url);
        el.open.href = url;
        el.download.href = url;
        el.download.setAttribute('download', fileName(url));
        el.prev.hidden = el.next.hidden = !many;
        el.prev.disabled = state.index === 0;
        el.next.disabled = state.index === state.docs.length - 1;
        el.count.textContent = many ? (state.index + 1) + ' / ' + state.docs.length : '';
        el.dots.innerHTML = many ? state.docs.map(function (_, i) {
            return '<button type="button" data-i="' + i + '" class="' + (i === state.index ? 'active' : '') + '" aria-label="Document ' + (i + 1) + '"></button>';
        }).join('') : '';
        state.zoom = false;
        el.zoom.hidden = IMAGE.indexOf(type) === -1;
        el.content.className = 'dv-content';

        if (IMAGE.indexOf(type) !== -1) {
            el.content.innerHTML = '<div class="dv-spinner">' + icon('fa-spinner fa-spin fa-2x') + '</div>';
            var img = new Image();
            img.alt = fileName(url);
            img.onload = function () { if (state.docs[state.index] === url) { el.content.innerHTML = ''; el.content.appendChild(img); applyZoom(); } };
            img.onerror = function () { if (state.docs[state.index] === url) el.content.innerHTML = message('fa-triangle-exclamation', 'This image could not be loaded. The file may have been moved or deleted.'); };
            img.addEventListener('click', function () { state.zoom = !state.zoom; applyZoom(); });
            img.src = url;
        } else if (type === 'pdf') {
            el.content.innerHTML = '<iframe class="dv-pdf" src="' + safeUrl + '#view=FitH" title="' + fileName(url).replace(/"/g, '') + '"></iframe>';
        } else if (type === 'docx') {
            el.content.innerHTML = '<div class="dv-spinner">' + icon('fa-spinner fa-spin fa-2x') + '<div>Loading document…</div></div>';
            fetch(url, { credentials: 'same-origin' }).then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.arrayBuffer();
            }).then(function (buf) {
                if (state.docs[state.index] !== url) return;
                var box = document.createElement('div');
                return window.renderDocxPages(buf, box).then(function () {
                    if (state.docs[state.index] !== url) return;
                    el.content.innerHTML = '';
                    el.content.classList.add('dv-has-docx');
                    el.content.appendChild(box);
                });
            }).catch(function () {
                if (state.docs[state.index] === url) el.content.innerHTML = message('fa-file-word', 'This Word document could not be previewed.', safeUrl);
            });
        } else if (type === 'doc') {
            el.content.innerHTML = message('fa-file-word', 'Old Word (.doc) files can\'t be previewed in the browser. Download it to view.', safeUrl);
        } else {
            el.content.innerHTML = message('fa-file', 'This file type (' + (type.toUpperCase() || 'unknown') + ') can\'t be previewed.', safeUrl);
        }
    }

    function go(step) {
        var n = state.index + step;
        if (n < 0 || n >= state.docs.length) return;
        state.index = n;
        show();
    }

    function onKey(e) {
        if (el.root.hidden) return;
        if (e.key === 'Escape') { e.preventDefault(); close(); }
        else if (e.key === 'ArrowLeft') go(-1);
        else if (e.key === 'ArrowRight') go(1);
        else if (e.key === 'Tab') {   // keep focus inside the viewer
            var f = Array.prototype.filter.call(el.root.querySelectorAll('button, a[href], iframe'), function (n) { return !n.hidden && !n.disabled && n.offsetParent !== null; });
            if (!f.length) return;
            var first = f[0], last = f[f.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
    }

    function open(docs, index, title) {
        docs = (docs || []).filter(Boolean);
        if (!docs.length) return;
        build();
        state.docs = docs;
        state.index = Math.max(0, Math.min(index || 0, docs.length - 1));
        state.title = title || '';
        state.lastFocus = document.activeElement;
        show();
        el.root.hidden = false;
        document.documentElement.classList.add('dv-lock');
        document.addEventListener('keydown', onKey);
        el.close.focus();
    }

    function close() {
        if (!el.root || el.root.hidden) return;
        el.root.hidden = true;
        el.content.innerHTML = '';   // stop PDFs / free memory
        document.documentElement.classList.remove('dv-lock');
        document.removeEventListener('keydown', onKey);
        if (state.lastFocus && state.lastFocus.focus) state.lastFocus.focus();
    }

    document.addEventListener('click', function (e) {
        var t = e.target.closest('[data-doc-viewer]');
        if (!t) return;
        e.preventDefault();
        var docs;
        try { docs = JSON.parse(t.getAttribute('data-docs') || '[]'); } catch (err) { docs = []; }
        if (!docs.length && t.getAttribute('href')) docs = [t.getAttribute('href')];
        open(docs, parseInt(t.getAttribute('data-index') || '0', 10), t.getAttribute('data-title'));
    });

    window.DocViewer = { open: open, close: close };
})();
