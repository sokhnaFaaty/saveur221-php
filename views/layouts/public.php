<?php

/** @var string $content */
$user = $_SESSION['user'] ?? null;
$chemin = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$baseChemin = $base ?? '';
if ($baseChemin !== '' && str_starts_with($chemin, $baseChemin)) {
    $chemin = substr($chemin, strlen($baseChemin));
}
$chemin = $chemin === '' ? '/' : $chemin;
$accueilActive = $chemin === '/';
$catalogueActive = str_starts_with($chemin, '/catalogue');
$mesCommandesActive = str_starts_with($chemin, '/mes-commandes');
$profilActive = str_starts_with($chemin, '/profil');
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= jetonCsrf() ?>">
    <title><?= isset($title) ? htmlspecialchars((string) $title) . ' - ' : '' ?>Saveur 221</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <script src="/assets/js/images.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            DEFAULT: '#A8291A',
                            dark: '#8A2013',
                            light: '#FBECEA'
                        },
                        bgdash: '#F0F6FF',
                    },
                    fontFamily: {
                        sans: ['Open Sans', 'sans-serif']
                    },
                },
            },
        };
    </script>
    <style>
        /* Masque toutes les scrollbars (page + blocs internes) tout en gardant le scroll */
        * { scrollbar-width: none; -ms-overflow-style: none; }
        *::-webkit-scrollbar { width: 0; height: 0; display: none; }
    </style>
    <?php include VIEW_PATH . '/partials/mouvement.php'; ?>
</head>
<body class="font-sans text-gray-800 bg-white">
<div id="overlay-panier" onclick="fermerPanier()" class="hidden fixed inset-0 bg-black/40 z-[55]"></div>

<aside id="panneau-panier" class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-[60] translate-x-full transition-transform duration-300 flex flex-col">
    <div class="flex items-center justify-between px-6 py-5 border-b border-gray-100">
        <div>
            <h2 class="font-extrabold text-lg">Mon Panier</h2>
            <p class="text-xs text-gray-400">Sauvegarde automatique</p>
        </div>
        <div class="flex items-center gap-4">
            <button onclick="viderPanier()" class="text-xs text-gray-400 hover:text-red-500 transition">Vider</button>
            <button onclick="fermerPanier()" class="text-gray-400 hover:text-gray-700"><i class="fa-solid fa-xmark"></i></button>
        </div>
    </div>

    <div id="liste-panier" class="flex-1 overflow-y-auto px-6"></div>

    <div class="border-t border-gray-100 px-6 py-5">
        <p class="text-xs text-gray-400 mb-3">Votre panier est conserve en local pendant votre navigation.</p>
        <div class="flex items-center justify-between mb-1 text-sm">
            <span class="text-gray-500">Mode de recuperation</span>
            <span class="font-semibold">Retrait au Restaurant (0 FCFA)</span>
        </div>
        <div class="flex items-center justify-between mb-4">
            <span class="font-bold">Total TTC estime</span>
            <span id="total-panier" class="font-extrabold text-primary text-lg">0 FCFA</span>
        </div>
        <p id="erreur-panier" role="alert" class="hidden mb-3 px-3 py-2 rounded-lg bg-red-50 text-red-700 text-sm font-semibold"></p>
        <button id="btn-valider-panier" onclick="validerPanier()" disabled
                class="w-full py-3 rounded-lg bg-primary text-white font-bold text-sm hover:bg-primary-dark transition disabled:opacity-40 disabled:cursor-not-allowed">
            Valider mon panier
        </button>
    </div>
</aside>

<script src="/assets/js/panier.js"></script>

