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
