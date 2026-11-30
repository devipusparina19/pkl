<?php

namespace App\Http\Controllers;

use App\Models\HealthWorkerType;
use App\Models\Participant;
use App\Models\Training;
use App\Models\TrainingHistory;
use App\Models\TrainingYear;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /* ============================================================
     | DASHBOARD INTERNAL (ADMIN & PIMPINAN)
     | ============================================================ */

    public function index(Request $request)
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $role = str_replace('-', '_', strtolower(trim((string) $user->role)));

        if ($role === 'super_admin') {
            return redirect()->route('super-admin.dashboard');
        }

        abort_unless(
            in_array($role, ['admin', 'pimpinan'], true),
            403,
            'Akun ini tidak memiliki akses ke dashboard internal.'
        );

        /* ---------- Filter Tahun, Urutan, dan Profesi ---------- */

        $years = $this->getActiveTrainingYears();
        $year  = $this->resolveYear($request, $years);

        $sort = $request->input('sort', 'desc');
        if (!in_array($sort, ['asc', 'desc'], true)) {
            $sort = 'desc';
        }

        $selectedProfession = trim((string) $request->input('profession', ''));

        /* ---------- Statistik Utama ---------- */

        $trainingQuery = Training::query();
        $this->applyTrainingYearFilter($trainingQuery, $year);

        $totalTrainings = (int) $trainingQuery->count();

        $trainingIdsSubquery = (clone $trainingQuery)->select('id');

        $participationQuery = TrainingHistory::query()
            ->whereIn('training_id', $trainingIdsSubquery);

        $totalParticipations = (int) (clone $participationQuery)->count();
        $totalParticipants   = (int) (clone $participationQuery)
            ->distinct()
            ->count('participant_id');

        // Alias variabel untuk kompatibilitas view lama
        $totalTrainingsSelectedYear = $totalTrainings;
        $participationsThisYear     = $totalParticipations;

        /* ---------- Jenis Kelamin ---------- */

        $genderBase = $this->historyQuery($year)
            ->whereNotNull('participants.gender')
            ->selectRaw("
                training_histories.participant_id AS participant_id,
                CASE
                    WHEN LOWER(TRIM(participants.gender)) IN ('l', 'laki-laki', 'laki laki', 'laki') THEN 'L'
                    WHEN LOWER(TRIM(participants.gender)) IN ('p', 'perempuan') THEN 'P'
                    ELSE NULL
                END AS gender_code
            ");

        $genderCounts = DB::query()
            ->fromSub($genderBase, 'gender_data')
            ->selectRaw('gender_code, COUNT(DISTINCT participant_id) AS total')
            ->whereNotNull('gender_code')
            ->groupBy('gender_code')
            ->get()
            ->keyBy('gender_code');

        $genderStats = [
            'L' => (int) ($genderCounts->get('L')->total ?? 0),
            'P' => (int) ($genderCounts->get('P')->total ?? 0),
        ];

        /* ---------- Rekap Peserta Unik Berdasarkan Wilayah ---------- */

        $districtRecap = $this->historyQuery($year)
            ->whereNotNull('participants.district')
            ->whereRaw("TRIM(participants.district) != ''")
            ->selectRaw('TRIM(participants.district) AS name, COUNT(DISTINCT training_histories.participant_id) AS total')
            ->groupByRaw('TRIM(participants.district)')
            ->orderByDesc('total')
            ->orderBy('name')
            ->get();

        /* ---------- Jumlah Keikutsertaan Setiap Peserta ---------- */

        $frequentParticipants = Participant::query()
            ->whereHas('histories', function ($query) use ($year) {
                $query->whereHas('training', function ($trainingQuery) use ($year) {
                    $this->applyTrainingYearFilter($trainingQuery, $year);
                });
            })
            ->withCount([
                'histories as participations_count' => function ($query) use ($year) {
                    $query->whereHas('training', function ($trainingQuery) use ($year) {
                        $this->applyTrainingYearFilter($trainingQuery, $year);
                    });
                },
            ])
            ->orderBy('participations_count', $sort)
            ->orderBy('name')
            ->paginate(8, ['*'], 'participant_page')
            ->withQueryString();

        /* ---------- Distribusi Kategori Pelatihan ---------- */

        $categoryQuery = DB::table('trainings')
            ->leftJoin(
                'training_categories',
                'training_categories.id',
                '=',
                'trainings.training_category_id'
            );

        $this->applyTrainingYearFilter($categoryQuery, $year, 'trainings.start_date');

        $fieldStats = $categoryQuery
            ->whereNotNull('training_categories.name')
            ->whereRaw("TRIM(training_categories.name) != ''")
            ->selectRaw('training_categories.name AS name, COUNT(trainings.id) AS total')
            ->groupBy('training_categories.id', 'training_categories.name')
            ->orderByDesc('total')
            ->limit(6)
            ->get();

        /* ---------- Pilihan & Daftar Peserta Terlatih Berdasarkan Profesi ---------- */

        $professionOptions = HealthWorkerType::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name');

        $trainedParticipants = collect();

        $professionExists = $selectedProfession !== ''
            && $professionOptions->contains(function ($profession) use ($selectedProfession) {
                return mb_strtolower(trim((string) $profession)) === mb_strtolower($selectedProfession);
            });

        if ($professionExists && $totalTrainings > 0) {
            $trainedParticipants = Participant::query()
                ->whereRaw('LOWER(TRIM(profession)) = ?', [mb_strtolower($selectedProfession)])
                ->whereHas('histories', function ($query) use ($year) {
                    $query->whereHas('training', function ($trainingQuery) use ($year) {
                        $this->applyTrainingYearFilter($trainingQuery, $year);
                    });
                })
                ->withCount([
                    'histories as participations_count' => function ($query) use ($year) {
                        $query->whereHas('training', function ($trainingQuery) use ($year) {
                            $this->applyTrainingYearFilter($trainingQuery, $year);
                        });
                    },
                ])
                ->orderBy('name')
                ->paginate(10, ['*'], 'profession_page')
                ->withQueryString();
        } else {
            $selectedProfession = '';
        }

        $recentHistories = collect();

        $data = compact(
            'totalParticipants',
            'totalTrainings',
            'totalParticipations',
            'participationsThisYear',
            'totalTrainingsSelectedYear',
            'frequentParticipants',
            'fieldStats',
            'recentHistories',
            'year',
            'years',
            'sort',
            'selectedProfession',
            'professionOptions',
            'trainedParticipants',
            'genderStats',
            'districtRecap'
        );

        return $role === 'admin'
            ? view('dashboard', $data)
            : view('dashboards.pimpinan', $data);
    }

    /* ============================================================
     | QUERY BERSAMA & HELPER TAHUN
     | ============================================================ */

    /** Pelatihan > riwayat > peserta, mengikuti filter tahun aktif. */
    private function historyQuery($year)
    {
        $query = DB::table('trainings')
            ->join('training_histories', 'training_histories.training_id', '=', 'trainings.id')
            ->join('participants', 'participants.id', '=', 'training_histories.participant_id');

        return $this->applyTrainingYearFilter($query, $year, 'trainings.start_date');
    }

    /** Menerapkan filter tahun pada query (jika "all", tampilkan semua tahun). */
    private function applyTrainingYearFilter($query, $year, string $column = 'start_date')
    {
        if ($year !== 'all') {
            $query->whereYear($column, (int) $year);
        }

        return $query;
    }

    /** Daftar tahun aktif dari Master Data Super Admin. */
    private function getActiveTrainingYears()
    {
        return TrainingYear::query()
            ->where('is_active', true)
            ->orderByDesc('year')
            ->pluck('year')
            ->filter(fn ($year) => (int) $year > 0)
            ->map(fn ($year) => (int) $year)
            ->unique()
            ->values();
    }

    /** Normalisasi pilihan tahun ("all" atau integer tahun aktif). */
    private function resolveYear(Request $request, $years)
    {
        $requestedYear = trim((string) $request->input('year', ''));

        if ($requestedYear === 'all') {
            return 'all';
        }

        if (ctype_digit($requestedYear) && $years->contains((int) $requestedYear)) {
            return (int) $requestedYear;
        }

        return $years->isNotEmpty()
            ? (int) $years->first()
            : (int) now()->year;
    }
}