<div id="modal-confirmation" class="hidden fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-sm p-6">
        <div class="flex items-start gap-3 mb-4">
            <span class="w-10 h-10 rounded-lg bg-red-50 text-red-600 flex items-center justify-center shrink-0">
                <i class="fa-regular fa-trash-can"></i>
            </span>
            <div>
                <h3 data-titre class="font-bold"></h3>
                <p class="text-xs text-gray-400">Attention: cette action necessite votre confirmation</p>
            </div>
        </div>
        <p data-message class="text-sm text-gray-600 mb-3"></p>
        <div class="bg-gray-50 rounded-lg px-3 py-2 mb-5 text-sm">
            <p class="text-xs text-gray-400 font-bold">ELEMENT CIBLE</p>
            <p data-cible class="font-semibold"></p>
        </div>
        <div class="flex items-center gap-3">
            <button type="button" onclick="fermerConfirmation()" class="flex-1 py-2.5 rounded-lg border border-gray-200 text-sm font-semibold hover:bg-gray-50 transition">Annuler</button>
            <form method="post" class="flex-1">
                <?= champCsrf() ?>
                <button type="submit" class="w-full py-2.5 rounded-lg bg-red-600 text-white text-sm font-semibold hover:bg-red-700 transition">Supprimer</button>
            </form>
        </div>
    </div>
</div>
<script src="/assets/js/confirm-modal.js"></script>
<?php if ($user && $user['role'] === 'CLIENT'): ?>
<script src="/assets/js/notification.js"></script>
<?php endif; ?>


    <div class="max-w-7xl mx-auto px-6 pt-14 sm:pt-20">

        <header id="entete" class="fixed top-0 inset-x-0 z-50 bg-white/95 backdrop-blur border-b border-gray-100 shadow-sm">
<div class="max-w-7xl mx-auto px-4 sm:px-6 flex items-center justify-between py-3 sm:py-5 gap-2">
                <a href="/" class="flex items-center gap-2 text-lg sm:text-xl font-extrabold shrink-0">
                    <span class="w-8 h-8 sm:w-10 sm:h-10 bg-primary rounded-lg flex items-center justify-center text-white">
                        <i class="fa-solid fa-utensils text-sm"></i>
                    </span>
                    Saveur <span class="text-primary">221</span>
                </a>
                <nav class="hidden md:flex items-center gap-8 font-semibold text-sm">
                    <a href="/" class="<?= $accueilActive ? 'text-primary underline underline-offset-8' : 'hover:text-primary transition' ?>">Accueil</a>
                    <a href="/catalogue" class="<?= $catalogueActive ? 'text-primary underline underline-offset-8' : 'hover:text-primary transition' ?>">Catalogues &amp; Menus</a>
                    <?php if ($user && $user['role'] === 'CLIENT'): ?>
                        <a href="/mes-commandes" class="<?= $mesCommandesActive ? 'text-primary underline underline-offset-8' : 'hover:text-primary transition' ?>">Mes commandes</a>
                        <a href="/profil" class="<?= $profilActive ? 'text-primary underline underline-offset-8' : 'hover:text-primary transition' ?>">Mon profil</a>
                    <?php endif; ?>
                </nav>
<div class="flex items-center gap-2 sm:gap-3 min-w-0">
                    <?php if ($user && in_array($user['role'], ['GERANT', 'ADMIN'], true)): ?>
                        <a href="/dashboard" class="px-3 sm:px-4 py-1.5 sm:py-2 rounded-lg bg-gray-900 text-white text-xs sm:text-sm font-semibold hover:bg-gray-800 transition flex items-center gap-2 whitespace-nowrap">
                            <i class="fa-solid fa-table-cells"></i> Espace <?= $user['role'] === 'ADMIN' ? 'Admin' : 'Gérant' ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($user && $user['role'] === 'CLIENT'): ?>
<div class="relative">
                            <button type="button" id="btn-notifications" onclick="basculerNotifications()" class="relative w-10 h-10 rounded-lg bg-primary-light text-primary hover:bg-primary hover:text-white transition flex items-center justify-center" aria-label="Notifications">
                                <i class="fa-regular fa-bell"></i>
                                <span id="badge-notifications" class="hidden absolute -top-1.5 -right-1.5 bg-red-500 text-white text-[10px] font-bold w-5 h-5 rounded-full flex items-center justify-center"></span>
                            </button>

                            <div id="panneau-notifications" class="hidden absolute right-0 mt-2 w-80 bg-white rounded-2xl shadow-2xl border border-gray-100 overflow-hidden z-50">
                                <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                                    <p class="text-sm font-bold text-gray-900">Notifications</p>
                                    <span id="nb-notifications-lues" class="text-[11px] text-gray-400"></span>
                                </div>
                                <div id="liste-notifications" class="max-h-80 overflow-y-auto"></div>
                            </div>
                        </div>
