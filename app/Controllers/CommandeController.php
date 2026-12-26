<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\CommandeService;
use App\Services\PdfService;
use Core\View;
use Exceptions\AppException;

class CommandeController extends Controller
{
    private const STATUTS = ['EN_ATTENTE', 'EN_PREPARATION', 'PRETE', 'RETIREE', 'ANNULEE'];

    public function __construct(
        private CommandeService $commandeService,
        private \App\Interfaces\FactureRepositoryInterface $factures,
        private \App\Interfaces\PaiementRepositoryInterface $paiements,
        private \App\Interfaces\AvisRepositoryInterface $avis,
        private \App\Services\PaiementService $paiementService,
        private \App\Interfaces\RecuRepositoryInterface $recus,
        private PdfService $pdf,
    ) {}

    // Client : passe une commande a partir du panier (JSON envoye par le JS)
    public function store(): never
    {
        $panier = $this->input()['lignes'] ?? [];

        try {
            $commande = $this->commandeService->passerCommande(
                (int) $_SESSION['user']['id'],
                is_array($panier) ? $panier : []
            );
        } catch (AppException $e) {
            // Le JS garde le panier et affiche le message : rien n'est perdu.
            if (attendJson()) {
                repondreJson(['erreur' => $e->getMessage()], 422);
            }
            flash('error', $e->getMessage());
            View::redirect('/catalogue');
        }

        flash('success', "Commande {$commande->numCommande} enregistree.");
        if (attendJson()) {
            repondreJson(['redirection' => View::baseUrl() . '/mes-commandes'], 201);
        }
        View::redirect('/mes-commandes');
    }

    // Client : historique de ses commandes
    public function mesCommandes(): string
    {
        $clientId = (int) $_SESSION['user']['id'];
        $commandes = $this->commandeService->listerMesCommandes($clientId);
        $paiementsParCommande = [];
        $avisParCommande = [];
        $mesAvis = [];
        foreach ($commandes as $commande) {
            $paiementsParCommande[$commande->id] = $this->paiements->findByCommande($commande->id);
            $avis = $this->avis->findByCommande($commande->id);
            $avisParCommande[$commande->id] = $avis;
            if ($avis !== null) {
                $mesAvis[] = ['avis' => $avis, 'numCommande' => $commande->numCommande, 'commande' => $commande];
            }
        }

        // Le filtre s'applique a toutes les commandes, avant la pagination.
        $statut = (string) $this->value('statut', '');
        $recherche = mb_strtolower(trim((string) $this->value('recherche', '')));
        $filtrees = array_values(array_filter($commandes, fn ($c) =>
            (!in_array($statut, self::STATUTS, true) || $c->statut === $statut)
            && ($recherche === ''
                || str_contains(mb_strtolower($c->numCommande), $recherche)
                || str_contains(date('d/m/Y', strtotime($c->dateCommande)), $recherche))
        ));

        $paginationCommandes = paginer($filtrees, (int) $this->value('page_commandes', 1), 6);
        $paginationAvis = paginer($mesAvis, (int) $this->value('page_avis', 1), 6);

        $commandesAvecPaiements = array_values(array_filter($commandes, fn($c) => ($paiementsParCommande[$c->id] ?? []) !== []));
        $paginationFactures = paginer($commandesAvecPaiements, (int) $this->value('page_factures', 1), 8);

        return View::render('commandes/mes-commandes', [
            'title' => 'Mes commandes',
            'commandes' => $paginationCommandes['items'],
            'pageCommandes' => $paginationCommandes['page'],
            'totalPagesCommandes' => $paginationCommandes['totalPages'],
            'totalCommandes' => count($commandes),
            'paiementsParCommande' => $paiementsParCommande,
            'avisParCommande' => $avisParCommande,
            'mesAvis' => $paginationAvis['items'],
            'pageAvis' => $paginationAvis['page'],
            'totalPagesAvis' => $paginationAvis['totalPages'],
            'totalAvis' => $paginationAvis['total'],
            'commandesFactures' => $paginationFactures['items'],
            'pageFactures' => $paginationFactures['page'],
            'totalPagesFactures' => $paginationFactures['totalPages'],
            'onglet' => $this->value('onglet', 'commandes'),
            'vue' => $this->value('vue', 'cartes') === 'tableau' ? 'tableau' : 'cartes',
        ], 'layouts/public');
    }

