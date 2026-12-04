<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport;

/**
 * Montants entiers dans l'unité de la devise (le yen n'a pas de décimale), saisis en texte (« 1 234 567 ») : jamais de
 * flottant, jamais négatif, 12 chiffres au plus.
 */
final class Montants
{
    /** @return int|null le montant, ou null si la saisie n'en est pas un (vide = zéro) */
    public static function entier(string $saisie): ?int
    {
        $net = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $saisie);

        if ($net === null || ! preg_match('/^\d{0,12}$/', $net)) {
            return null;
        }

        return $net === '' ? 0 : (int) $net;
    }

    /** Conversion unique des centimes (ventes du daily-report) en unité de la devise, demi vers le haut. */
    public static function depuisCentimes(int $centimes): int
    {
        return intdiv($centimes + 50, 100);
    }

    /** Affichage lisible (séparateur de milliers), sans devise. */
    public static function affichage(int $montant): string
    {
        return number_format($montant, 0, ',', ' ');
    }

    /** Heures et minutes (« 12h30 »). */
    public static function heures(int $minutes): string
    {
        return intdiv($minutes, 60).'h'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