<button data-panier onclick="ouvrirPanier()" class="relative px-3 sm:px-4 py-1.5 sm:py-2 rounded-lg bg-primary-light text-primary text-xs sm:text-sm font-semibold flex items-center gap-1.5 sm:gap-2 whitespace-nowrap">
                            <i class="fa-solid fa-bag-shopping"></i> <span class="hidden sm:inline">Mon Panier</span>
                            <span id="badge-panier" class="hidden absolute -top-2 -right-2 bg-primary text-white text-[10px] w-5 h-5 rounded-full flex items-center justify-center"></span>
                        </button>
                    <?php endif; ?>
                    <?php if ($user): ?>
                        <span class="text-sm font-semibold hidden sm:inline"><?= htmlspecialchars($user['prenom']) ?></span>
<form method="post" action="/deconnexion" class="contents">
<?= champCsrf() ?>
<button type="submit" class="px-3 sm:px-4 py-1.5 sm:py-2 rounded-lg border border-gray-200 text-xs sm:text-sm font-semibold hover:border-primary hover:text-primary transition flex items-center gap-1.5 sm:gap-2 whitespace-nowrap">
                            <i class="fa-solid fa-arrow-right-from-bracket"></i> <span class="hidden sm:inline">Déconnexion</span>
                        </button>
</form>
                    <?php else: ?>
                        <a href="/connexion" class="px-3 sm:px-4 py-1.5 sm:py-2 rounded-lg border border-gray-200 text-xs sm:text-sm font-semibold hover:border-primary hover:text-primary transition whitespace-nowrap">Connexion</a>
                        <a href="/inscription" class="hidden sm:inline-block px-3 sm:px-4 py-1.5 sm:py-2 rounded-lg bg-primary text-white text-xs sm:text-sm font-semibold hover:bg-primary-dark transition whitespace-nowrap">Créer un compte</a>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <?php if ($flash = $_SESSION['flash'] ?? null): unset($_SESSION['flash']); ?>
            <div class="message-flash mt-5 px-4 py-3 rounded-lg text-sm font-semibold <?= $flash['type'] === 'success' ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700' ?>">
                <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>

        <?= $content ?>
    </div>

    <footer class="bg-gray-900 text-gray-400 mt-16 py-12 pb-24 md:pb-12">
        <div class="max-w-7xl mx-auto px-6 grid md:grid-cols-4 gap-10">
            <div>
                <div class="flex items-center gap-2 text-white font-extrabold text-lg mb-3">
                    <span class="w-9 h-9 bg-primary rounded-lg flex items-center justify-center">
                        <i class="fa-solid fa-utensils text-sm"></i>
                    </span>
                    Saveur <span class="text-primary">221</span>
                </div>
                <p class="text-sm mb-3">La haute gastronomie sénégalaise préparée avec passion. Ingrédients frais locaux, cuisson au feu de bois.</p>
                <a href="/inscription" class="text-sm font-semibold text-primary hover:underline">Devenir client</a>
            </div>
            <div>
                <h4 class="text-xs font-bold uppercase tracking-widest text-gray-500 mb-4">Navigation</h4>
                <nav class="space-y-2.5 text-sm">
                    <a href="/" class="flex items-center gap-2 hover:text-white transition"><i class="fa-solid fa-angle-right text-primary text-xs"></i> Accueil</a>
                    <a href="/catalogue" class="flex items-center gap-2 hover:text-white transition"><i class="fa-solid fa-angle-right text-primary text-xs"></i> Notre carte &amp; menus</a>
                    <a href="/connexion" class="flex items-center gap-2 hover:text-white transition"><i class="fa-solid fa-angle-right text-primary text-xs"></i> Connexion</a>
                    <a href="/inscription" class="flex items-center gap-2 hover:text-white transition"><i class="fa-solid fa-angle-right text-primary text-xs"></i> Créer un compte</a>
                    <?php if ($user && $user['role'] === 'CLIENT'): ?>