    public function show(int $id): string
    {
        try {
            $commande = $this->commandeService->consulterCommandePour($_SESSION['user'], $id);
            return View::render('commandes/show', ['title' => $commande->numCommande, 'commande' => $commande], 'layouts/public');
        } catch (AppException $e) {
            http_response_code(404);
            return View::render('errors/404', ['title' => 'Commande introuvable'], null);
        }
    }

    // GERANT/ADMIN : toutes les commandes
    public function index(): string
    {
        $statutFiltre = $this->value('statut');
        $terme = trim((string) $this->value('q', ''));
        $paiementFiltre = (string) $this->value('paiement', '');

        if ($terme !== '') {
            $toutes = $this->commandeService->rechercherParNumero($terme);
            if ($statutFiltre) {
                $toutes = array_values(array_filter($toutes, fn ($c) => $c->statut === $statutFiltre));
            }
        } else {
            $toutes = $statutFiltre ? $this->commandeService->listerParStatut((string) $statutFiltre) : $this->commandeService->listerCommandes();
        }

        $paiementsParCommande = [];
        $statutPaiementParCommande = [];
        $resteParCommande = [];
        $recusParPaiement = [];
        foreach ($toutes as $commande) {
            $paiementsParCommande[$commande->id] = $this->paiements->findByCommande($commande->id);
            $resteParCommande[$commande->id] = $this->paiementService->montantRestant($commande->id);
            $statutPaiementParCommande[$commande->id] = $this->paiementService->calculerStatutPaiement($commande->id);
            foreach ($paiementsParCommande[$commande->id] as $paiement) {
                $recusParPaiement[$paiement->id] = $this->recus->findByPaiement($paiement->id);
            }
        }

        if ($paiementFiltre !== '') {
            $toutes = array_values(array_filter($toutes, fn ($c) => ($statutPaiementParCommande[$c->id] ?? null) === $paiementFiltre));
        }

        $pagination = paginer($toutes, (int) $this->value('page', 1));

        return View::render('commandes/gestion', [
            'title' => 'Gestion des Commandes Clients',
            'commandes' => $pagination['items'],
            'statutFiltre' => $statutFiltre,
            'terme' => $terme,
            'paiementFiltre' => $paiementFiltre,
            'page' => $pagination['page'],
            'totalPages' => $pagination['totalPages'],
            'vue' => $this->value('vue', 'cartes'),
            'paiementsParCommande' => $paiementsParCommande,
            'statutPaiementParCommande' => $statutPaiementParCommande,
            'resteParCommande' => $resteParCommande,
            'recusParPaiement' => $recusParPaiement,
        ], 'layouts/dashboard');
    }

    public function changerStatut(int $id): never
    {
        try {
            $this->commandeService->changerStatut($id, (string) $this->value('statut', ''));
            flash('success', 'Statut mis a jour.');
        } catch (AppException $e) {
            flash('error', $e->getMessage());
        }
        View::redirect('/commandes');
    }

    public function annuler(int $id): never
    {
        try {
            $this->commandeService->annulerCommandePour($_SESSION['user'], $id);
            flash('success', 'Commande annulee, stock restaure.');
        } catch (AppException $e) {
            flash('error', $e->getMessage());
        }
        View::redirect(hasRole('CLIENT') ? '/mes-commandes' : '/commandes');
    }

    public function facture(int $id): string
{
    $commande = $this->commandeService->consulterCommandePour($_SESSION['user'], $id);
    $facture = $this->factures->findByCommande($id);

    return View::render('commandes/facture', [
        'title'    => $facture?->numero ?? 'Facture',
        'commande' => $commande,
        'facture'  => $facture,
    ], 'layouts/public');
}

    public function facturePdf(int $id): never
    {
        try {
            $commande = $this->commandeService->consulterCommandePour($_SESSION['user'], $id);
        } catch (AppException $e) {
            http_response_code(404);
            echo View::render('errors/404', ['title' => 'Facture introuvable'], null);
            exit;
        }

        $facture = $this->factures->findByCommande($id);

        $this->pdf->generate('commandes/facture-pdf', [
            'commande' => $commande,
            'facture'  => $facture,
        ], "facture-{$facture?->numero}.pdf");
    }
}