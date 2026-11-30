<?php

namespace App\Http\Controllers;

use App\Models\HealthWorkerType;
use App\Models\Training;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicDashboardController extends Controller
{
    private const FUNDING_EXPR = "COALESCE(NULLIF(TRIM(trainings.funding_source), ''), 'Tidak disebutkan')";

    /* ============================================================
     | Filter bertingkat: tahun > provinsi > kab/kota > sumber dana
     | Pilihan yang tidak valid dikosongkan otomatis.
     * ============================================================ */

    public function index(Request $request)
    {
        $years = $this->getAvailableTrainingYears();
        $year = $this->resolveYear($request, $years);

        $filters = [
            'year'     => $year,
            'province' => trim((string) $request->input('province', '')),
            'district' => trim((string) $request->input('district', '')),
            'funding'  => trim((string) $request->input('funding_source', '')),
        ];

        // Provinsi: yang ada datanya pada tahun terpilih.
        $provinces = $this->participantOptions($filters, 'province');
        if ($filters['province'] !== '' && !$provinces->contains($filters['province'])) {
            $filters['province'] = '';
        }

        // Kab/Kota: sesuai provinsi terpilih (atau semua provinsi).
        $districts = $this->participantOptions($filters, 'district');
        if ($filters['district'] !== '' && !$districts->contains($filters['district'])) {
            $filters['district'] = '';
        }

        // Sumber dana: sesuai provinsi dan kab/kota terpilih.
        $fundingSources = $this->fundingOptions($filters);
        if ($filters['funding'] !== '' && !$fundingSources->contains($filters['funding'])) {
            $filters['funding'] = '';
        }

        /* ---------- Total ---------- */

        $totalTrainings = ($filters['province'] !== '' || $filters['district'] !== '')
            ? (int) $this->historyQuery($filters)->distinct()->count('trainings.id')
            : (int) Training::query()
                ->whereYear('start_date', $year)
                ->when($filters['funding'] !== '', function ($q) use ($filters) {
                    $q->whereRaw(self::FUNDING_EXPR . ' = ?', [$filters['funding']]);
                })
                ->count();

        $totalParticipants = (int) $this->historyQuery($filters)
            ->distinct()
            ->count('training_histories.participant_id');

        /* ---------- Rekap wilayah ---------- */

        $trainingByDistrict = $this->historyQuery($filters)
            ->whereNotNull('participants.district')
            ->whereRaw("TRIM(participants.district) != ''")
            ->selectRaw('TRIM(participants.district) AS district, COUNT(DISTINCT participants.id) AS total')
            ->groupByRaw('TRIM(participants.district)')
            ->orderByDesc('total')
            ->orderBy('district')
            ->get();

        /* ---------- Jenis kelamin ---------- */

        $genderBase = $this->historyQuery($filters)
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

        /* ---------- Profesi (5 tertinggi dan 5 terendah) ---------- */

        $professionBase = $this->historyQuery($filters)
            ->whereNotNull('participants.profession')
            ->whereRaw("TRIM(participants.profession) != ''")
            ->selectRaw('
                training_histories.participant_id AS participant_id,
                TRIM(participants.profession) AS profession_name
            ');

        $counts = DB::query()
            ->fromSub($professionBase, 'profession_data')
            ->selectRaw('profession_name AS name, COUNT(DISTINCT participant_id) AS total')
            ->groupBy('profession_name')
            ->get()
            ->keyBy(fn ($item) => mb_strtolower(trim((string) $item->name)));

        $names = collect();

        foreach (HealthWorkerType::query()->where('is_active', true)->orderBy('name')->get() as $type) {
            $name = trim((string) $type->name);
            if ($name !== '') {
                $names->put(mb_strtolower($name), $name);
            }
        }

        foreach ($counts as $key => $item) {
            $name = trim((string) $item->name);
            if ($name !== '' && !$names->has($key)) {
                $names->put($key, $name);
            }
        }

        $nakes = $names
            ->map(fn ($name, $key) => (object) [
                'name'  => $name,
                'total' => $counts->get($key) ? (int) $counts->get($key)->total : 0,
            ])
            ->values();

        $topNakes = $nakes->sortByDesc('total')->take(5)->values();
        $bottomNakes = $nakes->sortBy('total')->take(5)->values();

        return view('public.dashboard', [
            'year'               => $year,
            'years'              => $years,
            'province'           => $filters['province'],
            'provinces'          => $provinces,
            'district'           => $filters['district'],
            'districts'          => $districts,
            'fundingSource'      => $filters['funding'],
            'fundingSources'     => $fundingSources,
            'totalTrainings'     => $totalTrainings,
            'totalParticipants'  => $totalParticipants,
            'trainingByDistrict' => $trainingByDistrict,
            'genderStats'        => $genderStats,
            'topNakes'           => $topNakes,
            'bottomNakes'        => $bottomNakes,
        ]);
    }

    /* ============================================================
     | QUERY BERSAMA
     * ============================================================ */

    /** Pelatihan > riwayat > peserta, mengikuti seluruh filter aktif. */
    private function historyQuery(array $filters)
    {
        $query = DB::table('trainings')
            ->join('training_histories', 'training_histories.training_id', '=', 'trainings.id')
            ->join('participants', 'participants.id', '=', 'training_histories.participant_id')
            ->whereYear('trainings.start_date', $filters['year']);

        if (($filters['province'] ?? '') !== '') {
            $query->whereRaw('TRIM(participants.province) = ?', [$filters['province']]);
        }

        if (($filters['district'] ?? '') !== '') {
            $query->whereRaw('TRIM(participants.district) = ?', [$filters['district']]);
        }

        if (($filters['funding'] ?? '') !== '') {
            $query->whereRaw(self::FUNDING_EXPR . ' = ?', [$filters['funding']]);
        }

        return $query;
    }

    /**
     * Opsi provinsi / kab/kota yang ADA datanya pada tahun terpilih.
     * Kab/kota menyesuaikan provinsi yang dipilih.
     */
    private function participantOptions(array $filters, string $column)
    {
        if (!in_array($column, ['province', 'district'], true)) {
            return collect();
        }

        $query = DB::table('participants')
            ->join('training_histories', 'training_histories.participant_id', '=', 'participants.id')
            ->join('trainings', 'trainings.id', '=', 'training_histories.training_id')
            ->whereYear('trainings.start_date', $filters['year']);

        if ($column === 'district' && ($filters['province'] ?? '') !== '') {
            $query->whereRaw('TRIM(participants.province) = ?', [$filters['province']]);
        }

        return $query
            ->whereNotNull("participants.{$column}")
            ->whereRaw("TRIM(participants.{$column}) != ''")
            ->selectRaw("TRIM(participants.{$column}) AS name")
            ->distinct()
            ->orderBy('name')
            ->pluck('name');
    }

    /** Sumber dana dari pelatihan yang diikuti peserta sesuai provinsi dan kab/kota. */
    private function fundingOptions(array $filters)
    {
        $query = DB::table('trainings')
            ->join('training_histories', 'training_histories.training_id', '=', 'trainings.id')
            ->join('participants', 'participants.id', '=', 'training_histories.participant_id')
            ->whereYear('trainings.start_date', $filters['year']);

        if (($filters['province'] ?? '') !== '') {
            $query->whereRaw('TRIM(participants.province) = ?', [$filters['province']]);
        }

        if (($filters['district'] ?? '') !== '') {
            $query->whereRaw('TRIM(participants.district) = ?', [$filters['district']]);
        }

        return $query
            ->selectRaw(self::FUNDING_EXPR . ' AS name')
            ->distinct()
            ->orderBy('name')
            ->pluck('name');
    }

    /* ============================================================
     | TAHUN
     * ============================================================ */

    private function getAvailableTrainingYears()
    {
        $query = Training::query()->whereNotNull('start_date');

        if (DB::connection()->getDriverName() === 'sqlite') {
            $query->selectRaw("CAST(strftime('%Y', start_date) AS INTEGER) AS year");
        } else {
            $query->selectRaw('YEAR(start_date) AS year');
        }

        return $query
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->filter(fn ($year) => (int) $year > 0)
            ->map(fn ($year) => (int) $year)
            ->values();
    }

    private function resolveYear(Request $request, $years): int
    {
        $requestedYear = (int) $request->input('year');

        if ($years->isEmpty()) {
            return $requestedYear > 0 ? $requestedYear : (int) now()->year;
        }

        if ($requestedYear > 0 && $years->contains($requestedYear)) {
            return $requestedYear;
        }

        return (int) $years->first();
    }
}