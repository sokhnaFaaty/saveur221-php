<?php

declare(strict_types=1);

namespace App\Services;

use App\Interfaces\ClientRepositoryInterface;
use App\Interfaces\RememberTokenRepositoryInterface;
use App\Interfaces\UtilisateurRepositoryInterface;
use App\Models\Client;
use App\Models\Utilisateur;
use Exceptions\AuthException;

class AuthService
{
    public const COOKIE_NAME = 'remember_me';
    public const COOKIE_DUREE = 30 * 24 * 3600; // 30 jours

    // Empreinte d'un mot de passe inexistant, pour comparer meme sans compte.
    private const EMPREINTE_FICTIVE = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public function __construct(
        private ClientRepositoryInterface $clients,
        private UtilisateurRepositoryInterface $utilisateurs,
        private RememberTokenRepositoryInterface $tokens,
        private LimiteurConnexion $limiteur,
    ) {}

    public function authentifier(string $identifiant, string $motDePasse, bool $seSouvenir = false): array
    {
        if (!Validator::estRempli($identifiant)) {
            throw new AuthException('Email ou telephone obligatoire.', 'email');
        }
        if (!Validator::estRempli($motDePasse)) {
            throw new AuthException('Mot de passe obligatoire.', 'mot_de_passe');
        }

        $identifiant = (string) preg_replace('/\s+/', '', $identifiant);
        $this->limiteur->verifier($identifiant);

        $client = $this->clients->findByEmail($identifiant);
        if ($client === null && !str_contains($identifiant, '@')) {
            $client = $this->clients->findByTelephone($identifiant);
        }
        $utilisateur = $this->utilisateurs->findByEmail($identifiant);

        // Le meme email peut exister cote client et cote staff : c'est le mot de passe qui tranche.
        foreach (['CLIENT' => $client, 'UTILISATEUR' => $utilisateur] as $type => $compte) {
            if ($compte === null || !password_verify($motDePasse, $compte->motDePasse)) {
                continue;
            }
            if ($type === 'UTILISATEUR' && !$compte->actif) {
                throw new AuthException('Ce compte a ete desactive. Contactez un administrateur.');
            }

            $this->limiteur->effacer($identifiant);
            return $this->connecter($type, $compte, $seSouvenir);
        }

        if ($client === null && $utilisateur === null) {
            // Meme duree de reponse que le compte existe ou non.
            password_verify($motDePasse, self::EMPREINTE_FICTIVE);
        }

        $this->limiteur->enregistrerEchec($identifiant);
        throw new AuthException('Identifiant ou mot de passe incorrect.');
    }

    /** Appelee a chaque page : relit le compte en base pour que tout changement compte tout de suite. */
    public function synchroniserSession(): void
    {
        $user = $_SESSION['user'] ?? null;
        if ($user === null) {
            $this->loginFromRememberToken();
            return;
        }

        $type = ($user['role'] ?? '') === 'CLIENT' ? 'CLIENT' : 'UTILISATEUR';
        $compte = $this->trouverCompteActif($type, (int) ($user['id'] ?? 0));
        $empreinte = $compte === null ? '' : $this->empreinte($compte);

        // Compte supprime, desactive, ou mot de passe change depuis un autre appareil.
        if ($compte === null || ($user['empreinte'] ?? $empreinte) !== $empreinte) {
            $this->oublierCookie();
            session_regenerate_id(true);
            unset($_SESSION['user'], $_SESSION['csrf']);
            return;
        }

        $_SESSION['user'] = $this->donneesSession($type, $compte);
    }

    /** Apres un changement de mot de passe : les autres appareils sont deconnectes. */
    public function apresChangementMotDePasse(): void
    {
        $user = $_SESSION['user'];
        $type = $user['role'] === 'CLIENT' ? 'CLIENT' : 'UTILISATEUR';
        $this->tokens->deleteForUser($type, (int) $user['id']);
        $this->oublierCookie();
        session_regenerate_id(true);

        $compte = $this->trouverCompteActif($type, (int) $user['id']);
        if ($compte !== null) {
            $_SESSION['user'] = $this->donneesSession($type, $compte);
        }
    }

    public function loginFromRememberToken(): bool
    {
        if (!empty($_SESSION['user'])) {
            return true;
        }

        $token = $_COOKIE[self::COOKIE_NAME] ?? '';
        if ($token === '') {
            return false;
        }

        $trouve = $this->tokens->findByHash(hash('sha256', $token));
        if ($trouve === null) {
            $this->oublierCookie();
            return false;
        }

        [$userType, $userId] = $trouve;
        $compte = $this->trouverCompteActif($userType, $userId);
        if ($compte === null) {
            $this->tokens->deleteForUser($userType, $userId);
            $this->oublierCookie();
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user'] = $this->donneesSession($userType, $compte);
        return true;
    }

    public function logout(): void
    {
        $token = $_COOKIE[self::COOKIE_NAME] ?? '';
        if ($token !== '') {
            $this->tokens->deleteByHash(hash('sha256', $token));
        }
        $this->oublierCookie();
        $_SESSION = [];
        session_regenerate_id(true);
    }

    private function trouverCompteActif(string $type, int $id): Client|Utilisateur|null
    {
        if ($type === 'CLIENT') {
            return $this->clients->findById($id);
        }
        $utilisateur = $this->utilisateurs->findById($id);
        return $utilisateur !== null && $utilisateur->actif ? $utilisateur : null;
    }

    /** @return array<string, mixed> */
    private function donneesSession(string $type, Client|Utilisateur $compte): array
    {
        return [
            'id' => $compte->id, 'nom' => $compte->nom, 'prenom' => $compte->prenom,
            'email' => $compte->email, 'image' => $compte->image,
            'role' => $type === 'CLIENT' ? 'CLIENT' : $compte->role,
            'empreinte' => $this->empreinte($compte),
        ];
    }

    // Change en meme temps que le mot de passe, sans le reveler.
    private function empreinte(Client|Utilisateur $compte): string
    {
        return substr(hash('sha256', $compte->motDePasse), 0, 16);
    }

    private function connecter(string $userType, Client|Utilisateur $compte, bool $seSouvenir): array
    {
        // Nouvel identifiant de session et nouveau jeton CSRF a chaque connexion.
        session_regenerate_id(true);
        unset($_SESSION['csrf'], $_SESSION['anciennes'], $_SESSION['erreurs']);

        $donneesSession = $this->donneesSession($userType, $compte);
        $_SESSION['user'] = $donneesSession;

        if ($seSouvenir) {
            $token = bin2hex(random_bytes(32));
            $this->tokens->create($userType, $compte->id, hash('sha256', $token),
                date('Y-m-d H:i:s', time() + self::COOKIE_DUREE));
            setcookie(self::COOKIE_NAME, $token, [
                'expires' => time() + self::COOKIE_DUREE, 'path' => '/',
                'secure' => estHttps(), 'httponly' => true, 'samesite' => 'Lax',
            ]);
        }

        return $donneesSession;
    }

    private function oublierCookie(): void
    {
        setcookie(self::COOKIE_NAME, '', [
            'expires' => time() - 3600, 'path' => '/',
            'secure' => estHttps(), 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
}