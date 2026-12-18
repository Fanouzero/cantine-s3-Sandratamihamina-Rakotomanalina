<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class Validation
{
    private const nom_max = 40;
    private const couverts_min = 1;
    private const couverts_max = 50;
    private const duree_max = 5;

    public static function controlerSaisies(PDO $pdo, string $client, string $menu, string $couverts): ?string
    {
        $longueur = mb_strlen(trim($client), 'UTF-8');
        if ($longueur < 1 || $longueur > self::nom_max) {
            return 'R1 : le nom du client doit compter de 1 à ' . self::nom_max . ' caractères.';
        }

        if (
            preg_match('/^[0-9]+$/D', $couverts) !== 1
            || (int) $couverts < self::couverts_min
            || (int) $couverts > self::couverts_max
        ) {
            return 'R1 : le nombre de couverts par jour doit être un entier de '
                . self::couverts_min . ' à ' . self::couverts_max . '.';
        }

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM menus WHERE code = :code');
        $stmt->execute([':code' => $menu]);
        if ((int) $stmt->fetchColumn() === 0) {
            return 'R1 : le menu choisi n\'existe pas.';
        }

        return null;
    }

    public static function controlerDates(string $debut, string $fin, string $dateJour): ?string
    {
        $dateDebut = self::lireDate($debut);
        $dateFin = self::lireDate($fin);

        if ($dateDebut === null || $dateFin === null) {
            return 'R2 : les dates doivent être au format AAAA-MM-JJ et exister.';
        }

        if (self::lireDate($dateJour) === null) {
            return 'R2 : la date du jour doit être au format AAAA-MM-JJ et exister.';
        }

        if ($dateFin < $dateDebut) {
            return 'R2 : la date de fin ne peut pas être avant la date de début.';
        }

        $duree = (int) $dateDebut->diff($dateFin)->days + 1;
        if ($duree > self::duree_max) {
            return 'R2 : la réservation ne peut pas dépasser ' . self::duree_max
                . ' jours (' . $duree . ' jours demandés).';
        }

        return null;
    }

    public static function lireDate(string $texte): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $texte, new DateTimeZone('UTC'));

        if ($date === false || $date->format('Y-m-d') !== $texte) {
            return null;
        }

        return $date;
    }
}