<a href="/mes-commandes" class="flex items-center gap-2 hover:text-white transition"><i class="fa-solid fa-angle-right text-primary text-xs"></i> Mes commandes</a>
<?php endif; ?>
                </nav>
            </div>
            <div>
                <h4 class="text-xs font-bold uppercase tracking-widest text-gray-500 mb-4">Acces direct</h4>
                <ul class="space-y-2.5 text-sm">
                    <li class="flex items-start gap-2.5"><i class="fa-solid fa-location-dot text-primary mt-0.5"></i> Route des Almadies, Dakar, Sénégal</li>
                    <li class="flex items-start gap-2.5"><i class="fa-solid fa-phone text-primary mt-0.5"></i> +221 78 540 55 93</li>
                    <li class="flex items-start gap-2.5"><i class="fa-solid fa-clock text-primary mt-0.5"></i> Ouvert 7j/7 de 11h30 à 23h30</li>
                </ul>
                <h5 class="text-xs font-bold uppercase tracking-widest text-gray-500 mt-5 mb-2">Modalité</h5>
                <p class="text-sm">Commande en ligne&nbsp;: retrait au comptoir ou livraison.</p>
            </div>
            <div>
                <h4 class="text-xs font-bold uppercase tracking-widest text-gray-500 mb-4">Moyens de paiement</h4>
                <div class="flex flex-col gap-3 mt-3">
                    <!-- Wave -->
                    <div class="flex items-center gap-3">
                        <div class="bg-white/95 p-1 rounded flex items-center justify-center w-9 h-6 shadow-sm shrink-0">
                            <img src="/assets/img/paiements/wave.jpg" class="h-full w-full object-contain" alt="Wave">
                        </div>
                        <span class="text-white text-sm font-medium">Wave</span>
                    </div>

                    <!-- Orange Money -->
                    <div class="flex items-center gap-3">
                        <div class="bg-white/95 p-1 rounded flex items-center justify-center w-9 h-6 shadow-sm shrink-0">
                            <img src="/assets/img/paiements/om.png" class="h-full w-full object-contain" alt="Orange Money">
                        </div>
                        <span class="text-white text-sm font-medium">Orange Money</span>
                    </div>

                    <!-- Espèces -->
                    <div class="flex items-center gap-3">
                        <div class="bg-white/95 p-1 rounded flex items-center justify-center w-9 h-6 shadow-sm shrink-0">
                            <img src="/assets/img/paiements/especes.jpg" class="h-full w-full object-contain" alt="Espèces">
                        </div>
                        <span class="text-white text-sm font-medium">Espèces</span>
                    </div>

                    <!-- Carte Bancaire -->
                    <div class="flex items-center gap-3">
                        <div class="bg-white/95 p-1 rounded flex items-center justify-center w-9 h-6 shadow-sm shrink-0">
                            <img src="/assets/img/paiements/carte.jpg" class="h-full w-full object-contain" alt="Carte Bancaire">
                        </div>
                        <span class="text-white text-sm font-medium">Carte Bancaire</span>
                    </div>
                </div>
            </div>
        </div>
    </footer>

