// Alerte sonore des écrans serveur et cuisine (sans fichier audio).
// Les navigateurs exigent un premier geste de l'utilisateur : bouton « Activer le son ».
let audioCtx = null;

window.qrEnableSound = () => {
    audioCtx ??= new (window.AudioContext || window.webkitAudioContext)();
    audioCtx.resume();
    window.qrBeep();
    return true;
};

window.qrBeep = () => {
    if (!audioCtx) return;
    [0, 0.25].forEach((delay) => {
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        osc.type = 'sine';
        osc.frequency.value = 880;
        gain.gain.setValueAtTime(0.25, audioCtx.currentTime + delay);
        gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + delay + 0.2);
        osc.connect(gain).connect(audioCtx.destination);
        osc.start(audioCtx.currentTime + delay);
        osc.stop(audioCtx.currentTime + delay + 0.2);
    });
    if (navigator.vibrate) navigator.vibrate([200, 100, 200]);
};

document.addEventListener('livewire:init', () => {
    Livewire.on('alert', () => window.qrBeep());
});

// =============================================================================
// Menu client : pages par catégorie, fiche plat, galerie plein écran, animations.
// Tout se passe dans le navigateur (instantané) ; le serveur ne revérifie qu'à l'ajout au panier.
// =============================================================================
const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const fcfa = (n) => `${Math.round(n || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ')} FCFA`;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('qrMenu', () => ({
        active: null,
        direction: 1,
        indicator: { left: 0, width: 0 },
        product: null,
        selected: {},
        quantity: 1,
        note: '',
        error: null,
        adding: false,
        slide: 0,
        viewer: null,
        zoomed: false,
        origin: '50% 50%',
        toast: null,
        drag: 0,

        init() {
            this.active = Number(this.$el.dataset.category); // lu une seule fois : le serveur peut changer l'attribut ensuite
            this.lock(); // jamais de page bloquée au démarrage (composant recréé pendant qu'une fiche était ouverte…)
            history.scrollRestoration = 'manual'; // fermer une fenêtre (retour arrière) ne fait pas sauter la page
            this.$nextTick(() => this.moveIndicator(false));
            window.addEventListener('resize', () => this.moveIndicator(false));
            // Bouton « retour » du téléphone : ferme la galerie puis la fiche au lieu de quitter le menu.
            this._onPopstate = () => {
                if (this.viewer) {
                    this.viewer = null;
                    this.zoomed = false;
                } else if (this.product) {
                    this.product = null;
                    this.drag = 0;
                }
                this.lock();
            };
            window.addEventListener('popstate', this._onPopstate);
        },
        destroy() {
            window.removeEventListener('popstate', this._onPopstate);
            document.documentElement.style.overflow = '';
        },

        fcfa,

        data() {
            try {
                return JSON.parse(document.getElementById('menu-data')?.textContent || '{}');
            } catch {
                return {};
            }
        },

        // ---------- Pages par catégorie ----------
        order() {
            return [...(this.$refs.tabsScroll?.querySelectorAll('[data-cat]') ?? [])].map((b) => Number(b.dataset.cat));
        },
        show(id) {
            if (id === this.active) return;
            const order = this.order();
            this.direction = order.indexOf(id) > order.indexOf(this.active) ? 1 : -1;
            this.active = id;
            this.$wire.$set('category', id, false); // transmis avec la prochaine requête, sans aller-retour
            const url = new URL(window.location.href);
            url.searchParams.set('cat', id);
            history.replaceState(history.state, '', url);
            this.moveIndicator(true);
            // Remonte en haut de la nouvelle page (juste sous les onglets) si on était descendu plus bas.
            const feed = this.$refs.feed;
            if (feed) {
                const top = feed.getBoundingClientRect().top + window.scrollY - (this.$refs.tabs?.offsetHeight ?? 0);
                if (window.scrollY > top) window.scrollTo({ top, behavior: reducedMotion() ? 'auto' : 'smooth' });
            }
        },
        moveIndicator(smooth) {
            const scroller = this.$refs.tabsScroll;
            const button = scroller?.querySelector(`[data-cat="${this.active}"]`);
            if (!button) return;
            this.indicator = { left: button.offsetLeft, width: button.offsetWidth };
            scroller.scrollTo({ left: button.offsetLeft - scroller.clientWidth / 2 + button.offsetWidth / 2, behavior: smooth && !reducedMotion() ? 'smooth' : 'auto' });
        },
        swipeStart(e) {
            if (this.product || this.viewer) return;
            const t = e.touches[0];
            this._swipe = { x: t.clientX, y: t.clientY, at: Date.now() };
        },
        swipeEnd(e) {
            const s = this._swipe;
            this._swipe = null;
            if (!s) return;
            const t = e.changedTouches[0];
            const dx = t.clientX - s.x;
            const dy = t.clientY - s.y;
            if (Date.now() - s.at < 600 && Math.abs(dx) > 70 && Math.abs(dy) < 50) {
                const order = this.order();
                const next = order[order.indexOf(this.active) + (dx < 0 ? 1 : -1)];
                if (next) this.show(next);
            }
        },

        // ---------- Fenêtres (fiche, galerie) et historique ----------
        pushOverlay() {
            history.pushState({ ...(history.state || {}), qr: (history.state?.qr || 0) + 1 }, '');
            this.lock();
        },
        popOverlay(fallback) {
            if (history.state?.qr) history.back(); // le gestionnaire « popstate » ferme la fenêtre du dessus
            else fallback();
        },
        lock() {
            document.documentElement.style.overflow = this.product || this.viewer ? 'hidden' : '';
        },

        // ---------- Fiche plat ----------
        open(id) {
            const p = this.data()[id];
            if (!p) return;
            this.selected = {};
            for (const g of p.groups) {
                if (g.min >= 1 && g.max === 1 && g.options.length) this.selected[g.id] = [g.options[0].id];
            }
            Object.assign(this, { product: p, quantity: 1, note: '', error: null, slide: 0, drag: 0 });
            this.pushOverlay();
        },
        close() {
            if (!this.product) return;
            this.popOverlay(() => {
                this.product = null;
                this.lock();
            });
        },
        goTo(i) {
            const c = this.$refs.carousel;
            if (c) c.scrollTo({ left: i * c.clientWidth, behavior: 'smooth' });
        },
        isOn(option) {
            return Object.values(this.selected).some((ids) => ids.includes(option.id));
        },
        groupOk(group) {
            return (this.selected[group.id] || []).length >= group.min;
        },
        toggle(group, option) {
            const current = this.selected[group.id] || [];
            let next;
            if (group.max === 1) next = current.includes(option.id) && group.min < 1 ? [] : [option.id];
            else if (current.includes(option.id)) next = current.filter((id) => id !== option.id);
            else if (group.max === 0 || current.length < group.max) next = [...current, option.id];
            else next = [...current.slice(1), option.id]; // limite atteinte : remplace le plus ancien choix
            this.selected = { ...this.selected, [group.id]: next };
            this.error = null;
        },
        total() {
            const p = this.product;
            if (!p) return 0;
            const ids = Object.values(this.selected).flat();
            const extra = p.groups.flatMap((g) => g.options).filter((o) => ids.includes(o.id)).reduce((sum, o) => sum + o.extra, 0);
            return (p.price + extra) * this.quantity;
        },
        async add(event) {
            const p = this.product;
            const missing = p.groups.find((g) => !this.groupOk(g));
            if (missing) {
                this.error = `Choisissez « ${missing.name} ».`;
                return;
            }
            const from = event.currentTarget.getBoundingClientRect();
            this.adding = true;
            this.error = null;
            try {
                const result = await this.$wire.addToCart(p.id, Object.values(this.selected).flat(), this.quantity, this.note);
                if (result?.ok) {
                    this.fly(from, p.photos[0]?.sm);
                    this.close();
                    this.notify(`${this.quantity > 1 ? this.quantity + ' × ' : ''}${p.name} ajouté au panier`);
                    navigator.vibrate?.(30);
                } else {
                    this.error = result?.error || 'Réessayez.';
                }
            } catch {
                this.error = 'Connexion perdue : réessayez.';
            } finally {
                this.adding = false;
            }
        },
        // La photo du plat « vole » vers le panier.
        fly(rect, src) {
            if (!src || reducedMotion()) return;
            const img = document.createElement('img');
            img.src = src;
            const size = 64;
            Object.assign(img.style, {
                position: 'fixed', left: `${rect.left + rect.width / 2 - size / 2}px`, top: `${rect.top + rect.height / 2 - size / 2}px`,
                width: `${size}px`, height: `${size}px`, borderRadius: '9999px', objectFit: 'cover', zIndex: 70,
                boxShadow: '0 12px 30px rgba(0,0,0,.35)', border: '3px solid white', pointerEvents: 'none',
            });
            document.body.appendChild(img);
            const tx = window.innerWidth / 2 - (rect.left + rect.width / 2);
            const ty = window.innerHeight - 44 - (rect.top + rect.height / 2);
            img.animate([
                { transform: 'translate(0, 0) scale(1)', opacity: 1 },
                { transform: `translate(${tx * 0.4}px, ${Math.min(ty * 0.2, 0) - 90}px) scale(1.15)`, opacity: 1, offset: 0.45 },
                { transform: `translate(${tx}px, ${ty}px) scale(0.25)`, opacity: 0.3 },
            ], { duration: 750, easing: 'cubic-bezier(.45, 0, .7, 1)' }).onfinish = () => img.remove();
        },
        notify(text) {
            this.toast = { id: Date.now(), text };
            clearTimeout(this._toastTimer);
            this._toastTimer = setTimeout(() => (this.toast = null), 2400);
        },

        // Glisser la fiche vers le bas pour la fermer.
        dragStart(e) {
            this._drag = { x: e.touches[0].clientX, y: e.touches[0].clientY };
        },
        dragMove(e) {
            if (!this._drag) return;
            const dy = e.touches[0].clientY - this._drag.y;
            const dx = Math.abs(e.touches[0].clientX - this._drag.x);
            const scroller = this.$refs.sheet?.querySelector('.overflow-y-auto');
            if (dy > 0 && dy > dx && (scroller?.scrollTop ?? 0) <= 0) this.drag = dy;
        },
        dragEnd() {
            if (this.drag > 110) this.close();
            this.drag = 0;
            this._drag = null;
        },

        // ---------- Galerie plein écran ----------
        gallery(id, index) {
            const p = this.data()[id];
            if (!p) return;
            if (!p.photos.length) return this.open(id);
            this.viewer = { name: p.name, photos: p.photos, index };
            this.zoomed = false;
            this.pushOverlay();
        },
        closeViewer() {
            this.popOverlay(() => {
                this.viewer = null;
                this.lock();
            });
        },
        viewerGo(i, smooth = true) {
            const track = this.$refs.viewerTrack;
            if (!track || !this.viewer) return;
            i = Math.max(0, Math.min(this.viewer.photos.length - 1, i));
            this.zoomed = false;
            track.scrollTo({ left: i * track.clientWidth, behavior: smooth && !reducedMotion() ? 'smooth' : 'auto' });
            this.viewer.index = i;
        },
        // Double toucher (ou double clic) : zoom à l'endroit touché.
        tapZoom(e) {
            const now = Date.now();
            if (now - (this._lastTap || 0) > 300) {
                this._lastTap = now;
                return;
            }
            this._lastTap = 0;
            if (this.zoomed) {
                this.zoomed = false;
                return;
            }
            const img = e.currentTarget.querySelector('img');
            const r = img.getBoundingClientRect();
            this.origin = `${(((e.clientX - r.left) / r.width) * 100).toFixed(0)}% ${(((e.clientY - r.top) / r.height) * 100).toFixed(0)}%`;
            this.zoomed = true;
        },
    }));
});

