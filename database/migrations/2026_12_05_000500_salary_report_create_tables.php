<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables du bundle « rapports de salaire », dans la base de chaque organisation où il est activé :
 *  - salary_report_rapports : un rapport par magasin, mois et employé. `employee_id` vaut 0 pour le rapport du magasin
 *    (un null ne rendrait pas l'index unique fiable). Montants entiers, dans l'unité de la devise figée dans `currency`.
 *    `status` : draft (modifiable), finalized (figé). `sales_manual` : ventes saisies à la main (jamais écrasées).
 *  - salary_report_lignes : une ligne par employé (instantané : nom, minutes, montant) du rapport.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_report_rapports', function (Blueprint $table) {
            $table->id();
            // Pas de clés étrangères : les tables du noyau ne sont pas la propriété du bundle.
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('employee_id')->default(0);
            $table->string('employee_name')->nullable();
            $table->string('target_month', 7);
            $table->date('period_from');
            $table->date('period_to');
            $table->string('status', 10)->default('draft');
            $table->string('currency', 3)->default('JPY');
            $table->bigInteger('sales_amount')->default(0);
            $table->boolean('sales_manual')->default(false);
            $table->bigInteger('staff_cost')->default(0);
            $table->unsignedInteger('no_rate_count')->default(0);
            $table->unsignedInteger('man_minutes')->default(0);
            $table->unsignedInteger('active_employees')->default(0);
            $table->unsignedBigInteger('withholding_tax')->default(0);
            $table->unsignedBigInteger('residence_tax')->default(0);
            $table->unsignedBigInteger('other_deductions')->default(0);
            $table->string('person_in_charge', 100)->nullable();
            $table->text('remarks')->nullable();
            $table->dateTime('calculated_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('finalized_by')->nullable();
            $table->dateTime('finalized_at')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'target_month', 'employee_id']);
            $table->index(['store_id', 'status']);
        });

        Schema::create('salary_report_lignes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('report_id');
            $table->unsignedBigInteger('employee_id');
            $table->string('employee_name')->nullable();
            $table->unsignedInteger('minutes')->default(0);
            $table->bigInteger('amount')->default(0);

            $table->unique(['report_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_report_lignes');
        Schema::dropIfExists('salary_report_rapports');
    }
};
