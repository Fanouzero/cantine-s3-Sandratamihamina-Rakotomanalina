<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;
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

// Réaffiche la page d'accueil avec un message (même contenu que la route GET /).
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

// T1 : enregistrement d'une réservation après contrôle des règles.
Flight::route('POST /reserver', function () {
    $pdo = Database::connexion();

    // Lecture du formulaire : texte vide si un champ est absent.
    $donnees = Flight::request()->data->getData();
    $client = (string) ($donnees['client'] ?? '');
    $menu = (string) ($donnees['menu'] ?? '');
    $couverts = (string) ($donnees['couverts'] ?? '');
    $debut = (string) ($donnees['date_debut'] ?? '');
    $fin = (string) ($donnees['date_fin'] ?? '');
    $dateJour = (string) ($donnees['date_jour'] ?? '');

    // Contrôles dans l'ordre : R1, puis R2. Le premier refus s'affiche seul.
    $erreur = Validation::controlerSaisies($pdo, $client, $menu, $couverts);
    if ($erreur === null) {
        $erreur = Validation::controlerDates($debut, $fin, $dateJour);
    }

    // R3 et R4 : à brancher ici quand T3 (B) sera poussé.

    // Un refus n'enregistre rien : on réaffiche la page avec la saisie.
    if ($erreur !== null) {
        afficherAccueil($pdo, $erreur, 'erreur', $donnees, $dateJour);
        return;
    }

    // Enregistrement (requête préparée). Montant à 0 jusqu'au niveau 2.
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
        ':montant' => 0,
        ':statut' => 'confirmee',
        ':date_reservation' => $dateJour,
    ]);

    $numero = $pdo->lastInsertId();
    afficherAccueil($pdo, 'Réservation n° ' . $numero . ' enregistrée pour ' . trim($client) . '.', 'succes', [], $dateJour);
});

Flight::start();
