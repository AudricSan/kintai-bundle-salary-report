<?php

declare(strict_types=1);

namespace Kintai\Bundles\SalaryReport\Tests;

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory as ValidationFactory;
use Kintai\Contract\Salaires\CalculCout;
use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Mini-conteneur Illuminate : traducteur (langues du bundle), répartiteur d'événements et base SQLite en mémoire avec
 * les migrations du bundle, plus les tables du noyau que le bundle lit (`users`, `stores`, `store_user`, `role_assignments`,
 * `role_permissions`), reproduites avec leurs colonnes utiles. L'intégration complète (activation par organisation,
 * propriétaire, noyau) est vérifiée par un test d'activation dans l'application.
 *
 * Acteurs usuels : 1 Alice, 2 Bob, 3 Carl, 4 Dora, 5 Eve ; magasins 1 et 2 (fuseau UTC par défaut).
 */
abstract class TestCase extends BaseTestCase
{
    protected Capsule $capsule;

    protected FauxCalculCout $calcul;

    protected function setUp(): void
    {
        parent::setUp();

        $conteneur = new Container;
        Container::setInstance($conteneur);

        $chargeur = new FileLoader(new Filesystem, dirname(__DIR__).'/lang');
        $chargeur->addJsonPath(dirname(__DIR__).'/lang');
        $conteneur->instance('translator', new Translator($chargeur, 'fr'));
        $conteneur->instance('validator', new ValidationFactory($conteneur->make('translator'), $conteneur));

        $this->capsule = new Capsule($conteneur);
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $this->capsule->setAsGlobal();
        $conteneur->instance('db', $this->capsule->getDatabaseManager());
        $conteneur->instance('db.transactions', new DatabaseTransactionsManager);
        $conteneur->instance('db.schema', $this->capsule->getConnection()->getSchemaBuilder());
        $conteneur->instance('events', new Dispatcher($conteneur));

        $this->calcul = new FauxCalculCout;
        $conteneur->instance(CalculCout::class, $this->calcul);

        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($conteneur);

        $this->tablesDuNoyau();

        foreach (glob(dirname(__DIR__).'/database/migrations/*.php') ?: [] as $migration) {
            (require $migration)->up();
        }
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);

        parent::tearDown();
    }

    protected function langue(string $code): void
    {
        Container::getInstance()->make('translator')->setLocale($code);
    }

    /** Colonnes du noyau (database/migrations/tenant) utiles au bundle. */
    private function tablesDuNoyau(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->boolean('actif')->default(true);
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('fuseau', 64);
            $table->softDeletes();
        });

        Schema::create('store_user', function (Blueprint $table) {
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');
            $table->boolean('actif')->default(true);
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');
            $table->dateTime('debut_utc');
            $table->dateTime('fin_utc');
            $table->date('date_locale');
            $table->unsignedSmallInteger('pause_minutes')->default(0);
            $table->unsignedInteger('duree_minutes');
            $table->softDeletes();
        });

        Schema::create('role_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('store_id')->nullable();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('cle');
        });

        DB::table('stores')->insert([['id' => 1, 'nom' => 'Magasin 1', 'fuseau' => 'UTC'], ['id' => 2, 'nom' => 'Magasin 2', 'fuseau' => 'UTC']]);

        foreach ([1 => 'Alice', 2 => 'Bob', 3 => 'Carl', 4 => 'Dora', 5 => 'Eve'] as $id => $nom) {
            DB::table('users')->insert(['id' => $id, 'nom' => $nom]);
        }
    }

    /**
     * Donne des permissions à l'utilisateur, sur un magasin (rôle limité) ou globalement (null).
     *
     * @param  string|list<string>  $cles
     */
    protected function donner(int $userId, string|array $cles, ?int $storeId): void
    {
        $roleId = (int) DB::table('role_assignments')->max('id') + 1;
        DB::table('role_assignments')->insert(['user_id' => $userId, 'role_id' => $roleId, 'store_id' => $storeId]);

        foreach ((array) $cles as $cle) {
            DB::table('role_permissions')->insert(['role_id' => $roleId, 'cle' => $cle]);
        }
    }

    protected function fuseau(int $storeId, string $fuseau): void
    {
        DB::table('stores')->where('id', $storeId)->update(['fuseau' => $fuseau]);
    }

    protected function membre(int $userId, int $storeId): void
    {
        DB::table('store_user')->insert(['store_id' => $storeId, 'user_id' => $userId]);
    }

    /**
     * Insère un shift (minutes nettes) pour un employé, un jour local.
     */
    protected function shift(int $storeId, int $userId, string $jour, int $minutes = 480): int
    {
        return (int) DB::table('shifts')->insertGetId([
            'store_id' => $storeId, 'user_id' => $userId, 'date_locale' => $jour, 'duree_minutes' => $minutes,
            'debut_utc' => $jour.' 09:00:00', 'fin_utc' => $jour.' 17:00:00',
        ]);
    }

    /**
     * Droits d'un gérant de paie : droits du bundle et `salaries.view` sur un magasin (null = global).
     *
     * @param  list<string>  $plus
     */
    protected function gerant(int $userId, ?int $storeId, array $plus = []): void
    {
        $this->donner($userId, ['salary_report.view', 'salary_report.create', 'salary_report.finalize', 'salary_report.delete', 'salary_report.export', 'salaries.view', ...$plus], $storeId);
    }
}
