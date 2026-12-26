<?php

declare(strict_types=1);

namespace App\Services;

use Exceptions\AuthException;

/**
 * Freine les essais de mots de passe en serie.
 * Les compteurs sont de petits fichiers temporaires : aucune table a creer.
 */
class LimiteurConnexion
{
    private const FENETRE = 15 * 60; // 15 minutes
    private const MAX_PAR_COMPTE = 5;
    private const MAX_PAR_ADRESSE = 50;

    public function verifier(string $identifiant): void
    {
        foreach ($this->compteurs($identifiant) as $fichier => $max) {
            if (count($this->lire($fichier)) >= $max) {
                throw new AuthException('Trop de tentatives. Patientez 15 minutes avant de reessayer.');
            }
        }
    }

    public function enregistrerEchec(string $identifiant): void
    {
        foreach (array_keys($this->compteurs($identifiant)) as $fichier) {
            $echecs = $this->lire($fichier);
            $echecs[] = time();
            @file_put_contents($fichier, json_encode($echecs), LOCK_EX);
        }
    }

    public function effacer(string $identifiant): void
    {
        $fichier = array_key_first($this->compteurs($identifiant));
        if (is_file($fichier)) {
            @unlink($fichier);
        }
    }

    /** @return array<string, int> chemin du compteur => nombre maximum d'echecs */
    private function compteurs(string $identifiant): array
    {
        $dossier = sys_get_temp_dir() . '/saveur221-connexions';
        if (!is_dir($dossier)) {
            @mkdir($dossier, 0700, true);
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';

        return [
            $dossier . '/' . hash('sha256', mb_strtolower($identifiant) . '|' . $ip) => self::MAX_PAR_COMPTE,
            $dossier . '/' . hash('sha256', 'ip|' . $ip) => self::MAX_PAR_ADRESSE,
        ];
    }

    /** @return int[] dates des echecs recents */
    private function lire(string $fichier): array
    {
        $contenu = is_file($fichier) ? json_decode((string) @file_get_contents($fichier), true) : [];
        $limite = time() - self::FENETRE;
        return array_values(array_filter(is_array($contenu) ? $contenu : [], fn ($t) => is_int($t) && $t > $limite));
    }
}
