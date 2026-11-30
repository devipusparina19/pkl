<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PublicDashboardController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\PdfExportController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Controllers\SuperAdmin\MasterDataController;
use App\Http\Controllers\PublicTrainingHistoryController;
use App\Http\Controllers\TrainingHistoryExportController;
use App\Http\Controllers\PasswordRecoveryController;
use App\Http\Controllers\SuperAdmin\PasswordResetRequestController;

/*
|--------------------------------------------------------------------------
| HALAMAN PUBLIK
|--------------------------------------------------------------------------
*/

Route::get('/', [PublicDashboardController::class, 'index'])
    ->name('public.dashboard');

Route::get('/dashboard-publik', [PublicDashboardController::class, 'index'])
    ->name('public.dashboard.alternate');

/*
|--------------------------------------------------------------------------
| Riwayat Pelatihan Publik
|--------------------------------------------------------------------------
*/

Route::get('/riwayat-pelatihan', [
    PublicTrainingHistoryController::class,
    'index',
])->name('public.training-history');

Route::post('/riwayat-pelatihan', [
    PublicTrainingHistoryController::class,
    'lookup',
])
    ->middleware('throttle:10,1')
    ->name('public.training-history.lookup');

Route::get('/riwayat-pelatihan/hasil', [
    PublicTrainingHistoryController::class,
    'result',
])->name('public.training-history.result');

/*
|--------------------------------------------------------------------------
| Halaman Pengaturan Ekspor Riwayat Pelatihan
|--------------------------------------------------------------------------
| Memakai signed URL agar ID peserta tidak dapat dipakai sembarangan.
*/

Route::get(
    '/riwayat-pelatihan/{participant}/export',
    [TrainingHistoryExportController::class, 'preview']
)
    ->whereNumber('participant')
    ->middleware('signed')
    ->name('public.training-history.export.preview');

/*
|--------------------------------------------------------------------------
| Proses Unduh PDF Riwayat Pelatihan
|--------------------------------------------------------------------------
*/

Route::get(
    '/riwayat-pelatihan/{participant}/export/download',
    TrainingHistoryExportController::class
)
    ->whereNumber('participant')
    ->middleware('signed')
    ->name('public.training-history.export');

/*
|--------------------------------------------------------------------------
| Download Template Pelatihan
|--------------------------------------------------------------------------
*/

Route::get('/trainings/template', [TrainingController::class, 'downloadTemplate'])
    ->name('training.download-template');


