<?php

declare(strict_types=1);

namespace App;

use DateTime;

final class Prix
{
    public static function calculerMontant(
        int $couverts,
        int $prixCouvert,
        string $dateJour,
        string $dateDebut,
        string $dateFin
    ): int {
        $nbJours = (int) (new DateTime($dateDebut))->diff(new DateTime($dateFin))->format('%a') + 1;
        $repas = $couverts * $nbJours;

        $ecart = (int) (new DateTime($dateJour))->diff(new DateTime($dateDebut))->format('%r%a');

        $base = $repas * $prixCouvert;
        $montant = $base;
        if ($ecart >= 2 && $ecart <= 4) {
            $montant += intdiv($base * 10, 100);
        }

        if ($repas >= 100) {
            $montant -= intdiv($montant * 10, 100);
        }

        return intdiv($montant + 99, 100) * 100;
    }
}