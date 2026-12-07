<?php

use App\Http\Controllers\Admin\Frota\RomaneioController;
use Illuminate\Support\Facades\Route;

Route::get('romaneios', [RomaneioController::class, 'index'])->name('romaneios.index');
Route::get('romaneios/criar', [RomaneioController::class, 'create'])->moduleAbility('create')->name('romaneios.create');
Route::post('romaneios', [RomaneioController::class, 'store'])->moduleAbility('create')->name('romaneios.store');
Route::get('romaneios/versoes/{versao}/pdf', [RomaneioController::class, 'pdf'])->moduleAbility('view')->name('romaneios.pdf');
Route::get('romaneios/{romaneio}', [RomaneioController::class, 'show'])->name('romaneios.show');
Route::get('romaneios/{romaneio}/editar', [RomaneioController::class, 'edit'])->moduleAbility('edit')->name('romaneios.edit');
Route::post('romaneios/{romaneio}/acoes/{acao}', [RomaneioController::class, 'action'])->whereIn('acao', ['salvar', 'submeter', 'revisar'])->moduleAbility('edit')->name('romaneios.action');
Route::post('romaneios/{romaneio}/cancelar', [RomaneioController::class, 'action'])->defaults('acao', 'cancelar')->moduleAbility('delete')->name('romaneios.cancel');
Route::get('romaneios-aprovacoes', [RomaneioController::class, 'index'])->name('romaneios-aprovacoes.index');
Route::get('romaneios-aprovacoes/versoes/{versao}/pdf', [RomaneioController::class, 'pdf'])->moduleAbility('view')->name('romaneios-aprovacoes.pdf');
Route::get('romaneios-aprovacoes/{romaneio}', [RomaneioController::class, 'show'])->name('romaneios-aprovacoes.show');
Route::post('romaneios-aprovacoes/{romaneio}/{acao}', [RomaneioController::class, 'action'])->whereIn('acao', ['aprovar', 'devolver'])->moduleAbility('edit')->name('romaneios-aprovacoes.action');