<!-- Barre de navigation bas (mobile) : même design que l'espace admin -->
    <nav class="md:hidden fixed bottom-0 inset-x-0 z-50 bg-white border-t border-gray-200 shadow-[0_-4px_20px_rgba(0,0,0,0.08)] px-4 pb-[env(safe-area-inset-bottom)]">
        <div class="flex items-center justify-between py-2">
            <a href="/" class="flex flex-col items-center gap-1 text-[11px] font-semibold <?= $accueilActive ? 'text-primary' : 'text-gray-600 hover:text-primary' ?> transition">
                <span class="w-10 h-10 rounded-full bg-primary-light text-primary flex items-center justify-center">
                    <i class="fa-solid fa-house"></i>
                </span>
                Accueil
            </a>

            <div class="relative">
                <button id="btn-plus-mobile" onclick="basculerCentreControle()" class="flex flex-col items-center gap-1 text-[11px] font-semibold text-gray-600 hover:text-primary transition">
                    <span class="-mt-6 w-14 h-14 rounded-full bg-primary text-white flex items-center justify-center shadow-lg ring-4 ring-primary-light">
                        <i id="icone-plus-mobile" class="fa-solid fa-plus text-xl"></i>
                    </span>
                    <span class="text-primary font-bold">Plus</span>
                </button>

                <div id="centre-controle" class="hidden absolute bottom-full left-1/2 -translate-x-1/2 mb-3 w-64 bg-white rounded-2xl shadow-2xl border border-gray-100 p-3 space-y-1">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400 px-2 pb-1">Plus d'options</p>
                    <a href="/catalogue" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-semibold <?= $catalogueActive ? 'bg-primary-light text-primary' : 'text-gray-700 hover:bg-gray-50' ?>"><i class="fa-solid fa-book-open w-4 text-primary"></i> Notre carte &amp; menus</a>
                    <a href="tel:+221785405593" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50"><i class="fa-solid fa-phone w-4 text-primary"></i> Appeler le restaurant</a>
                    <?php if ($user && $user['role'] === 'CLIENT'): ?>
                    <a href="/mes-commandes" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-semibold <?= $mesCommandesActive ? 'bg-primary-light text-primary' : 'text-gray-700 hover:bg-gray-50' ?>"><i class="fa-solid fa-receipt w-4 text-primary"></i> Mes commandes</a>
                    <a href="/profil" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-semibold <?= $profilActive ? 'bg-primary-light text-primary' : 'text-gray-700 hover:bg-gray-50' ?>"><i class="fa-solid fa-user w-4 text-primary"></i> Mon profil</a>
                    <?php elseif ($user && in_array($user['role'], ['GERANT', 'ADMIN'], true)): ?>
                    <a href="/dashboard" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50"><i class="fa-solid fa-table-cells w-4 text-primary"></i> Espace <?= $user['role'] === 'ADMIN' ? 'admin' : 'gérant' ?></a>
                    <form method="post" action="/deconnexion" class="contents">
<?= champCsrf() ?>
<button type="submit" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50 w-full text-left"><i class="fa-solid fa-arrow-right-from-bracket w-4 text-primary"></i> Déconnexion</button>
</form>
                    <?php else: ?>
                    <a href="/connexion" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-semibold <?= $profilActive ? 'bg-primary-light text-primary' : 'text-gray-700 hover:bg-gray-50' ?>"><i class="fa-solid fa-right-to-bracket w-4 text-primary"></i> Connexion</a>
                    <a href="/inscription" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50"><i class="fa-solid fa-user-plus w-4 text-primary"></i> Créer un compte</a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($user && $user['role'] === 'CLIENT'): ?>
                <button type="button" data-panier onclick="ouvrirPanier()" class="relative flex flex-col items-center gap-1 text-[11px] font-semibold text-gray-600 hover:text-primary transition">
                    <span class="w-10 h-10 rounded-full bg-primary-light text-primary flex items-center justify-center">
                        <i class="fa-solid fa-bag-shopping"></i>
                    </span>
                    Panier
                    <span id="badge-panier-bas" class="hidden absolute top-0 right-1/2 translate-x-2 bg-primary text-white text-[9px] w-4 h-4 rounded-full flex items-center justify-center"></span>
                </button>
            <?php elseif ($user && in_array($user['role'], ['GERANT', 'ADMIN'], true)): ?>
                <a href="/dashboard" class="flex flex-col items-center gap-1 text-[11px] font-semibold text-gray-600 hover:text-primary transition">
                    <span class="w-10 h-10 rounded-full bg-primary-light text-primary flex items-center justify-center">
                        <i class="fa-solid fa-table-cells"></i>
                    </span>
                    Espace
                </a>
            <?php else: ?>
                <a href="/catalogue" class="flex flex-col items-center gap-1 text-[11px] font-semibold <?= $catalogueActive ? 'text-primary' : 'text-gray-600 hover:text-primary' ?> transition">
                    <span class="w-10 h-10 rounded-full bg-primary-light text-primary flex items-center justify-center">
                        <i class="fa-solid fa-book-open"></i>
                    </span>
                    Carte
                </a>
            <?php endif; ?>
        </div>
    </nav>

    <script>
        function basculerCentreControle() {
            const panneau = document.getElementById('centre-controle');
            const icone = document.getElementById('icone-plus-mobile');
            const ouvre = panneau.classList.toggle('hidden');
            icone.classList.toggle('fa-xmark', !ouvre);
            icone.classList.toggle('fa-plus', ouvre);
        }
    </script>

</body>

</html>