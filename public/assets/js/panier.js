const CLE_PANIER = 'saveur221_panier';

function lirePanier() {
    try { return JSON.parse(localStorage.getItem(CLE_PANIER)) || []; }
    catch { return []; }
}

function ecrirePanier(panier) {
    afficherErreurPanier('');
    localStorage.setItem(CLE_PANIER, JSON.stringify(panier));
    mettreAJourAffichage();
}

function echapperHtml(texte) {
    return String(texte ?? '').replace(/[&<>"']/g, (c) => '&#' + c.charCodeAt(0) + ';');
}

function ajouterAuPanier(produit, quantite = 1) {
    const panier = lirePanier();
    const existant = panier.find((item) => item.id == produit.id);

    if (existant) {
        existant.quantite = Math.min(50, existant.quantite + quantite);
        if (produit.instructions) existant.instructions = produit.instructions;
    } else {
        panier.push({ id: produit.id, nom: produit.nom, prix: parseFloat(produit.prix), image: produit.image, quantite, instructions: produit.instructions || '' });
    }

    ecrirePanier(panier);

    // Le plat vole d'abord vers le panier (mouvement.js), s'il y a lieu.
    (window.volerVersPanier ? window.volerVersPanier() : Promise.resolve()).then(ouvrirPanier);
}

function changerQuantite(id, delta) {
    const panier = lirePanier();
    const item = panier.find((i) => i.id == id);
    if (!item) return;
    item.quantite = Math.min(50, item.quantite + delta);
    ecrirePanier(item.quantite <= 0 ? panier.filter((i) => i.id != id) : panier);
}

function retirerDuPanier(id) {
    ecrirePanier(lirePanier().filter((i) => i.id != id));
}

function viderPanier() {
    ecrirePanier([]);
}

function ouvrirPanier() {
    document.getElementById('panneau-panier')?.classList.remove('translate-x-full');
    document.getElementById('overlay-panier')?.classList.remove('hidden');
}

function fermerPanier() {
    document.getElementById('panneau-panier')?.classList.add('translate-x-full');
    document.getElementById('overlay-panier')?.classList.add('hidden');
}

function mettreAJourAffichage() {
    const panier = lirePanier();
    const badge = document.getElementById('badge-panier');
    const totalArticles = panier.reduce((s, i) => s + i.quantite, 0);

    if (badge) {
        badge.textContent = totalArticles;
        badge.classList.toggle('hidden', totalArticles === 0);
    }

    const badgeBas = document.getElementById('badge-panier-bas');
    if (badgeBas) {
        badgeBas.textContent = totalArticles;
        badgeBas.classList.toggle('hidden', totalArticles === 0);
    }

    const liste = document.getElementById('liste-panier');
    if (!liste) return;

    liste.innerHTML = panier.length === 0
        ? '<p class="text-center text-gray-400 py-10 text-sm">Votre panier est vide.</p>'
        : panier.map((item) => `
            <div class="flex items-center gap-3 py-3 border-b border-gray-50">
                <img src="${echapperHtml(item.image || '/assets/img/maquettes/ThieboudienneRouge.jpg')}" alt="" class="w-14 h-14 rounded-lg object-cover">
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold truncate">${echapperHtml(item.nom)}</p>
                    ${item.instructions ? `<p class="text-[11px] text-gray-500 italic truncate">${echapperHtml(item.instructions)}</p>` : ''}
                    <p class="text-primary font-bold text-sm">${Number(item.prix).toLocaleString('fr-FR')} FCFA</p>
                </div>
                <div class="flex items-center gap-1.5">
                    <button onclick="changerQuantite(${Number(item.id)}, -1)" class="w-6 h-6 rounded border border-gray-200 text-xs">-</button>
                    <span class="text-sm w-4 text-center">${Number(item.quantite)}</span>
                    <button onclick="changerQuantite(${Number(item.id)}, 1)" class="w-6 h-6 rounded border border-gray-200 text-xs">+</button>
                </div>
                <button onclick="retirerDuPanier(${Number(item.id)})" class="text-red-400 hover:text-red-600 text-sm px-1">
                    <i class="fa-regular fa-trash-can"></i>
                </button>
            </div>
        `).join('');

    const total = panier.reduce((s, i) => s + i.prix * i.quantite, 0);
    const totalEl = document.getElementById('total-panier');
    if (totalEl) totalEl.textContent = total.toLocaleString('fr-FR') + ' FCFA';

    const boutonValider = document.getElementById('btn-valider-panier');
    if (boutonValider) boutonValider.disabled = panier.length === 0;
}

async function validerPanier() {
    const panier = lirePanier();
    if (panier.length === 0) return;

    const bouton = document.getElementById('btn-valider-panier');
    bouton.disabled = true;
    bouton.textContent = 'Validation en cours...';
    afficherErreurPanier('');

    try {
        const reponse = await fetch('/commandes', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({
                lignes: panier.map((i) => ({ produit_id: i.id, quantite: i.quantite, instructions: i.instructions || '' })),
            }),
        });
        const donnees = await reponse.json();

        // Le panier n'est vide qu'une fois la commande vraiment enregistree.
        if (reponse.ok) {
            viderPanier();
            window.location.href = donnees.redirection;
            return;
        }
        if (reponse.status === 401) {
            window.location.href = donnees.redirection;
            return;
        }
        afficherErreurPanier(donnees.erreur);
    } catch {
        afficherErreurPanier('Connexion impossible, votre panier est conservé. Réessayez.');
    }
    bouton.disabled = false;
    bouton.textContent = 'Valider mon panier';
}

function afficherErreurPanier(message) {
    const zone = document.getElementById('erreur-panier');
    if (!zone) return;
    zone.textContent = message || '';
    zone.classList.toggle('hidden', !message);
}

document.addEventListener('DOMContentLoaded', mettreAJourAffichage);