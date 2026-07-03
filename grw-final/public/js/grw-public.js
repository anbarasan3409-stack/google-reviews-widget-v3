(function(){
    'use strict';

    /* ── Read more toggle (global so PHP onclick can call it) ────────── */
    window.grwReadMore = function(btn) {
        var full  = btn.dataset.full;
        var short = btn.dataset.short;
        var target= document.getElementById(btn.dataset.target);
        if (!target) return;
        if (btn.textContent === 'Read more') {
            target.textContent = full;
            btn.textContent = 'Read less';
        } else {
            target.textContent = short;
            btn.textContent = 'Read more';
        }
    };

    /* ── Init all widgets ────────────────────────────────────────────── */
    function init() {
        document.querySelectorAll('.grw').forEach(function(el) {
            var cfg = {};
            try { cfg = JSON.parse(el.dataset.cfg || '{}'); } catch(e) {}
            if (cfg.layout === 'carousel') initCarousel(el, cfg);
            if (cfg.sync && cfg.interval >= 60000) initSync(el, cfg);
        });
    }

    /* ── Carousel ────────────────────────────────────────────────────── */
    function initCarousel(widget, cfg) {
        var track  = widget.querySelector('.grw-track');
        var prev   = widget.querySelector('.grw-prev');
        var next   = widget.querySelector('.grw-next');
        var dotsEl = widget.querySelector('.grw-dots');
        if (!track) return;

        var page = 0;

        function perPage() {
            var w = track.parentElement.offsetWidth;
            if (w < 480) return 1;
            if (w < 820) return 2;
            return 3;
        }

        function cards() { return track.querySelectorAll('.grw-card'); }

        function totalPages() {
            return Math.max(1, Math.ceil(cards().length / perPage()));
        }

        function cardWidth() {
            var c = cards()[0];
            return c ? c.offsetWidth + 16 : 0; // +gap
        }

        function goTo(p) {
            var tp = totalPages();
            page = Math.max(0, Math.min(p, tp - 1));
            var shift = page * perPage() * cardWidth();
            track.style.transform = 'translateX(-' + shift + 'px)';
            updateUI();
        }

        function updateUI() {
            var tp = totalPages();
            if (prev) { prev.classList.toggle('grw-disabled', page <= 0); }
            if (next) { next.classList.toggle('grw-disabled', page >= tp - 1); }
            if (dotsEl) {
                dotsEl.innerHTML = '';
                for (var i = 0; i < tp; i++) {
                    var d = document.createElement('button');
                    d.className = 'grw-dot' + (i === page ? ' active' : '');
                    d.setAttribute('aria-label', 'Page ' + (i+1));
                    (function(idx){ d.addEventListener('click', function(){ goTo(idx); }); })(i);
                    dotsEl.appendChild(d);
                }
            }
        }

        if (prev) prev.addEventListener('click', function(){ goTo(page - 1); });
        if (next) next.addEventListener('click', function(){ goTo(page + 1); });

        /* Touch/swipe */
        var startX = 0;
        track.addEventListener('touchstart', function(e){ startX = e.touches[0].clientX; }, { passive: true });
        track.addEventListener('touchend',   function(e){
            var diff = startX - e.changedTouches[0].clientX;
            if (Math.abs(diff) > 40) diff > 0 ? goTo(page + 1) : goTo(page - 1);
        });

        /* Resize */
        var resizeT;
        window.addEventListener('resize', function(){
            clearTimeout(resizeT);
            resizeT = setTimeout(function(){ page = 0; goTo(0); }, 200);
        });

        updateUI();
    }

    /* ── Auto-sync ───────────────────────────────────────────────────── */
    function initSync(widget, cfg) {
        if (!window.GRW) return;
        var last = Date.now();

        function doFetch() {
            var url = GRW.rest + 'reviews?place_id=' + encodeURIComponent(cfg.place_id || '');
            fetch(url, { headers: { 'X-WP-Nonce': GRW.nonce } })
                .then(function(r){ return r.ok ? r.json() : null; })
                .then(function(data){
                    if (data && data.reviews) refreshCards(widget, data, cfg);
                    last = Date.now();
                }).catch(function(){});
        }

        setInterval(doFetch, cfg.interval);
        document.addEventListener('visibilitychange', function(){
            if (!document.hidden && (Date.now() - last) > cfg.interval) doFetch();
        });
    }

    /* ── Refresh cards after sync ────────────────────────────────────── */
    function refreshCards(widget, data, cfg) {
        var container = widget.querySelector('.grw-track, .grw-grid, .grw-list, .grw-masonry');
        if (!container) return;

        var existing = Array.from(container.querySelectorAll('.grw-card'))
                            .map(function(c){ return c.dataset.author; });

        var reviews = filterSort(data.reviews || [], cfg);
        var changed = reviews.length && (reviews[0].author !== existing[0]);
        if (!changed) return;

        var html = reviews.map(function(r, i){ return buildCard(r, cfg, i); }).join('');
        container.innerHTML = html;

        /* Update header */
        var avgEl = widget.querySelector('.grw-avg');
        var totEl = widget.querySelector('.grw-total');
        if (avgEl && data.avg_rating) avgEl.textContent = parseFloat(data.avg_rating).toFixed(1);
        if (totEl && data.total_ratings) totEl.textContent = '(' + Number(data.total_ratings).toLocaleString() + ' reviews)';

        if (cfg.layout === 'carousel') initCarousel(widget, cfg);
    }

    function filterSort(reviews, cfg) {
        var arr = reviews.filter(function(r){ return r.rating >= (cfg.min_star || 1); });
        switch(cfg.sort) {
            case 'highest': arr.sort(function(a,b){ return b.rating-a.rating; }); break;
            case 'lowest':  arr.sort(function(a,b){ return a.rating-b.rating; }); break;
            case 'longest': arr.sort(function(a,b){ return b.text.length-a.text.length; }); break;
            default:        arr.sort(function(a,b){ return b.time-a.time; }); break;
        }
        return arr.slice(0, cfg.max_rev || 10);
    }

    /* ── Build card HTML (mirrors PHP renderer) ──────────────────────── */
    function buildCard(r, cfg, idx) {
        var name  = r.author || '';
        var parts = name.trim().split(' ').filter(Boolean);
        var a     = ((parts[0] || '')[0] || '').toUpperCase();
        var b     = ((parts[parts.length-1] || '')[0] || '').toUpperCase();
        var inits = a + (a !== b ? b : '');
        var color = avatarColor(name);
        var isNew = !!r.is_new;
        var text  = r.text || '';
        var trun  = cfg.truncate || 180;
        var short = (trun > 0 && text.length > trun) ? text.substring(0, trun) + '\u2026' : text;
        var needMore = short !== text;
        var tid   = 'grw-t-' + idx + '-' + Date.now();

        var h = '<div class="grw-card' + (isNew ? ' grw-card-new' : '') + '" data-author="' + esc(name) + '">';
        if (isNew && cfg.show_new) h += '<span class="grw-badge-new">New</span>';
        h += '<div class="grw-card-top">';
        h += '<div class="grw-avatar" style="background:' + color + '22;color:' + color + '">';
        if (r.avatar_url) h += '<img src="' + esc(r.avatar_url) + '" alt="' + esc(name) + '" loading="lazy" onerror="this.style.display=\'none\'">';
        else              h += esc(inits);
        h += '</div>';
        h += '<div class="grw-meta"><span class="grw-author">' + esc(name) + '</span>';
        if (cfg.show_dt) h += '<span class="grw-date">' + esc(r.relative || '') + '</span>';
        h += '</div>';
        h += '<div class="grw-gico">' + gSVG(22) + '</div>';
        h += '</div>';
        h += '<div class="grw-stars-row">' + starsHTML(r.rating);
        if (cfg.show_ver) h += vtick();
        h += '</div>';
        h += '<p class="grw-text" id="' + tid + '">' + esc(short) + '</p>';
        if (needMore) {
            h += '<button class="grw-readmore" data-full="' + esc(text) + '" data-short="' + esc(short) + '" data-target="' + tid + '" onclick="grwReadMore(this)">Read more</button>';
        }
        h += '</div>';
        return h;
    }

    function starsHTML(n) {
        n = Math.max(0, Math.min(5, parseInt(n) || 0));
        var h = '';
        for (var i = 1; i <= 5; i++) {
            h += '<svg width="18" height="18" viewBox="0 0 24 24" class="grw-star"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" fill="' + (i <= n ? '#FBB914' : '#E0E0E0') + '" stroke="none"/></svg>';
        }
        return h;
    }

    function vtick() {
        return '<span class="grw-vtick"><svg width="9" height="9" viewBox="0 0 24 24" fill="none"><polyline points="20 6 9 17 4 12" stroke="#fff" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>';
    }

    function gSVG(s) {
        return '<svg width="' + s + '" height="' + s + '" viewBox="0 0 24 24"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l3.66-2.84z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg>';
    }

    var COLORS = ['#4285F4','#EA4335','#34A853','#9C27B0','#FF5722','#00BCD4','#FF9800','#795548','#E91E63','#009688'];
    function avatarColor(n) {
        var h = 0;
        for (var i = 0; i < n.length; i++) h = ((h << 5) - h) + n.charCodeAt(i);
        return COLORS[Math.abs(h) % COLORS.length];
    }

    function esc(s) {
        return String(s || '').replace(/[&<>"']/g, function(c){
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
        });
    }

    /* ── Boot ────────────────────────────────────────────────────────── */
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();

    if (typeof MutationObserver !== 'undefined') {
        new MutationObserver(function(ms){
            ms.forEach(function(m){
                m.addedNodes.forEach(function(n){
                    if (n.nodeType !== 1) return;
                    if (n.classList && n.classList.contains('grw')) {
                        var c = {}; try { c = JSON.parse(n.dataset.cfg || '{}'); } catch(e) {}
                        if (c.layout === 'carousel') initCarousel(n, c);
                    }
                    (n.querySelectorAll ? n.querySelectorAll('.grw') : []).forEach(function(w){
                        var c = {}; try { c = JSON.parse(w.dataset.cfg || '{}'); } catch(e) {}
                        if (c.layout === 'carousel') initCarousel(w, c);
                    });
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }
})();
