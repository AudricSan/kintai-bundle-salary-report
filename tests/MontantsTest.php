<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport\Tests;

use Kintai\Bundles\SalaryReport\Montants;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Montants entiers lus sans flottant ; conversion unique des centimes. */
final class MontantsTest extends TestCase
{
    /** @return array<string, array{string, ?int}> */
    public static function saisies(): array
    {
        return [
            'vide' => ['', 0], 'zéro' => ['0', 0], 'simple' => ['1234', 1234], 'espaces' => ['1 234 567', 1234567], 'insécable' => ["1\u{00A0}234", 1234],
            'décimale' => ['12,5', null], 'point' => ['1.5', null], 'négatif' => ['-5', null], 'texte' => ['abc', null], 'trop long' => ['9999999999999', null],
            'douze chiffres' => ['999999999999', 999999999999],
        ];
    }

    #[DataProvider('saisies')]
    public function test_saisie(string $saisie, ?int $attendu): void
    {
        $this->assertSame($attendu, Montants::entier($saisie));
    }

    public function test_conversion_des_centimes_demi_vers_le_haut(): void
    {
        $this->assertSame(0, Montants::depuisCentimes(49));
        $this->assertSame(1, Montants::depuisCentimes(50));
        $this->assertSame(2235, Montants::depuisCentimes(223506));
    }

    public function test_affichage(): void
    {
        $this->assertSame('1 234 567', Montants::affichage(1234567));
        $this->assertSame('12h05', Montants::heures(725));
    }
}
