<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\CategorieService;
use App\Services\ProduitService;
use Core\View;
use Exceptions\AppException;

class ProduitController extends Controller
{
    public function __construct(
        private ProduitService $produitService,
    private CategorieService $categorieService,
        private \App\Services\UploadService $uploads,

    ) {}

    // Prive : GERANT/ADMIN uniquement (route /produits protegee par le role)
    public function index(): string
    {
        $terme = trim((string) $this->value('q', ''));
        $categorie = $this->value('categorie');
        $categorieId = ($categorie !== null && $categorie !== '') ? (int) $categorie : null;

        if ($terme !== '') {
            $produits = $this->produitService->rechercherProduit($terme);
        } elseif ($categorieId !== null) {
            $produits = $this->produitService->listerParCategorie($categorieId);
        } else {
            $produits = $this->produitService->listerProduits();
        }

        if ($categorieId !== null && $terme !== '') {
            $produits = array_values(array_filter($produits, fn ($p) => $p->categorieId === $categorieId));
        }

        $pagination = paginer($produits, (int) $this->value('page', 1));
        return View::render('produits/gestion', [
            'title' => 'Gestion des Plats & Menus',
            'produits' => $pagination['items'],
            'categoriesProduits' => $this->categorieService->listerCategories(),
            'categorieId' => $categorieId,
            'page' => $pagination['page'],
            'totalPages' => $pagination['totalPages'],
            'vue' => $this->value('vue', 'tableau'),
        ], 'layouts/dashboard');
    }

    // Public : toujours la vue catalogue, quel que soit le role connecte
    public function indexPublic(): string
    {
        return $this->renderCataloguePublic();
    }

    private function renderCataloguePublic(): string
    {
        $terme = trim((string) $this->value('q', ''));
        $categorieId = $this->value('categorie');
        $categorieId = ($categorieId !== null && $categorieId !== '') ? (int) $categorieId : null;
        $produits = $terme !== '' ? $this->produitService->rechercherProduit($terme)
            : ($categorieId !== null ? $this->produitService->listerParCategorie($categorieId) : $this->produitService->listerProduits());

        $dispo = $this->value('dispo') === 'disponibles' ? 'disponibles' : 'tous';
        if ($dispo === 'disponibles') {
            $produits = array_values(array_filter($produits, fn ($p) => $p->disponible()));
        }

        return View::render('produits/index', [
            'title' => 'Notre carte & menus', 'produits' => $produits,
            'categories' => $this->categorieService->listerCategories(), 'categorieId' => $categorieId, 'terme' => $terme, 'dispo' => $dispo,
        ], 'layouts/public');
    }


    public function show(int $id): string
{
    try {
        $produit = $this->produitService->consulterProduit($id);
           $suggestions = array_filter(
            $this->produitService->listerProduitsDisponibles(),
            fn ($p) => $p->id !== $produit->id
        );
        return View::render('produits/show', [
            'title'       => $produit->libelle,
            'produit'     => $produit,
            'suggestions' => array_slice($suggestions, 0, 4),
        ], 'layouts/public');
    } catch (AppException $e) {
        http_response_code(404);
        return View::render('errors/404', ['title' => 'Produit introuvable'], null);
    }
    }


