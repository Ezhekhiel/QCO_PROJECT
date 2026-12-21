<?php

use App\Http\Controllers\CellInfoController;
use App\Http\Controllers\FactoryController;
use App\Http\Controllers\PlanMasterController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QcoController;
use App\Http\Controllers\qcoDashboardController;
use App\Http\Controllers\QcoListController;
use App\Http\Controllers\WhatsappController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->middleware(['auth', 'verified'])->name('main');

Route::post('/factory/switch', [FactoryController::class, 'switch'])->name('factory.switch');

Route::get('/QCO', [qcoDashboardController::class, 'index']);
Route::post('/QCO/dataModal', [qcoDashboardController::class, 'dataModal'])->name('qco.dataModal');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo.update');
    Route::delete('/profile/photo', [ProfileController::class, 'destroyPhoto'])->name('profile.photo.destroy');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/cell-info', [CellInfoController::class, 'index'])->name('cell-info.index');
    Route::get('/cell-info/main', [CellInfoController::class, 'main'])->name('cell-info.main');
    Route::post('/cell-info', [CellInfoController::class, 'store'])->name('cell-info.store');
    Route::get('/cell-info/{id}/edit', [CellInfoController::class, 'edit'])->name('cell-info.edit');
    Route::post('/cell-info/{id}', [CellInfoController::class, 'update'])->name('cell-info.update'); // Menggunakan POST + _method PUT
    Route::delete('/cell-info/{id}', [CellInfoController::class, 'destroy'])->name('cell-info.destroy');

    Route::post('/QCO/update-actual-co', [qcoDashboardController::class, 'update_act_co'])->name('QCO.update-actual-co');
    Route::post('/QCO/cancelQCO', [qcoDashboardController::class, 'cancelQCO'])->name('QCO.cancelQCO');
    Route::post('/QCO/updateStatusCancel', [qcoDashboardController::class, 'updateStatusCancel'])->name('QCO.updateStatusCancel');
    Route::post('/QCO/update', [qcoDashboardController::class, 'update'])->name('QCO.update');
    Route::post('/QCO-preparation/{id}/validation', [qcoDashboardController::class, 'updateValidation']);
    Route::post('/trigger-reminder', [qcoDashboardController::class, 'sendReminder']);

    Route::get('/QCO/Form', [QcoController::class, 'form']);
    Route::get('/QCO/whatsapp-status', [QcoController::class, 'whatsappStatus'])->name('qco.whatsapp.status');
    Route::post('/QCO/Form/Store', [QcoController::class, 'store'])->name('qco.form.store');
    Route::post('/QCO/Form/Preparation/Store', [QcoController::class, 'store_preparation'])->name('QCO.preparation.store');
    Route::delete('/QCO/Form/reset/{id_qco}/{id_list}', [QcoController::class, 'destroy'])->name('QCO.destroy');

    Route::get('/QCO/preparation-file/{id}/view', [QcoController::class, 'viewPreparationFile'])->name('QCO.preparation.file.view');
    Route::get('/QCO/preparation-file/{id}/download', [QcoController::class, 'downloadPreparationFile'])->name('QCO.preparation.file.download');

    Route::get('/QCO/List', [QcoListController::class, 'index']);
    Route::POST('/QCO/List', [QcoListController::class, 'store'])->name('QCO.import_list');
    Route::get('/QCO/List/main', [QcoListController::class, 'main'])->name('QCO.list.main');
    Route::get('/QCO/{id}/edit', [QcoListController::class, 'edit'])->name('QCO.edit');
    Route::put('/QCO/{id}', [QcoListController::class, 'update'])->name('QCO.list.update'); // Menggunakan POST + _method PUT
    Route::delete('/QCO/{id}', [QcoListController::class, 'destroy'])->name('QCO.list.destroy');

    Route::get('/plan-master', [PlanMasterController::class, 'index'])->name('plan_master.index');
    Route::get('/plan-master/template', [PlanMasterController::class, 'downloadTemplate'])->name('plan_master.template');
    Route::post('/plan-master/preview', [PlanMasterController::class, 'preview'])->name('plan_master.preview');
    Route::post('/plan-master/import-chunk', [PlanMasterController::class, 'importChunk'])->name('plan_master.import_chunk');
    Route::post('/plan-master/import', [PlanMasterController::class, 'import'])->name('plan_master.import');

    Route::middleware('master')->group(function () {
        Route::get('/factories', [FactoryController::class, 'index'])->name('factories.index');
        Route::get('/factories/main', [FactoryController::class, 'main'])->name('factories.main');
        Route::post('/factories', [FactoryController::class, 'store'])->name('factories.store');
        Route::put('/factories/{id}', [FactoryController::class, 'update'])->name('factories.update');
        Route::post('/factories/{id}/toggle-active', [FactoryController::class, 'toggleActive'])->name('factories.toggle');

        Route::get('/whatsapp/management', [WhatsappController::class, 'index'])->name('whatsapp.index');
        Route::get('/whatsapp/sync', [WhatsappController::class, 'syncGroups'])->name('whatsapp.sync');
        Route::get('/whatsapp/gateway/status', [WhatsappController::class, 'gatewayStatus'])->name('whatsapp.gateway.status');
        Route::get('/whatsapp/gateway/groups', [WhatsappController::class, 'fetchGatewayGroups'])->name('whatsapp.gateway.groups');
        Route::post('/whatsapp/groups', [WhatsappController::class, 'storeGroup'])->name('whatsapp.groups.store');
        Route::put('/whatsapp/groups/{id}', [WhatsappController::class, 'updateGroup'])->name('whatsapp.groups.update');
        Route::delete('/whatsapp/groups/{id}', [WhatsappController::class, 'destroyGroup'])->name('whatsapp.groups.destroy');
        Route::post('/whatsapp/groups/{id}/default', [WhatsappController::class, 'setDefaultGroup'])->name('whatsapp.groups.default');
        Route::post('/whatsapp/groups/{id}/test', [WhatsappController::class, 'testSendGroup'])->name('whatsapp.groups.test');
        Route::post('/whatsapp/settings', [WhatsappController::class, 'updateSettings'])->name('whatsapp.settings.update');
        Route::put('/whatsapp/routes/{id}', [WhatsappController::class, 'updateRoute'])->name('whatsapp.routes.update');
        Route::post('/whatsapp/routes/{id}/test', [WhatsappController::class, 'testEventRoute'])->name('whatsapp.routes.test');
        Route::post('/whatsapp/logs/retry-all', [WhatsappController::class, 'retryAllFailed'])->name('whatsapp.logs.retry_all');
        Route::post('/whatsapp/logs/{id}/retry', [WhatsappController::class, 'retryLog'])->name('whatsapp.logs.retry');
    });

});

require __DIR__.'/auth.php';
