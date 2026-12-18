<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;
use App\Disponibilite;
use App\Prix;
use App\Validation;

Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil
Flight::route('GET /', function () {
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => null,
        'type' => 'succes',
        'saisie' => [],
        'dateJour' => '2026-03-02',
    ]);
});

// Affiche la page d'accueil avec un message
function afficherAccueil(PDO $pdo, string $message, string $type, array $saisie, string $dateJour): void
{
    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => $saisie,
        'dateJour' => $dateJour,
    ]);
}

// T1 : enregistre une reservation
Flight::route('POST /reserver', function () {
    $pdo = Database::connexion();

    $donnees = Flight::request()->data->getData();
    $client = (string) ($donnees['client'] ?? '');
    $menu = (string) ($donnees['menu'] ?? '');
    $couverts = (string) ($donnees['couverts'] ?? '');
    $debut = (string) ($donnees['date_debut'] ?? '');
    $fin = (string) ($donnees['date_fin'] ?? '');
    $dateJour = (string) ($donnees['date_jour'] ?? '');

    // R1 : validation des saisies
    $erreur = Validation::controlerSaisies($pdo, $client, $menu, $couverts);

    // R2 : validation des dates
    if ($erreur === null) {
        $erreur = Validation::controlerDates($debut, $fin, $dateJour);
    }

    // R3 : delai de preparation
    if ($erreur === null) {
        $erreur = Disponibilite::verifierDelai($dateJour, $debut);
    }

    // R4 : disponibilite
    if ($erreur === null) {
        $erreur = Disponibilite::verifierDisponibilite($pdo, $debut, $fin, (int) $couverts);
    }

    if ($erreur !== null) {
        afficherAccueil($pdo, $erreur, 'erreur', $donnees, $dateJour);
        return;
    }

    // T5 : recupere le prix du menu
    $stmt = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
    $stmt->execute([':code' => $menu]);
    $prix = (int) $stmt->fetchColumn();

    // T5 : calcule le montant
    $montant = Prix::calculerMontant((int) $couverts, $prix, $dateJour, $debut, $fin);

    $stmt = $pdo->prepare(
        'INSERT INTO reservations
            (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation)
         VALUES
            (:client, :menu, :couverts, :debut, :fin, :montant, :statut, :date_reservation)'
    );

    $stmt->execute([
        ':client' => trim($client),
        ':menu' => $menu,
        ':couverts' => (int) $couverts,
        ':debut' => $debut,
        ':fin' => $fin,
        ':montant' => $montant,
        ':statut' => 'confirmee',
        ':date_reservation' => $dateJour,
    ]);

    $numero = $pdo->lastInsertId();

    afficherAccueil(
        $pdo,
        'Reservation numero ' . $numero . ' enregistree pour ' . trim($client)
        . '. Montant : ' . number_format($montant, 0, '', ' ') . ' Ar.',
        'succes',
        [],
        $dateJour
    );
});

// T6 - R8 : annulation avec remboursement
Flight::route('POST /annuler/@id', function ($id) {
    $pdo = Database::connexion();

    $donnees = Flight::request()->data->getData();
    $dateJour = (string) ($donnees['date_jour'] ?? '');

    // Verifie la date du jour
    $dateDebutJour = DateTime::createFromFormat('!Y-m-d', $dateJour);

    if (
        $dateDebutJour === false
        || $dateDebutJour->format('Y-m-d') !== $dateJour
    ) {
        afficherAccueil($pdo, 'R8 : date du jour invalide.', 'erreur', [], $dateJour);
        return;
    }

    // Recherche la reservation
    $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $reservation = $stmt->fetch();

    if ($reservation === false) {
        afficherAccueil($pdo, 'R8 : reservation inconnue.', 'erreur', [], $dateJour);
        return;
    }

    // Verifie le statut
    if ($reservation['statut'] === 'annulee') {
        afficherAccueil($pdo, 'R8 : reservation deja annulee.', 'erreur', [], $dateJour);
        return;
    }

    // Calcule le nombre de jours avant le debut
    $dateDebut = DateTime::createFromFormat('!Y-m-d', $reservation['date_debut']);

    if ($dateDebut === false) {
        afficherAccueil($pdo, 'R8 : date de reservation invalide.', 'erreur', [], $dateJour);
        return;
    }

    $ecart = (int) $dateDebutJour->diff($dateDebut)->format('%r%a');

    // Refuse une reservation deja commencee
    if ($ecart < 0) {
        afficherAccueil($pdo, 'R8 : reservation deja commencee.', 'erreur', [], $dateJour);
        return;
    }

    // Calcule le remboursement
    if ($ecart >= 7) {
        $pourcentage = 100;
    } elseif ($ecart >= 3) {
        $pourcentage = 50;
    } else {
        $pourcentage = 0;
    }

    $remboursement = intdiv((int) $reservation['montant'] * $pourcentage, 100);

    // Enregistre l'annulation
    $stmt = $pdo->prepare(
        "UPDATE reservations
         SET statut = 'annulee',
             date_annulation = :date_annulation,
             remboursement = :remboursement
         WHERE id = :id AND statut = 'confirmee'"
    );

    $stmt->execute([
        ':date_annulation' => $dateJour,
        ':remboursement' => $remboursement,
        ':id' => $id,
    ]);

    if ($stmt->rowCount() !== 1) {
        afficherAccueil($pdo, 'R8 : annulation impossible.', 'erreur', [], $dateJour);
        return;
    }

    afficherAccueil(
        $pdo,
        'Reservation annulee. Remboursement : '
        . number_format($remboursement, 0, '', ' ') . ' Ar.',
        'succes',
        [],
        $dateJour
    );
});
Flight::start();

