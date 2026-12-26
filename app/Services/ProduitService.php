<?php

declare(strict_types=1);

namespace App\Services;

use App\Interfaces\CategorieRepositoryInterface;
use App\Interfaces\ProduitRepositoryInterface;
use App\Models\Produit;
use Exceptions\CategorieInexistanteException;
use Exceptions\ProduitInexistantException;
use Exceptions\ValidationException;

class ProduitService
{
    public function __construct(
        private ProduitRepositoryInterface $produits,
        private CategorieRepositoryInterface $categories,
    ) {}

    public function ajouterProduit(array $data): Produit
    {
        $this->validerDonnees($data, null);
        return $this->produits->create($data);
    }

    public function listerProduits(): array
    {
        return $this->produits->findAll();
    }

    public function listerParCategorie(int $categorieId): array
    {
        return $this->produits->findByCategorie($categorieId);
    }

    public function rechercherProduit(string $motCle): array
    {
        return $this->produits->search($motCle);
    }

    public function listerProduitsDisponibles(): array
    {
        return array_values(array_filter($this->produits->findAll(), fn (Produit $p) => $p->disponible()));
    }

    public function listerProduitsEnRupture(): array
    {
        return $this->produits->findEnRupture();
    }

    public function listerProduitsStockFaible(): array
    {
        return $this->produits->findStockFaible();
    }

    public function modifierProduit(int $id, array $data): void
    {
        if ($this->produits->findById($id) === null) {
            throw new ProduitInexistantException("Aucun produit trouve avec l'id $id");
        }
        $this->validerDonnees($data, $id);
        $this->produits->update($id, $data);
    }

    public function supprimerProduit(int $id): void
    {
        $this->produits->delete($id);
    }

    public function listerProduitsSupprimes(): array
    {
        return $this->produits->findDeleted();
    }

    public function restaurerProduit(int $id): void
    {
        $this->produits->restore($id);
    }

    public function supprimerProduitDefinitivement(int $id): void
    {
        $this->produits->forceDelete($id);
    }

    public function approvisionner(int $id, mixed $quantiteBrute): void
    {
        if (!Validator::estRempli((string) $quantiteBrute) || !Validator::estNumerique($quantiteBrute)) {
            throw new ValidationException('La quantite est obligatoire et doit etre un nombre.', 'quantite');
        }
        $quantite = (int) $quantiteBrute;
        if ($quantite <= 0) {
            throw new ValidationException('La quantite doit etre positive.', 'quantite');
        }
        $this->produits->restaurerStock($id, $quantite);
    }

    private function validerDonnees(array $data, ?int $idExclu = null): void
    {
        if (!Validator::estRempli($data['libelle'] ?? null)) {
            throw new ValidationException('Le libelle du produit est obligatoire.', 'libelle');
        }

        $libelle = trim((string) $data['libelle']);
        $libelleNormalise = mb_strtolower(str_replace(' ', '', $libelle));
        foreach ($this->produits->findAll() as $existant) {
            if ($idExclu !== null && $existant->id === $idExclu) {
                continue;
            }
            $existantNormalise = mb_strtolower(str_replace(' ', '', (string) $existant->libelle));
            if ($existantNormalise === $libelleNormalise) {
                throw new ValidationException("Un plat porte deja le libelle \"$libelle\".", 'libelle');
            }
        }

         foreach (['prix', 'quantite_stock', 'categorie_id', 'seuil_alerte', 'temps_preparation', 'calories'] as $champ) {
        if (isset($data[$champ]) && !Validator::estNumerique($data[$champ])) {
            throw new ValidationException("Le champ \"$champ\" doit etre un nombre.", $champ);
        }
    }
        if (($data['prix'] ?? 0) <= 0) {
            throw new ValidationException('Le prix doit etre superieur a 0.', 'prix');
        }
        if (($data['quantite_stock'] ?? -1) < 0) {
            throw new ValidationException('La quantite en stock ne peut pas etre negative.', 'quantite_stock');
        }
        if ($this->categories->findById((int) ($data['categorie_id'] ?? 0)) === null) {
            throw new CategorieInexistanteException('Categorie invalide.', 'categorie_id');
        }
    }

    public function consulterProduit(int $id): Produit
{
    return $this->produits->findById($id)
        ?? throw new ProduitInexistantException("Aucun produit trouve avec l'id $id");
}
}