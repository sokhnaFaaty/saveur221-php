// Mouvement du site. Voir aussi public/assets/css/mouvement.css.
(function () {
    const racine = document.documentElement;
    if (!racine.classList.contains('mv')) return; // moins d'animations demandees

    // ---------- Apparitions au defilement ----------
    const blocs = document.querySelectorAll('[data-mv]');
    if ('IntersectionObserver' in window) {
        // La grande marge du haut montre aussi ce qu'un defilement rapide a saute.
        const observateur = new IntersectionObserver((entrees) => {
            entrees.filter((e) => e.isIntersecting).forEach(({ target }, i) => {
                observateur.unobserve(target);
                const voisins = target.dataset.mv === 'tampon'
                    ? [...target.closest('[data-mv-groupe]').querySelectorAll('[data-mv="tampon"]')].indexOf(target)
                    : Math.min(i, 5);
                target.style.setProperty('--rang', voisins);
                target.classList.add('la');
            });
        }, { rootMargin: '100000px 0px -8% 0px', threshold: 0.05 });
        blocs.forEach((bloc) => observateur.observe(bloc));
    } else {
        blocs.forEach((bloc) => bloc.classList.add('la'));
    }

    // ---------- En-tete ----------
    const entete = document.getElementById('entete');
    if (entete) {
        const ajuster = () => entete.classList.toggle('compact', window.scrollY > 60);
        window.addEventListener('scroll', ajuster, { passive: true });
        ajuster();
    }

    // ---------- Braises du feu de bois ----------
    const toile = document.querySelector('.hero-braises');
    if (toile) braises(toile);

    function braises(toile) {
        const ctx = toile.getContext('2d');
        let largeur = 0, hauteur = 0, visible = true, image = null, avant = 0;
        const nouvelle = (partout) => ({
            x: Math.random() * largeur,
            y: partout ? Math.random() * hauteur : hauteur + 8,
            taille: 0.8 + Math.random() * 1.8,
            vitesse: 18 + Math.random() * 38,
            derive: Math.random() * Math.PI * 2,
            vie: 0.45 + Math.random() * 0.5,
        });
        let etincelles = [];

        const mesurer = () => {
            const ratio = Math.min(window.devicePixelRatio || 1, 2);
            largeur = toile.clientWidth;
            hauteur = toile.clientHeight;
            toile.width = largeur * ratio;
            toile.height = hauteur * ratio;
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            etincelles = Array.from({ length: largeur < 700 ? 16 : 34 }, () => nouvelle(true));
        };

        const dessiner = (t) => {
            const dt = Math.min((t - avant) / 1000, 0.05);
            avant = t;
            ctx.clearRect(0, 0, largeur, hauteur);
            ctx.globalCompositeOperation = 'lighter';
            etincelles.forEach((e, i) => {
                e.y -= e.vitesse * dt;
                e.derive += dt * 1.6;
                e.x += Math.sin(e.derive) * 10 * dt;
                // La braise s'eteint en montant et scintille un peu.
                const force = e.vie * Math.min(1, e.y / (hauteur * 0.7)) * (0.75 + 0.25 * Math.sin(e.derive * 5));
                if (e.y < -8 || force <= 0.02) { etincelles[i] = nouvelle(false); return; }
                const halo = ctx.createRadialGradient(e.x, e.y, 0, e.x, e.y, e.taille * 4);
                halo.addColorStop(0, 'rgba(255, 205, 130, ' + force + ')');
                halo.addColorStop(0.3, 'rgba(255, 120, 40, ' + force * 0.55 + ')');
                halo.addColorStop(1, 'rgba(255, 80, 20, 0)');
                ctx.fillStyle = halo;
                ctx.beginPath();
                ctx.arc(e.x, e.y, e.taille * 4, 0, Math.PI * 2);
                ctx.fill();
            });
            image = requestAnimationFrame(dessiner);
        };

        // Hors de l'ecran ou onglet cache : on arrete tout, la batterie dit merci.
        const regler = () => {
            const actif = visible && !document.hidden;
            if (actif && image === null) {
                avant = performance.now();
                image = requestAnimationFrame(dessiner);
            } else if (!actif && image !== null) {
                cancelAnimationFrame(image);
                image = null;
            }
        };

        mesurer();
        let attente;
        window.addEventListener('resize', () => {
            clearTimeout(attente);
            attente = setTimeout(() => { if (toile.clientWidth !== largeur) mesurer(); }, 150);
        });
        document.addEventListener('visibilitychange', regler);
        new IntersectionObserver(([e]) => { visible = e.isIntersecting; regler(); }).observe(toile);
        regler();
    }

    // ---------- Le plat vole vers le panier ----------
    let dernierClic = null;
    document.addEventListener('click', (e) => { dernierClic = e.target; }, true);

    // Appelee par panier.js : rend une promesse, le panier s'ouvre a l'arrivee.
    window.volerVersPanier = () => {
        const cible = [...document.querySelectorAll('[data-panier]')].find((el) => el.offsetParent !== null || el.getClientRects().length);
        const photo = dernierClic?.closest('[data-plat]')?.querySelector('img');
        if (!cible || !photo || !photo.complete) return Promise.resolve();

        const a = photo.getBoundingClientRect();
        const b = cible.getBoundingClientRect();
        if (a.bottom < 0 || a.top > window.innerHeight) return Promise.resolve();

        const cote = 96;
        const plat = photo.cloneNode();
        plat.removeAttribute('class');
        plat.removeAttribute('id');
        plat.removeAttribute('style');
        plat.className = 'plat-volant';
        plat.alt = '';
        Object.assign(plat.style, {
            width: cote + 'px', height: cote + 'px',
            left: a.left + a.width / 2 - cote / 2 + 'px', top: a.top + a.height / 2 - cote / 2 + 'px',
        });
        document.body.appendChild(plat);

        const dx = b.left + b.width / 2 - (a.left + a.width / 2);
        const dy = b.top + b.height / 2 - (a.top + a.height / 2);
        const sommet = Math.min(0, dy) - 60;
        const vol = plat.animate([
            { transform: 'translate(0, 0) scale(1.1)', opacity: 1 },
            { transform: 'translate(' + dx * 0.45 + 'px, ' + (sommet * 0.75) + 'px) scale(.85) rotate(12deg)', opacity: 1, offset: 0.45 },
            { transform: 'translate(' + dx + 'px, ' + dy + 'px) scale(.18) rotate(24deg)', opacity: 0.6 },
        ], { duration: 520, easing: 'cubic-bezier(.45, .05, .55, .95)' });

        return vol.finished.catch(() => {}).then(() => {
            plat.remove();
            cible.animate([{ scale: 1 }, { scale: 1.15 }, { scale: 1 }], { duration: 260, easing: 'ease-out' });
        });
    };

    // ---------- La cloche sonne quand il y a du nouveau ----------
    const badge = document.getElementById('badge-notifications');
    if (badge) {
        let connu = null;
        new MutationObserver(() => {
            const n = badge.classList.contains('hidden') ? 0 : parseInt(badge.textContent, 10) || 0;
            if (connu !== null && n > connu) {
                const cloche = document.querySelector('#btn-notifications i');
                cloche.classList.remove('cloche-sonne');
                void cloche.offsetWidth;
                cloche.classList.add('cloche-sonne');
            }
            connu = n;
        }).observe(badge, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['class'] });
    }

    // ---------- Chiffres de la caisse ----------
    document.querySelectorAll('[data-compteur]').forEach((el) => {
        const fin = el.textContent;
        const m = fin.match(/\d[\d ,\u00a0\u202f]*/);
        if (!m) return;
        const brut = m[0].trimEnd();
        const total = parseInt(brut.replace(/\D/g, ''), 10);
        if (!total) return;
        const separateur = (brut.match(/\D/) || [''])[0];
        const debut = performance.now();
        const pas = (t) => {
            const p = Math.min((t - debut) / 700, 1);
            const n = Math.round(total * (1 - Math.pow(1 - p, 3)));
            el.textContent = p < 1 ? fin.replace(brut, String(n).replace(/\B(?=(\d{3})+$)/g, separateur)) : fin;
            if (p < 1) requestAnimationFrame(pas);
        };
        requestAnimationFrame(pas);
    });

    // ---------- De la carte a la fiche : la photo du plat grandit ----------
    document.addEventListener('click', (e) => {
        const lien = e.target.closest('a[href^="/produits/"]');
        const photo = lien?.closest('[data-plat]')?.querySelector('img');
        if (!photo) return;
        // Un nom de transition ne peut servir qu'une fois par page.
        document.querySelectorAll('[data-photo-plat]').forEach((el) => { el.style.viewTransitionName = 'none'; });
        document.querySelectorAll('[data-plat] img').forEach((el) => { el.style.viewTransitionName = ''; });
        photo.style.viewTransitionName = 'plat';
    });
})();
