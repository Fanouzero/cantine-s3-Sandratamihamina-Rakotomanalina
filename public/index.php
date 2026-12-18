<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;
use App\Disponibilite;
use App\Prix;          // T5 : classe du calcul du montant (src/Prix.php)
use App\Validation;

Flight::set('flight.views.path', __DIR__ . '/../views');

// Page d'accueil : formulaire de réservation et liste des réservations.
Flight::route('GET /', function () {
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => null,        // texte affiché en haut de page
        'type' => 'succes',       // 'succes' ou 'erreur'
        'saisie' => [],           // valeurs à remettre dans le formulaire
        'dateJour' => '2026-03-02',
    ]);
});

// Vos routes sont à ajouter ici, avant Flight::start() (voir ENONCE.md).

// Affiche de nouveau la page d'accueil avec un message, comme la route GET /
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

// Enregistre une reservation si toutes les regles sont respectees
Flight::route('POST /reserver', function () {
    $pdo = Database::connexion();

    // Lit les champs du formulaire, texte vide si un champ est absent
    $donnees = Flight::request()->data->getData();
    $client = (string) ($donnees['client'] ?? '');
    $menu = (string) ($donnees['menu'] ?? '');
    $couverts = (string) ($donnees['couverts'] ?? '');
    $debut = (string) ($donnees['date_debut'] ?? '');
    $fin = (string) ($donnees['date_fin'] ?? '');
    $dateJour = (string) ($donnees['date_jour'] ?? '');

    // R1 : nom, couverts et menu
    $erreur = Validation::controlerSaisies($pdo, $client, $menu, $couverts);

    // R2 : dates, la suite n'est controlee que si la regle precedente est respectee
    if ($erreur === null) {
        $erreur = Validation::controlerDates($debut, $fin, $dateJour);
    }

    // R3 : delai de preparation, fonction ecrite par B
    if ($erreur === null) {
        $erreur = Disponibilite::verifierDelai($dateJour, $debut);
    }

    // R4 : disponibilite, fonction ecrite par B
    if ($erreur === null) {
        $erreur = Disponibilite::verifierDisponibilite($pdo, $debut, $fin, (int) $couverts);
    }

    // En cas de refus, affiche le message et la saisie sans rien enregistrer
    if ($erreur !== null) {
        afficherAccueil($pdo, $erreur, 'erreur', $donnees, $dateJour);
        return;
    }

    $stmt = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
    $stmt->execute([':code' => $menu]);
    $prix = (int) $stmt->fetchColumn();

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
    afficherAccueil($pdo, 'Reservation numero ' . $numero . ' enregistree pour ' . trim($client)
        . '. Montant : ' . number_format($montant, 0, '', ' ') . ' Ar.', 'succes', [], $dateJour);
});

Flight::start();