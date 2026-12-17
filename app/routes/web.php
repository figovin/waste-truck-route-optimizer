<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepotController;
use App\Http\Controllers\EndPointController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RouteController;
use App\Http\Controllers\RunController;
use App\Http\Controllers\TpsController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');
Route::redirect('data', 'depots')->name('data');

Route::get('depots/import', [DepotController::class, 'importForm'])->name('depots.import');
Route::post('depots/import', [DepotController::class, 'import']);
Route::post('depots/{depot}/attach', [DepotController::class, 'attach'])->name('depots.attach');
Route::patch('depots/{depot}/vehicles/{vehicle}', [DepotController::class, 'detach'])->name('depots.detach');
Route::resource('depots', DepotController::class);

Route::get('vehicles/import', [VehicleController::class, 'importForm'])->name('vehicles.import');
Route::post('vehicles/import', [VehicleController::class, 'import']);
Route::post('vehicles/seed-dlh', [VehicleController::class, 'seedDlh'])->name('vehicles.seed');
Route::resource('vehicles', VehicleController::class);

Route::get('tps/import', [TpsController::class, 'importForm'])->name('tps.import');
Route::post('tps/import', [TpsController::class, 'import']);
Route::resource('tps', TpsController::class)->parameters(['tps' => 'tps']);

Route::resource('endpoints', EndPointController::class)->parameters(['endpoints' => 'endpoint'])->except(['show']);

Route::post('profiles/{profile}/duplicate', [ProfileController::class, 'duplicate'])->name('profiles.duplicate');
Route::post('profiles/{profile}/overrides', [ProfileController::class, 'addOverride'])->name('profiles.overrides.store');
Route::delete('profiles/{profile}/overrides', [ProfileController::class, 'clearOverrides'])->name('profiles.overrides.clear');
Route::delete('profiles/{profile}/overrides/{override}', [ProfileController::class, 'deleteOverride'])->name('profiles.overrides.destroy');
Route::resource('profiles', ProfileController::class)->except(['edit', 'create']);

Route::get('runs/create', [RunController::class, 'create'])->name('runs.create');
Route::get('runs/batch/{batch}', [RunController::class, 'batch'])->name('runs.batch');
Route::get('runs/batch/{batch}/map', [RunController::class, 'batchMap'])->name('runs.batch.map');
Route::get('runs/{run}/map', [RunController::class, 'map'])->name('runs.map');
Route::get('runs/{run}/map-data', [RunController::class, 'mapData'])->name('runs.map-data');
Route::post('runs/{run}/cancel', [RunController::class, 'cancel'])->name('runs.cancel');
Route::get('runs/{run}/status', [RunController::class, 'status'])->name('runs.status');
Route::get('runs/{run}/routes/{route}/geometry', [RunController::class, 'geometry'])->name('runs.geometry');
Route::resource('runs', RunController::class)->only(['index', 'store', 'show', 'destroy']);

Route::get('routes', [RouteController::class, 'index'])->name('routes.index');
