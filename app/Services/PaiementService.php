<?php

declare(strict_types=1);

namespace App\Services;

use App\Interfaces\CommandeRepositoryInterface;
use App\Interfaces\PaiementRepositoryInterface;
use App\Models\Commande;
use App\Models\Paiement;
use Core\Database;
use Exceptions\CommandeInexistanteException;
use Exceptions\MontantPaiementInvalideException;
use Exceptions\ValidationException;

class PaiementService
{
    public const IMPAYEE = 'IMPAYEE';
    public const PARTIELLEMENT_PAYEE = 'PARTIELLEMENT_PAYEE';
    public const PAYEE = 'PAYEE';

    public function __construct(
        private PaiementRepositoryInterface $paiements,
        private CommandeRepositoryInterface $commandes,
    ) {}

    public function enregistrerPaiement(int $commandeId, mixed $montantBrut, string $moyen): Paiement
    {
        if (!Validator::estRempli((string) $montantBrut) || !Validator::estNumerique($montantBrut)) {
            throw new MontantPaiementInvalideException('Le montant est obligatoire et doit etre un nombre.', 'montant');
        }
        if (!in_array($moyen, [Paiement::WAVE, Paiement::ORANGE_MONEY, Paiement::ESPECES], true)) {
            throw new ValidationException('Moyen de paiement invalide.', 'moyen');
        }

        $montant = (float) $montantBrut;
        if ($montant <= 0) {
            throw new MontantPaiementInvalideException('Le montant doit etre positif.', 'montant');
        }

        return Database::transaction(fn () => $this->encaisser($commandeId, $montant, $moyen));
    }

    private function encaisser(int $commandeId, float $montant, string $moyen): Paiement
    {
        // Verrou : deux encaissements simultanes ne peuvent pas depasser le total.
        $this->commandes->verrouiller($commandeId);
        $commande = $this->commandes->findById($commandeId)
            ?? throw new CommandeInexistanteException("Aucune commande trouvee avec l'id $commandeId");

        if ($commande->statut === Commande::ANNULEE) {
            throw new ValidationException('Cette commande est annulee, elle ne peut plus etre encaissee.', 'montant');
        }

        $montantRestant = $commande->total - $this->paiements->sommePaiements($commandeId);
        if ($montant > $montantRestant) {
            throw new MontantPaiementInvalideException(sprintf('Le montant depasse le reste a payer (%.0f restant)', $montantRestant), 'montant');
        }

        return $this->paiements->create($commandeId, $montant, $moyen);
    }

    public function listerPaiementsCommande(int $commandeId): array
    {
        return $this->paiements->findByCommande($commandeId);
    }

    public function listerTousLesPaiements(): array
    {
        return $this->paiements->findAll();
    }

    public function montantRestant(int $commandeId): float
    {
        $commande = $this->commandes->findById($commandeId)
            ?? throw new CommandeInexistanteException("Aucune commande trouvee avec l'id $commandeId");
        return $commande->total - $this->paiements->sommePaiements($commandeId);
    }

    public function calculerStatutPaiement(int $commandeId): string
    {
        $commande = $this->commandes->findById($commandeId)
            ?? throw new CommandeInexistanteException("Aucune commande trouvee avec l'id $commandeId");
        $dejaPaye = $this->paiements->sommePaiements($commandeId);

        if ($dejaPaye <= 0) {
            return self::IMPAYEE;
        }
        return $dejaPaye < $commande->total ? self::PARTIELLEMENT_PAYEE : self::PAYEE;
    }
}