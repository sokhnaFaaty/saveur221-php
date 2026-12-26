<?php

declare(strict_types=1);

namespace App\Controllers;

abstract class Controller
{
    /** @return array<string, mixed> */
    protected function input(): array
    {
        if (!empty($_POST)) {
            return $_POST;
        }
        $corps = json_decode(file_get_contents('php://input') ?: '', true);
        return is_array($corps) ? $corps : [];
    }

    protected function value(string $key, mixed $default = null): mixed
    {
        $valeur = $_POST[$key] ?? $_GET[$key] ?? $default;
        return is_array($valeur) ? $default : $valeur;
    }

    // Retourne une valeur numerique, ou $defaut si absente/vide/non numerique (jamais de required)
    protected function valeurNumerique(string $key, mixed $defaut = 0): mixed
    {
        $v = $this->value($key);
        return (is_numeric($v) && $v !== '') ? $v : $defaut;
    }

    /** Redirige vers le formulaire avec les erreurs par champ (sous les inputs) ou un flash global. */
    protected function redirigerErreurFormulaire(\Exceptions\AppException $e, array $anciennes, string $url): never
    {
        if ($e->champ !== null) {
            flashErreurs([$e->champ => $e->getMessage()], $anciennes);
        } else {
            flash('error', $e->getMessage());
        }
        \Core\View::redirect($url);
    }

    /** Lien d'image colle a la main : seuls https:// et les images du site sont acceptes. */
    protected function lienImage(string $key): ?string
    {
        $lien = trim((string) $this->value($key, ''));
        if ($lien === '') {
            return null;
        }
        $interne = preg_match('#^/assets/[A-Za-z0-9_./-]+$#', $lien) === 1 && !str_contains($lien, '..');
        $externe = str_starts_with($lien, 'https://') && filter_var($lien, FILTER_VALIDATE_URL) !== false;
        if (!$interne && !$externe) {
            throw new \Exceptions\ValidationException("Le lien de l'image doit commencer par https://.");
        }
        return $lien;
    }
}