/*
|--------------------------------------------------------------------------
| LOGIN
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {

    Route::get('/login', [AuthController::class, 'showLogin'])
        ->name('login');

    Route::get('/login/{role}', [AuthController::class, 'showRoleLogin'])
        ->whereIn('role', ['super-admin', 'admin', 'pimpinan'])
        ->name('login.role');

    Route::post('/login/{role}', [AuthController::class, 'login'])
        ->whereIn('role', ['super-admin', 'admin', 'pimpinan'])
        ->middleware('throttle:5,1')
        ->name('login.store');

    Route::get('/lupa-password', [PasswordRecoveryController::class, 'create'])
        ->name('password.forgot');

    Route::post('/lupa-password', [PasswordRecoveryController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.forgot.store');
});


/*
|--------------------------------------------------------------------------
| HALAMAN INTERNAL
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'password.changed'])->group(function () {

    Route::post('/logout', [AuthController::class, 'logout'])
        ->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');


    /*
    | PROFIL / PENGATURAN AKUN (BARU)
    |
    | Dapat diakses SEMUA role yang sudah login (super admin, admin,
    | pimpinan) untuk mengelola akunnya SENDIRI. Sengaja tanpa middleware
    | role. Controller selalu memakai $request->user(), bukan ID dari input.
    | Dipakai oleh tautan Profil di Sidebar dan Header (route: account.edit).
    */

    Route::prefix('akun')
        ->name('account.')
        ->group(function () {

            Route::get('/', [AccountController::class, 'edit'])
                ->name('edit');

            Route::put('/informasi', [AccountController::class, 'update'])
                ->name('update');

            Route::get('/foto/{user}', [AccountController::class, 'showPhoto'])
                ->whereNumber('user')
                ->name('photo.show');

            Route::post('/foto', [AccountController::class, 'updatePhoto'])
                ->middleware('throttle:20,1')
                ->name('photo.update');

            Route::delete('/foto', [AccountController::class, 'destroyPhoto'])
                ->name('photo.destroy');

            Route::put('/password', [AccountController::class, 'updatePassword'])
                ->middleware('throttle:10,1')
                ->name('password.update');
        });


    /*
    | DATA PESERTA: ADMIN
    */

    Route::middleware('role:admin')->group(function () {

        Route::get('/participants', [ParticipantController::class, 'index'])
            ->name('participants.index');

        Route::get('/participants/{participant}/edit', [ParticipantController::class, 'edit'])
            ->whereNumber('participant')
            ->name('participants.edit');

        Route::get('/participants/{participant}', [ParticipantController::class, 'show'])
            ->whereNumber('participant')
            ->name('participants.show');

        Route::put('/participants/{participant}', [ParticipantController::class, 'update'])
            ->whereNumber('participant')
            ->name('participants.update');

        Route::patch('/participants/{participant}', [ParticipantController::class, 'update'])
            ->whereNumber('participant')
            ->name('participants.update.patch');

        Route::delete('/participants/{participant}', [ParticipantController::class, 'destroy'])
            ->whereNumber('participant')
            ->name('participants.destroy');
    });


    /*
    | DATA PELATIHAN: ADMIN
    */

    Route::middleware('role:admin')->group(function () {

        Route::get('/trainings', [TrainingController::class, 'index'])
            ->name('trainings.index');

        Route::get('/trainings/{training}', [TrainingController::class, 'show'])
            ->whereNumber('training')
            ->name('trainings.show');

        Route::get('/trainings/{training}/edit', [TrainingController::class, 'edit'])
            ->whereNumber('training')
            ->name('trainings.edit');

        Route::put('/trainings/{training}', [TrainingController::class, 'update'])
            ->whereNumber('training')
            ->name('trainings.update');

        Route::patch('/trainings/{training}', [TrainingController::class, 'update'])
            ->whereNumber('training')
            ->name('trainings.update.patch');

        Route::delete('/trainings/{training}', [TrainingController::class, 'destroy'])
            ->whereNumber('training')
            ->name('trainings.destroy');
    });


    /*
    | IMPORT EXCEL: ADMIN
    |
    | Alur: form -> preview (baca & validasi, belum menyimpan)
    |       -> store (simpan setelah konfirmasi) / cancel (batal).
    | Kabupaten/Kota dibaca otomatis dari kolom pada file Excel.
    */

    Route::middleware('role:admin')->group(function () {

        Route::get('/imports', [ImportController::class, 'index'])
            ->name('imports.index');

        // Membaca file dan menampilkan pratinjau (tanpa menyimpan data).
        Route::post('/imports/preview', [ImportController::class, 'preview'])
            ->name('imports.preview');

        // Membatalkan pratinjau dan membuang file sementara.
        Route::post('/imports/cancel', [ImportController::class, 'cancel'])
            ->name('imports.cancel');

        // Menyimpan data setelah pengguna mengonfirmasi pratinjau.
        Route::post('/imports', [ImportController::class, 'store'])
            ->name('imports.store');
    });


    /*
    | LAPORAN DAN EKSPOR: ADMIN DAN PIMPINAN
    */

    Route::middleware('role:admin,pimpinan')->group(function () {

        // Halaman laporan.
        Route::get('/reports', [ReportController::class, 'index'])
            ->name('reports.index');

        // Ekspor laporan Excel (pakai ReportViewExport di dalam controller).
        Route::get('/reports/export', [ReportController::class, 'export'])
            ->name('reports.export');

        // Detail laporan.
        Route::get('/reports/detail', [ReportController::class, 'detail'])
            ->name('reports.detail');

        // Laporan PDF.
        Route::get('/reports/pdf', [ReportController::class, 'pdf'])
            ->name('reports.pdf');

        // PDF daftar seluruh peserta.
        Route::get('/export/pdf/participants', [PdfExportController::class, 'participants'])
            ->name('pdf.participants');

        // PDF riwayat pelatihan peserta.
        Route::get('/export/pdf/training-history', [PdfExportController::class, 'trainingHistory'])
            ->name('pdf.training-history');

        // PDF laporan tahunan.
        Route::get('/export/pdf/report', [PdfExportController::class, 'report'])
            ->name('pdf.report');

        // PDF rekap peserta berdasarkan wilayah.
        Route::get('/export/pdf/district-recap', [PdfExportController::class, 'districtRecap'])
            ->name('pdf.district-recap');
    });


    /*
    | SUPER ADMIN: DASHBOARD DAN PENGELOLAAN AKUN
    */

    Route::middleware('role:super_admin')
        ->prefix('super-admin')
        ->name('super-admin.')
        ->group(function () {

            Route::get('/dashboard', [SuperAdminController::class, 'index'])
                ->name('dashboard');

            Route::get('/users', [SuperAdminController::class, 'users'])
                ->name('users.index');

            Route::get('/users/create', [SuperAdminController::class, 'createUser'])
                ->name('users.create');

            Route::post('/users', [SuperAdminController::class, 'storeUser'])
                ->name('users.store');

            Route::get('/users/{user}/edit', [SuperAdminController::class, 'editUser'])
                ->whereNumber('user')
                ->name('users.edit');

            Route::patch('/users/{user}/status', [SuperAdminController::class, 'toggleUserStatus'])
                ->whereNumber('user')
                ->name('users.status');

            Route::put('/users/{user}', [SuperAdminController::class, 'updateUser'])
                ->whereNumber('user')
                ->name('users.update');

            Route::delete('/users/{user}', [SuperAdminController::class, 'destroyUser'])
                ->whereNumber('user')
                ->name('users.destroy');

            Route::get('/password-resets', [PasswordResetRequestController::class, 'index'])
                ->name('password-resets.index');

            Route::post('/password-resets/{passwordReset}/approve', [PasswordResetRequestController::class, 'approve'])
                ->whereNumber('passwordReset')
                ->middleware('throttle:20,1')
                ->name('password-resets.approve');

            Route::post('/password-resets/{passwordReset}/reject', [PasswordResetRequestController::class, 'reject'])
                ->whereNumber('passwordReset')
                ->name('password-resets.reject');
        });


    /*
    | MASTER DATA: SUPER ADMIN
    */

    Route::middleware('role:super_admin')
        ->prefix('super-admin/master-data')
        ->name('super-admin.master-data.')
        ->group(function () {

            $categories = [
                'provinces',
                'districts',
                'funding-sources',
                'training-years',
                'health-worker-types',
                'training-categories',
            ];

            Route::get('/{category}', [MasterDataController::class, 'index'])
                ->whereIn('category', $categories)
                ->name('index');

            Route::get('/{category}/create', [MasterDataController::class, 'create'])
                ->whereIn('category', $categories)
                ->name('create');

            Route::post('/{category}', [MasterDataController::class, 'store'])
                ->whereIn('category', $categories)
                ->name('store');

            Route::get('/{category}/{id}/edit', [MasterDataController::class, 'edit'])
                ->whereIn('category', $categories)
                ->whereNumber('id')
                ->name('edit');

            Route::put('/{category}/{id}', [MasterDataController::class, 'update'])
                ->whereIn('category', $categories)
                ->whereNumber('id')
                ->name('update');

            Route::patch('/{category}/{id}/status', [MasterDataController::class, 'toggleStatus'])
                ->whereIn('category', $categories)
                ->whereNumber('id')
                ->name('status');

            Route::delete('/{category}/{id}', [MasterDataController::class, 'destroy'])
                ->whereIn('category', $categories)
                ->name('destroy');
        });
});