<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Kintai\Bundles\SalaryReport\Http\RapportsController;

// Chargé dans le groupe du noyau : préfixe /extensions/salary-report, noms bundle.salary-report.*, middlewares web, auth et bundle.
// Le middleware ne dit que « droit détenu quelque part » : le droit par magasin (droit du bundle ET `salaries.view`) est
// revérifié par `Rapports` à chaque lecture (404 identique pour un rapport inconnu ou hors périmètre, 403 si l'action est interdite).
Route::get('/', [RapportsController::class, 'index'])->middleware('permission:salary_report.view')->name('index');
Route::get('/nouveau', [RapportsController::class, 'create'])->middleware('permission:salary_report.create')->name('create');
Route::post('/', [RapportsController::class, 'store'])->middleware('permission:salary_report.create')->name('store');
Route::get('/{rapport}', [RapportsController::class, 'show'])->middleware('permission:salary_report.view')->whereNumber('rapport')->name('show');
Route::get('/{rapport}/modifier', [RapportsController::class, 'edit'])->middleware('permission:salary_report.create')->whereNumber('rapport')->name('edit');
Route::post('/{rapport}/modifier', [RapportsController::class, 'update'])->middleware('permission:salary_report.create')->whereNumber('rapport')->name('update');
Route::post('/{rapport}/recalculer', [RapportsController::class, 'recalculer'])->middleware('permission:salary_report.create')->whereNumber('rapport')->name('recalculate');
Route::post('/{rapport}/finaliser', [RapportsController::class, 'finaliser'])->middleware('permission:salary_report.finalize')->whereNumber('rapport')->name('finalize');
Route::post('/{rapport}/supprimer', [RapportsController::class, 'supprimer'])->middleware('permission:salary_report.view')->whereNumber('rapport')->name('destroy');
Route::get('/{rapport}/imprimer', [RapportsController::class, 'imprimer'])->middleware('permission:salary_report.export')->whereNumber('rapport')->name('print');