// =============================================================================
// Tableau de bord du gérant : compteurs animés, sélecteur de période, courbe des ventes.
// Le serveur rafraîchit la page toutes les 10 s : chaque composant lit ses valeurs dans un attribut data-*
// (mis à jour par Livewire) et s'anime de l'ancienne valeur vers la nouvelle, sans tout redessiner.
// =============================================================================
const compact = (v) => {
    if (v >= 1e6) return `${(v / 1e6).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} M`;
    if (v >= 1e3) return `${(v / 1e3).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} k`;
    return String(Math.round(v));
};
const niceMax = (v) => {
    if (v <= 0) return 1000;
    const p = 10 ** Math.floor(Math.log10(v));
    return [1, 2, 2.5, 5, 10].map((m) => m * p).find((n) => n >= v);
};
const watchAttr = (el, attr, fn) => {
    const obs = new MutationObserver(fn);
    obs.observe(el, { attributes: true, attributeFilter: [attr] });
    return obs;
};

document.addEventListener('alpine:init', () => {
    // Chiffre qui défile jusqu'à sa valeur (et d'une valeur à l'autre quand elle change).
    window.Alpine.data('countUp', () => ({
        init() {
            const format = (v) => Math.round(v).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
            let current = 0;
            const animate = (to) => {
                const from = current;
                current = to;
                cancelAnimationFrame(this._raf);
                if (reducedMotion() || from === to) {
                    this.$refs.out.textContent = format(to);
                    return;
                }
                const start = performance.now();
                const step = (now) => {
                    const p = Math.min(1, (now - start) / 900);
                    this.$refs.out.textContent = format(from + (to - from) * (1 - (1 - p) ** 3));
                    if (p < 1) this._raf = requestAnimationFrame(step);
                };
                this._raf = requestAnimationFrame(step);
            };
            animate(Number(this.$el.dataset.value));
            this._obs = watchAttr(this.$el, 'data-value', () => animate(Number(this.$el.dataset.value)));
        },
        destroy() {
            this._obs?.disconnect();
            cancelAnimationFrame(this._raf);
        },
    }));

    // Pastille blanche qui glisse sous le bouton de période choisi.
    window.Alpine.data('segmented', () => ({
        pill: 'opacity: 0',
        init() {
            this.$nextTick(() => this.sync());
            this._obs = new MutationObserver(() => this.sync());
            this._obs.observe(this.$el, { subtree: true, attributes: true, attributeFilter: ['aria-pressed'] });
            this._resize = () => this.sync();
            window.addEventListener('resize', this._resize);
        },
        destroy() {
            this._obs?.disconnect();
            window.removeEventListener('resize', this._resize);
        },
        sync() {
            const button = this.$el.querySelector('[aria-pressed="true"]');
            if (button) this.moveTo(button);
            else this.pill = 'opacity: 0';
        },
        moveTo(button) {
            this.pill = `left: ${button.offsetLeft}px; width: ${button.offsetWidth}px; opacity: 1`;
        },
    }));

    // Courbe des ventes (par heure, avec le jour de comparaison en gris) ou colonnes (par jour).
    window.Alpine.data('salesChart', () => ({
        tip: null,
        init() {
            this.data = JSON.parse(this.$el.dataset.series);
            this._intro = !reducedMotion();
            this.draw();
            this._ro = new ResizeObserver(() => this.draw());
            this._ro.observe(this.$refs.canvas);
            this._obs = watchAttr(this.$el, 'data-series', () => {
                this.data = JSON.parse(this.$el.dataset.series);
                this.draw();
            });
        },
        destroy() {
            this._ro?.disconnect();
            this._obs?.disconnect();
        },
        geometry() {
            const el = this.$refs.canvas;
            const w = el.clientWidth;
            const h = el.clientHeight;
            const pad = { l: 40, r: 10, t: 12, b: 26 };
            const d = this.data;
            const n = d.labels.length;
            const max = niceMax(Math.max(...d.current, ...(d.previous || []), 0));
            const iw = Math.max(1, w - pad.l - pad.r);
            const ih = Math.max(1, h - pad.t - pad.b);
            const bars = d.mode === 'days';
            const band = iw / Math.max(1, n);
            const x = (i) => pad.l + (bars ? band * i + band / 2 : n > 1 ? (iw * i) / (n - 1) : iw / 2);
            const y = (v) => pad.t + ih - (v / max) * ih;
            return { w, h, pad, n, max, iw, ih, bars, band, x, y };
        },
        draw() {
            const el = this.$refs.canvas;
            if (!el || !el.clientWidth) return;
            const g = this.geometry();
            const d = this.data;
            const intro = this._intro;
            const brand = 'var(--color-brand-600)';
            let svg = `<svg width="${g.w}" height="${g.h}" class="block overflow-visible" role="img" aria-label="Ventes ${d.currentLabel}">`;

            // Grille et graduations (4 niveaux)
            for (let k = 0; k <= 4; k++) {
                const v = (g.max * k) / 4;
                const yy = Math.round(g.y(v)) + 0.5;
                svg += `<line x1="${g.pad.l}" x2="${g.w - g.pad.r}" y1="${yy}" y2="${yy}" stroke="${k ? '#f1f1f0' : '#e5e5e3'}" stroke-width="1"/>`;
                svg += `<text x="${g.pad.l - 8}" y="${yy + 4}" text-anchor="end" font-size="11" fill="#9ca3af">${compact(v)}</text>`;
            }
            // Étiquettes de l'axe horizontal (une sur plusieurs si la place manque)
            const every = Math.max(1, Math.ceil(g.n / Math.max(1, Math.floor(g.iw / 46))));
            d.labels.forEach((label, i) => {
                if (i % every === 0 || i === g.n - 1) {
                    svg += `<text x="${g.x(i)}" y="${g.h - 6}" text-anchor="middle" font-size="11" fill="#9ca3af">${label}</text>`;
                }
            });

            if (g.bars) {
                const bw = Math.max(3, Math.min(24, g.band * 0.62));
                d.current.forEach((v, i) => {
                    if (v <= 0) return;
                    const x0 = g.x(i) - bw / 2;
                    const y0 = g.y(v);
                    const r = Math.min(4, bw / 2, g.y(0) - y0);
                    const path = `M${x0},${g.y(0)} V${y0 + r} Q${x0},${y0} ${x0 + r},${y0} H${x0 + bw - r} Q${x0 + bw},${y0} ${x0 + bw},${y0 + r} V${g.y(0)} Z`;
                    svg += `<path d="${path}" data-bar="${i}" class="chart-bar ${intro ? 'chart-grow' : ''}" style="fill: ${brand}; --i: ${i}"/>`;
                });
            } else {
                const line = (values) => values.map((v, i) => `${i ? 'L' : 'M'}${g.x(i).toFixed(1)},${g.y(v).toFixed(1)}`).join(' ');
                if (d.previous?.length) {
                    svg += `<path d="${line(d.previous)}" fill="none" stroke="#d1d5db" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>`;
                }
                if (d.current.length) {
                    const last = d.current.length - 1;
                    const area = `${line(d.current)} L${g.x(last).toFixed(1)},${g.y(0)} L${g.x(0).toFixed(1)},${g.y(0)} Z`;
                    svg += `<path d="${area}" class="${intro ? 'chart-fade' : ''}" style="fill: ${brand}; opacity: .1"/>`;
                    svg += `<path d="${line(d.current)}" pathLength="1" class="${intro ? 'chart-draw' : ''}" fill="none" style="stroke: ${brand}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>`;
                    // Point « maintenant » au bout de la courbe
                    svg += `<circle cx="${g.x(last)}" cy="${g.y(d.current[last])}" r="5" fill="white" class="${intro ? 'chart-fade' : ''}"/>`;
                    svg += `<circle cx="${g.x(last)}" cy="${g.y(d.current[last])}" r="4" class="${d.nowIndex !== null ? 'chart-now' : ''} ${intro ? 'chart-fade' : ''}" style="fill: ${brand}"/>`;
                }
            }
            // Repère de survol
            svg += `<line data-cross x1="0" x2="0" y1="${g.pad.t}" y2="${g.y(0)}" stroke="#9ca3af" stroke-width="1" opacity="0"/>`;
            svg += `<circle data-dot r="5" fill="white" stroke-width="3" style="stroke: ${brand}" opacity="0"/>`;
            svg += `<rect x="${g.pad.l}" y="0" width="${g.iw}" height="${g.h}" fill="transparent" style="touch-action: pan-y"/>`;
            svg += '</svg>';
            el.innerHTML = svg;
            this._intro = false;

            const hit = el.querySelector('rect:last-of-type');
            const move = (e) => this.hover(e, g);
            hit.addEventListener('pointermove', move);
            hit.addEventListener('pointerdown', move);
            hit.addEventListener('pointerleave', () => this.leave());
        },
        hover(e, g) {
            const d = this.data;
            const rect = this.$refs.canvas.getBoundingClientRect();
            const px = e.clientX - rect.left - g.pad.l;
            let i = g.bars ? Math.floor(px / g.band) : Math.round((px / g.iw) * (g.n - 1));
            i = Math.max(0, Math.min(g.n - 1, i));
            const value = d.current[i];
            const svg = this.$refs.canvas.querySelector('svg');
            const cross = svg.querySelector('[data-cross]');
            const dot = svg.querySelector('[data-dot]');
            cross.setAttribute('x1', g.x(i));
            cross.setAttribute('x2', g.x(i));
            cross.setAttribute('opacity', 1);
            svg.querySelectorAll('[data-bar]').forEach((b) => b.classList.toggle('chart-dim', Number(b.dataset.bar) !== i));
            if (!g.bars && value !== undefined) {
                dot.setAttribute('cx', g.x(i));
                dot.setAttribute('cy', g.y(value));
                dot.setAttribute('opacity', 1);
            } else {
                dot.setAttribute('opacity', 0);
            }
            const count = d.counts[i];
            this.tip = {
                x: g.x(i),
                flip: g.x(i) > g.w - 170,
                label: d.mode === 'hours' ? `${d.labels[i]} – ${parseInt(d.labels[i], 10) + 1}h` : d.labels[i],
                value: value === undefined ? 'À venir' : fcfa(value),
                count: count === undefined ? '' : `${count} commande${count > 1 ? 's' : ''}`,
                previous: d.previous ? `${d.previousLabel} : ${fcfa(d.previous[i] || 0)}` : null,
            };
        },
        leave() {
            this.tip = null;
            const svg = this.$refs.canvas.querySelector('svg');
            svg?.querySelector('[data-cross]')?.setAttribute('opacity', 0);
            svg?.querySelector('[data-dot]')?.setAttribute('opacity', 0);
            svg?.querySelectorAll('[data-bar]').forEach((b) => b.classList.remove('chart-dim'));
        },
    }));
});

// Commandes en direct : minuteur qui avance tout seul entre deux rafraîchissements,
// et nombre de commandes en cours dans le titre de l'onglet (visible même depuis un autre onglet).
document.addEventListener('alpine:init', () => {
    window.Alpine.data('elapsed', () => ({
        init() {
            const since = Number(this.$el.dataset.since) * 1000;
            const tick = () => {
                const min = Math.floor((Date.now() - since) / 60000);
                this.$el.textContent = min < 1 ? '< 1 min' : min < 60 ? `${min} min` : `${Math.floor(min / 60)} h ${String(min % 60).padStart(2, '0')}`;
            };
            tick();
            this._timer = setInterval(tick, 15000);
        },
        destroy() {
            clearInterval(this._timer);
        },
    }));

    window.Alpine.data('liveTitle', () => ({
        init() {
            this._base = document.title.replace(/^\(\d+\)\s*/, '');
            const sync = () => {
                const n = Number(this.$el.dataset.count);
                document.title = (n > 0 ? `(${n}) ` : '') + this._base;
            };
            sync();
            this._obs = watchAttr(this.$el, 'data-count', sync);
        },
        destroy() {
            this._obs?.disconnect();
            document.title = this._base;
        },
    }));
});
