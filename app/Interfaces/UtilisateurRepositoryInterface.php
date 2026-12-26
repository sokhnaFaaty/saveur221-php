<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Models\Utilisateur;

interface UtilisateurRepositoryInterface
{
    public function findById(int $id): ?Utilisateur;
    public function findByEmail(string $email): ?Utilisateur;
    public function findAll(): array;
    public function create(array $data): \App\Models\Utilisateur;
    public function update(int $id, array $data): void;
    public function updateProfil(int $id, string $nom, string $prenom, string $email, ?string $telephone, ?string $adresse, ?string $image): void;
    public function updateMotDePasse(int $id, string $motDePasse): void;
    public function updateStatut(int $id, bool $actif): void;
    public function delete(int $id): void;

    /** @return Utilisateur[] */
    public function findDeleted(): array;

    public function restore(int $id): void;

    public function forceDelete(int $id): void;
}