    // Prive : GERANT/ADMIN uniquement
    public function store(): never
    {
        $anciennes = [
            'libelle'           => (string) $this->value('libelle', ''),
            'description'       => (string) $this->value('description', ''),
            'prix'              => (string) $this->value('prix', ''),
            'quantite_stock'    => (string) $this->value('quantite_stock', ''),
            'categorie_id'      => (string) $this->value('categorie_id', ''),
            'seuil_alerte'      => (string) $this->value('seuil_alerte', '5'),
            'temps_preparation' => (string) $this->value('temps_preparation', ''),
            'calories'          => (string) $this->value('calories', ''),
        ];
        try {
            $imageUrl = null;
            $fichier = $_FILES['image_file'] ?? [];
            if (($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $imageUrl = $this->uploads->upload($fichier);
            } else {
                $imageUrl = $this->lienImage('image_url');
            }

            $this->produitService->ajouterProduit([
                'libelle'           => $anciennes['libelle'],
                'description'       => $anciennes['description'],
                'prix'              => $this->valeurNumerique('prix', 0),
                'quantite_stock'    => (int) $this->valeurNumerique('quantite_stock', 0),
                'categorie_id'      => (int) $this->valeurNumerique('categorie_id', 0),
                'seuil_alerte'      => (int) $this->valeurNumerique('seuil_alerte', 5),
                'temps_preparation' => (int) $this->valeurNumerique('temps_preparation', 0),
                'calories'          => (int) $this->valeurNumerique('calories', 0),
                'image'             => $imageUrl,
            ]);
            flash('success', 'Produit ajoute avec succes.');
        } catch (AppException $e) {
            $this->redirigerErreurFormulaire($e, $anciennes, '/produits/creer');
        }
        
        View::redirect('/produits');
    }
    public function create(): string
{
    return View::render('produits/form', ['title' => 'Nouveau plat', 'produit' => null, 'categories' => $this->categorieService->listerCategories()], 'layouts/dashboard');
}

    public function modifier(int $id): string
    {
        try {
            $produit = $this->produitService->consulterProduit($id);
            return View::render('produits/form', [
                'title' => 'Modifier un plat',
                'produit' => $produit,
                'categories' => $this->categorieService->listerCategories(),
            ], 'layouts/dashboard');
        } catch (AppException $e) {
            http_response_code(404);
            return View::render('errors/404', ['title' => 'Produit introuvable'], null);
        }
    }

        public function update(int $id): never
    {
        $anciennes = [
            'libelle'           => (string) $this->value('libelle', ''),
            'description'       => (string) $this->value('description', ''),
            'prix'              => (string) $this->value('prix', ''),
            'quantite_stock'    => (string) $this->value('quantite_stock', ''),
            'categorie_id'      => (string) $this->value('categorie_id', ''),
            'seuil_alerte'      => (string) $this->value('seuil_alerte', '5'),
            'temps_preparation' => (string) $this->value('temps_preparation', ''),
            'calories'          => (string) $this->value('calories', ''),
        ];
        try {
            $imageUrl = null;
            $fichier = $_FILES['image_file'] ?? [];
            if (($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $imageUrl = $this->uploads->upload($fichier);
            } else {
                $imageUrl = $this->lienImage('image_url');
            }

            $data = [
                'libelle'           => $anciennes['libelle'],
                'description'       => $anciennes['description'],
                'prix'              => $this->valeurNumerique('prix', 0),
                'quantite_stock'    => (int) $this->valeurNumerique('quantite_stock', 0),
                'categorie_id'      => (int) $this->valeurNumerique('categorie_id', 0),
                'seuil_alerte'      => (int) $this->valeurNumerique('seuil_alerte', 5),
                'temps_preparation' => (int) $this->valeurNumerique('temps_preparation', 0),
                'calories'          => (int) $this->valeurNumerique('calories', 0),
            ];
            if ($imageUrl !== null) {
                $data['image'] = $imageUrl; // remplace seulement si une image a ete fournie
            }
            $this->produitService->modifierProduit($id, $data);
            flash('success', 'Produit modifie avec succes.');
        } catch (AppException $e) {
            $this->redirigerErreurFormulaire($e, $anciennes, "/produits/$id/modifier");
        }
        View::redirect('/produits');
    }
    
    public function delete(int $id): never
    {
        try {
            $this->produitService->supprimerProduit($id);
            flash('success', 'Produit supprime.');
        } catch (AppException $e) {
            flash('error', $e->getMessage());
        }
        View::redirect('/produits');
    }

    public function corbeille(): string
    {
        $pagination = paginer($this->produitService->listerProduitsSupprimes(), (int) $this->value('page', 1));
        return View::render('produits/corbeille', [
            'title' => 'Corbeille des plats',
            'produits' => $pagination['items'],
            'page' => $pagination['page'],
            'totalPages' => $pagination['totalPages'],
        ], 'layouts/dashboard');
    }

    public function restaurer(int $id): never
    {
        try {
            $this->produitService->restaurerProduit($id);
            flash('success', 'Produit restaure.');
        } catch (AppException $e) {
            flash('error', $e->getMessage());
        }
        View::redirect('/produits/corbeille');
    }

    public function supprimerDefinitivement(int $id): never
    {
        try {
            $this->produitService->supprimerProduitDefinitivement($id);
            flash('success', 'Produit supprime definitivement.');
        } catch (AppException $e) {
            flash('error', $e->getMessage());
        }
        View::redirect('/produits/corbeille');
    }
}