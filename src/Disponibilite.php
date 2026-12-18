<?php

declare(strict_types=1);

namespace App;

use DateTime;
use PDO;

final class Disponibilite
{
    public const cap_du_jour = 120;
    public const delaiMIn = 2;

    public static function verifierDelai(string $dateJour, string $dateDebut): ?string
    {
        $ecart = (int) (new DateTime($dateJour))->diff(new DateTime($dateDebut))->format('%r%a');

        if ($ecart < self::delaiMIn) {
            return 'R3 : le premier jour doit tomber au moins 2 jours apres la date du jour';
        }

        return null;
    }

    public static function couvertsReserves(PDO $pdo, string $jour): int
    {
        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(couverts), 0)
             FROM reservations
             WHERE statut = 'confirmee'
               AND date_debut <= :jour_a
               AND date_fin >= :jour_b"
        );
        $stmt->execute([':jour_a' => $jour, ':jour_b' => $jour]);

        return (int) $stmt->fetchColumn();
    }

    public static function verifierDisponibilite(PDO $pdo, string $dateDebut, string $dateFin, int $couverts): ?string
    {
        $jour = new DateTime($dateDebut);
        $fin = new DateTime($dateFin);

        while ($jour <= $fin) {
            $texte = $jour->format('Y-m-d');
            $deja = self::couvertsReserves($pdo, $texte);

            if ($deja + $couverts > self::cap_du_jour) {
                return "R4 : plus assez de places le $texte ($deja couverts déjà réservés, $couverts demandés, maximum "
                    . self::cap_du_jour . ').';
            }
            $jour->modify('+1 day');
        }
        return null;
    }
}