<?php

declare(strict_types=1);

namespace App\Services;

use App\Interfaces\CommandeRepositoryInterface;
use App\Interfaces\PaiementRepositoryInterface;
use App\Interfaces\ProduitRepositoryInterface;
use App\Models\Commande;
use Core\Database;
use Exceptions\CommandeInexistanteException;
use Exceptions\TransitionStatutInvalideException;
use Exceptions\ValidationException;

class CommandeService
{
    private const QUANTITE_MAX = 50;
    private const LIGNES_MAX = 50;

    public function __construct(
        private CommandeRepositoryInterface $commandes,
        private ProduitRepositoryInterface $produits,
        private NotificationService $notifications,
        private PaiementRepositoryInterface $paiements,
    ) {}

    public function passerCommande(int $clientId, array $panier): Commande
    {
        $commande = $this->commandes->create($clientId, $this->nettoyerPanier($panier));

        $this->notifications->notifierNouvelleCommande($commande->numCommande, $commande->id);

        foreach ($commande->lignes as $ligne) {
            $produit = $this->produits->findById($ligne->produitId);
            if ($produit !== null && ($produit->estEnRupture() || $produit->stockFaible())) {
                $this->notifications->notifierStockFaible($produit->libelle, $produit->id, $produit->estEnRupture());
            }
        }
        return $commande;
    }

    /**
     * Le panier vient du navigateur : rien n'y est fiable. Une quantite negative, par exemple,
     * donnerait un total negatif et gonflerait le stock.
     *
     * @return array<int, array{produit_id: int, quantite: int, instructions: ?string}>
     */
    private function nettoyerPanier(array $panier): array
    {
        if ($panier === []) {
            throw new ValidationException('Le panier est vide.');
        }
        if (count($panier) > self::LIGNES_MAX) {
            throw new ValidationException('Le panier contient trop de plats differents.');
        }

        $lignes = [];
        foreach ($panier as $item) {
            $produitId = is_array($item) ? filter_var($item['produit_id'] ?? null, FILTER_VALIDATE_INT) : false;
            $quantite = is_array($item) ? filter_var($item['quantite'] ?? null, FILTER_VALIDATE_INT) : false;
            if ($produitId === false || $quantite === false) {
                throw new ValidationException('Le panier est invalide, videz-le puis recommencez.');
            }
            if ($quantite < 1 || $quantite > self::QUANTITE_MAX) {
                throw new ValidationException('La quantite de chaque plat doit etre comprise entre 1 et ' . self::QUANTITE_MAX . '.');
            }

            $instructions = is_string($item['instructions'] ?? null) ? trim($item['instructions']) : '';
            $lignes[] = [
                'produit_id'   => $produitId,
                'quantite'     => $quantite,
                'instructions' => $instructions === '' ? null : mb_substr($instructions, 0, 300),
            ];
        }

        // Toujours le meme ordre : deux commandes simultanees ne se bloquent pas entre elles.
        usort($lignes, fn ($a, $b) => $a['produit_id'] <=> $b['produit_id']);
        return $lignes;
    }

    public function consulterCommande(int $id): Commande
    {
        return $this->commandes->findById($id)
            ?? throw new CommandeInexistanteException("Aucune commande trouvee avec l'id $id");
    }

    /** Un client ne voit que ses propres commandes ; pour les autres, elles "n'existent pas". */
    public function consulterCommandePour(array $user, int $id): Commande
    {
        $commande = $this->consulterCommande($id);
        if (($user['role'] ?? '') === 'CLIENT' && $commande->clientId !== (int) $user['id']) {
            throw new CommandeInexistanteException("Aucune commande trouvee avec l'id $id");
        }
        return $commande;
    }

    public function listerMesCommandes(int $clientId): array
    {
        return $this->commandes->findByClient($clientId);
    }

    public function listerCommandes(): array
    {
        return $this->commandes->findAll();
    }

    public function listerParStatut(string $statut): array
    {
        return $this->commandes->findByStatut($statut);
    }

    public function rechercherParNumero(string $motCle): array
    {
        return $this->commandes->findByNumero($motCle);
    }

    public function changerStatut(int $id, string $nouveauStatut): void
    {
        $commande = Database::transaction(fn () => $this->appliquerStatut($id, $nouveauStatut));

        if ($nouveauStatut === Commande::PRETE) {
            $this->notifications->notifierCommandePrete($commande->numCommande, $commande->id, $commande->clientId);
        }
    }

    private function appliquerStatut(int $id, string $nouveauStatut): Commande
    {
        // Verrou : sans lui, deux annulations simultanees rendraient le stock deux fois.
        $this->commandes->verrouiller($id);
        $commande = $this->consulterCommande($id);

        if (!$commande->peutTransitionnerVers($nouveauStatut)) {
            throw new TransitionStatutInvalideException(
                "Transition invalide : {$commande->statut} -> $nouveauStatut"
            );
        }

        if ($nouveauStatut === Commande::ANNULEE) {
            foreach ($commande->lignes as $ligne) {
                $this->produits->restaurerStock($ligne->produitId, $ligne->quantite);
            }
        }

        if ($nouveauStatut === Commande::RETIREE) {
            $reste = $commande->total - $this->paiements->sommePaiements($id);
            if ($reste > 0) {
                throw new ValidationException(sprintf('Impossible de marquer la commande retiree : paiement incomplet (%.0f FCFA restants).', $reste));
            }
        }

        $this->commandes->updateStatut($id, $nouveauStatut);
        return $commande;
    }

    /** Le client peut annuler sa commande tant que la cuisine n'a pas commence et que rien n'est paye. */
    public function annulerCommandePour(array $user, int $id): void
    {
        $commande = $this->consulterCommandePour($user, $id);
        if (($user['role'] ?? '') === 'CLIENT'
            && ($commande->statut !== Commande::EN_ATTENTE || $this->paiements->sommePaiements($id) > 0)) {
            throw new ValidationException('Cette commande ne peut plus etre annulee en ligne. Appelez le restaurant.');
        }
        $this->annulerCommande($id);
    }

    public function annulerCommande(int $id): void
    {
        $this->changerStatut($id, Commande::ANNULEE);
    }
}