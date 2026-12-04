<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport\Tests;

use Kintai\Bundles\SalaryReport\SalaryReportBundle;
use Kintai\Contract\Bundle;
use Kintai\Contract\Manifest;
use PHPUnit\Framework\TestCase as BaseTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Le bundle respecte le contrat : manifeste valide, rien de l'application importé, langues alignées, déclarations conformes. */
final class BundleTest extends BaseTestCase
{
    private const RACINE = __DIR__.'/..';

    private const PERMISSIONS = ['view', 'create', 'finalize', 'delete', 'export'];

    public function test_le_manifeste_est_valide_et_compatible(): void
    {
        $manifest = Manifest::fromFile(self::RACINE.'/bundle.json');

        $this->assertSame('salary-report', $manifest->slug);
        $this->assertSame('officiel', $manifest->confiance);
        $this->assertSame(1, $manifest->contrat);
        $this->assertSame(8, $manifest->contratRevision, 'le bundle utilise CalculCout (révision 5), DroitsMagasin (révision 6) et le champ par_devise de CalculCout (révision 8)');
        $this->assertSame(SalaryReportBundle::class, $manifest->classe);
        $this->assertNull($manifest->compatibleAvec('0.0.1'));
    }

    public function test_le_bundle_ne_depend_que_du_contrat_et_de_la_bibliotheque_illuminate(): void
    {
        $fichiers = [self::RACINE.'/routes.php', ...glob(self::RACINE.'/database/migrations/*.php') ?: [], ...glob(self::RACINE.'/resources/views/*.blade.php') ?: []];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::RACINE.'/src')) as $fichier) {
            if ($fichier->isFile() && $fichier->getExtension() === 'php') {
                $fichiers[] = $fichier->getPathname();
            }
        }

        foreach ($fichiers as $fichier) {
            $contenu = (string) file_get_contents($fichier);
            $this->assertDoesNotMatchRegularExpression('/^use App\\\\/m', $contenu, $fichier);
            $this->assertStringNotContainsString('App\\', str_replace('Kintai\\Bundles\\SalaryReport\\', '', $contenu), $fichier);
            $this->assertDoesNotMatchRegularExpression('/style\s*=|onclick\s*=/i', $contenu, $fichier);
        }
    }

    public function test_les_declarations_sont_conformes(): void
    {
        $bundle = new SalaryReportBundle;

        $this->assertSame(['salary_report' => self::PERMISSIONS], $bundle->permissions());

        $cles = array_map(fn (string $action): string => 'salary_report.'.$action, self::PERMISSIONS);
        $this->assertContains($bundle->navigation()[0]->permission, $cles);

        // Aucune autre déclaration : ni notification ni journal (aucun montant ne sort de la réponse), ni cron.
        $this->assertSame([], $bundle->typesNotification());
        $this->assertSame([], $bundle->tachesCron());
        $this->assertSame([], $bundle->fournisseursVentes());
        $this->assertSame([], $bundle->typesDeDemande());
        $this->assertSame([], $bundle->fournisseursAbsences());
        $this->assertSame([], $bundle->fournisseursPointages());
        $this->assertSame([], $bundle->sectionsProfil());
        $this->assertSame([], $bundle->fonctionsMagasin());
        $this->assertSame([], $bundle->widgets());
        $this->assertSame([], $bundle->ecouteurs());
        $this->assertSame([], $bundle->evenementsWebhook());
        $this->assertNull($bundle->routesApi());
        $this->assertInstanceOf(Bundle::class, $bundle);
    }

    public function test_les_scripts_en_ligne_des_vues_portent_un_nonce_et_l_impression_n_a_aucun_script(): void
    {
        $vues = glob(self::RACINE.'/resources/views/*.blade.php') ?: [];
        $this->assertCount(4, $vues);

        foreach ($vues as $vue) {
            $contenu = (string) file_get_contents($vue);
            preg_match_all('/<(script|style)[^>]*>/i', $contenu, $balises);

            foreach ($balises[0] as $balise) {
                $this->assertStringContainsString('nonce="{{ csp_nonce() }}"', $balise, basename($vue));
            }

            if (basename($vue) === 'impression.blade.php') {
                $this->assertStringNotContainsString('<script', $contenu);
                $this->assertStringContainsString('@page', $contenu);
            }
        }
    }

    public function test_les_trois_langues_ont_les_memes_cles_et_les_memes_parametres(): void
    {
        $fr = $this->langue('fr');

        foreach (['en', 'ja'] as $code) {
            $autre = $this->langue($code);
            $this->assertSame(array_keys($fr), array_keys($autre), "clés de {$code}");

            foreach ($fr as $cle => $texte) {
                preg_match_all('/:[a-z]+/', $texte, $attendus);
                preg_match_all('/:[a-z]+/', $autre[$cle], $obtenus);
                $this->assertEqualsCanonicalizing(array_unique($attendus[0]), array_unique($obtenus[0]), "paramètres de {$cle} en {$code}");
                $this->assertNotSame('', trim($autre[$cle]), "{$cle} vide en {$code}");
            }
        }
    }

    public function test_toute_cle_utilisee_existe(): void
    {
        $fr = $this->langue('fr');
        $sources = [...glob(self::RACINE.'/src/*.php') ?: [], ...glob(self::RACINE.'/src/Http/*.php') ?: [], ...glob(self::RACINE.'/resources/views/*.blade.php') ?: []];
        $permissions = array_map(fn (string $action): string => 'salary_report.'.$action, self::PERMISSIONS);

        foreach ($sources as $source) {
            preg_match_all("/'(salary_report\\.[a-z_]+|permissions\\.category\\.salary_report)'/", (string) file_get_contents($source), $trouvees);

            foreach ($trouvees[1] as $cle) {
                // Préfixe d'une clé composée (`salary_report.status_` + statut) : vérifiée plus bas ; les permissions ne sont pas des clés de langue.
                if (str_ends_with($cle, '_') || in_array($cle, $permissions, true)) {
                    continue;
                }

                $this->assertArrayHasKey($cle, $fr, "{$cle} utilisée dans ".basename($source));
            }
        }

        $this->assertArrayHasKey('permissions.category.salary_report', $fr);

        foreach (['draft', 'finalized'] as $statut) {
            $this->assertArrayHasKey('salary_report.status_'.$statut, $fr);
        }
    }

    /** @return array<string, string> */
    private function langue(string $code): array
    {
        /** @var array<string, string> $textes */
        $textes = json_decode((string) file_get_contents(self::RACINE."/lang/{$code}.json"), true, flags: JSON_THROW_ON_ERROR);

        return $textes;
    }
}
