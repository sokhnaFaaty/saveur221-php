<?php
function isConnected() {
    return isset($_SESSION["user"]);
}

function hasRole(string $role) {
    if (!isConnected() || !isset($_SESSION["user"]["role"])) {
        return false;
    }
    return $_SESSION["user"]["role"] == $role;
}
function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

//Stocke les erreurs de validation par champ (affichées sous chaque input)
function flashErreurs(array $erreurs, array $anciennes = []): void
{
    // Un mot de passe ne doit jamais etre garde en session.
    foreach (array_keys($anciennes) as $cle) {
        if (str_contains((string) $cle, 'mot_de_passe') || $cle === 'confirmation') {
            unset($anciennes[$cle]);
        }
    }

    $_SESSION['erreurs'] = $erreurs;
    if ($anciennes !== []) {
        $_SESSION['anciennes'] = $anciennes;
    }
}

//Retourne le message d'erreur du champ donné, ou '' si aucun. 
function erreurChamp(string $champ): string
{
    return (string) ($_SESSION['erreurs'][$champ] ?? '');
}

//Retourne la valeur saisie précédemment pour le champ donné. 
function ancienneValeur(string $champ, string $defaut = ''): string
{
    return (string) ($_SESSION['anciennes'][$champ] ?? $defaut);
}

//face les erreurs/anciennes valeurs après affichage du formulaire. 
function effacerErreursFormulaire(): void
{
    unset($_SESSION['erreurs'], $_SESSION['anciennes']);
}

/** @return array{items: array, page: int, totalPages: int, total: int} */
function paginer(array $items, int $page, int $parPage = 6): array
{
    $total = count($items);
    $totalPages = max(1, (int) ceil($total / $parPage));
    $page = max(1, min($page, $totalPages));
    $debut = ($page - 1) * $parPage;

    return ['items' => array_slice($items, $debut, $parPage), 'page' => $page, 'totalPages' => $totalPages, 'total' => $total];
}

function estHttps(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function demarrerSession(): void
{
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => estHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function envoyerEntetesSecurite(): void
{
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: base-uri 'self'; object-src 'none'; form-action 'self'; frame-ancestors 'self'");
    if (estHttps()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

// Jeton CSRF : unique par session, verifie par le Router sur chaque POST.
function jetonCsrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

// A placer dans chaque <form method="post">.
function champCsrf(): string
{
    return '<input type="hidden" name="_token" value="' . jetonCsrf() . '">';
}

// Vrai si la requete vient de fetch() et attend une reponse JSON.
function attendJson(): bool
{
    return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
}

function repondreJson(array $donnees, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE);
    exit;
}

// Valeur PHP ecrite dans un <script> : < > & et guillemets sont neutralises.
function js(mixed $valeur): string
{
    return (string) json_encode($valeur, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}
