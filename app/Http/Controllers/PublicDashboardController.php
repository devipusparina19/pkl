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
     | DASHBOARD
     | Filter bertingkat:
     | Tahun > Provinsi Pelatihan > Kab/Kota Peserta > Sumber Dana
     |
     | Provinsi       : trainings.province_id -> provinces.id
     | Kab/Kota       : participants.district
     | Sumber Dana    : trainings.funding_source
     * ============================================================ */

    public function index(Request $request)
    {
        /* ---------- Tahun ---------- */

        $years = $this->getAvailableTrainingYears();
        $year = $this->resolveYear($request, $years);

        /* ---------- Filter aktif ---------- */

        $filters = [
            'year'     => $year,
            'province' => trim((string) $request->input('province', '')),
            'district' => trim((string) $request->input('district', '')),
            'funding'  => trim((string) $request->input('funding_source', '')),
        ];

        /* ---------- Opsi provinsi pelatihan ---------- */

        $provinces = $this->participantOptions($filters, 'province');

        if (
            $filters['province'] !== '' &&
            !$provinces->contains($filters['province'])
        ) {
            $filters['province'] = '';
        }

        /* ---------- Opsi kabupaten/kota peserta ---------- */

        $districts = $this->participantOptions($filters, 'district');

        if (
            $filters['district'] !== '' &&
            !$districts->contains($filters['district'])
        ) {
            $filters['district'] = '';
        }

        /* ---------- Opsi sumber dana ---------- */

        $fundingSources = $this->fundingOptions($filters);

        if (
            $filters['funding'] !== '' &&
            !$fundingSources->contains($filters['funding'])
        ) {
            $filters['funding'] = '';
        }

        /* ========================================================
         | TOTAL PELATIHAN
         * ======================================================== */

        $totalTrainings = ($filters['province'] !== '' || $filters['district'] !== '')
            ? (int) $this->historyQuery($filters)
                ->distinct()
                ->count('trainings.id')
            : (int) Training::query()
                ->whereYear('start_date', $year)
                ->when($filters['funding'] !== '', function ($q) use ($filters) {
                    $q->whereRaw(
                        self::FUNDING_EXPR . ' = ?',
                        [$filters['funding']]
                    );
                })
                ->count();

        /* ========================================================
         | TOTAL PESERTA
         * ======================================================== */

        $totalParticipants = (int) $this->historyQuery($filters)
            ->distinct()
            ->count('training_histories.participant_id');

        /* ========================================================
         | REKAP KABUPATEN/KOTA
         * ======================================================== */

        $trainingByDistrict = $this->historyQuery($filters)
            ->whereNotNull('participants.district')
            ->whereRaw("TRIM(participants.district) != ''")
            ->selectRaw('
                TRIM(participants.district) AS district,
                COUNT(DISTINCT participants.id) AS total
            ')
            ->groupByRaw('TRIM(participants.district)')
            ->orderByDesc('total')
            ->orderBy('district')
            ->get();

        /* ========================================================
         | JENIS KELAMIN
         * ======================================================== */

        $genderBase = $this->historyQuery($filters)
            ->whereNotNull('participants.gender')
            ->selectRaw("
                training_histories.participant_id AS participant_id,
                CASE
                    WHEN LOWER(TRIM(participants.gender))
                        IN ('l', 'laki-laki', 'laki laki', 'laki')
                        THEN 'L'

                    WHEN LOWER(TRIM(participants.gender))
                        IN ('p', 'perempuan')
                        THEN 'P'

                    ELSE NULL
                END AS gender_code
            ");

        $genderCounts = DB::query()
            ->fromSub($genderBase, 'gender_data')
            ->selectRaw('
                gender_code,
                COUNT(DISTINCT participant_id) AS total
            ')
            ->whereNotNull('gender_code')
            ->groupBy('gender_code')
            ->get()
            ->keyBy('gender_code');

        $genderStats = [
            'L' => (int) ($genderCounts->get('L')->total ?? 0),
            'P' => (int) ($genderCounts->get('P')->total ?? 0),
        ];

        /* ========================================================
         | PROFESI
         | 5 tertinggi dan 5 terendah
         * ======================================================== */

        $professionBase = $this->historyQuery($filters)
            ->whereNotNull('participants.profession')
            ->whereRaw("TRIM(participants.profession) != ''")
            ->selectRaw('
                training_histories.participant_id AS participant_id,
                TRIM(participants.profession) AS profession_name
            ');

        $counts = DB::query()
            ->fromSub($professionBase, 'profession_data')
            ->selectRaw('
                profession_name AS name,
                COUNT(DISTINCT participant_id) AS total
            ')
            ->groupBy('profession_name')
            ->get()
            ->keyBy(
                fn ($item) => mb_strtolower(trim((string) $item->name))
            );

        /*
         * Gabungkan master jenis tenaga kesehatan
         * dengan profesi yang benar-benar ada pada data peserta.
         */
        $names = collect();

        foreach (
            HealthWorkerType::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get() as $type
        ) {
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
                'total' => $counts->get($key)
                    ? (int) $counts->get($key)->total
                    : 0,
            ])
            ->values();

        $topNakes = $nakes
            ->sortByDesc('total')
            ->take(5)
            ->values();

        $bottomNakes = $nakes
            ->sortBy('total')
            ->take(5)
            ->values();

        /* ========================================================
         | KIRIM DATA KE VIEW
         * ======================================================== */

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
     | Pelatihan > Riwayat > Peserta
     |
     | Provinsi berasal dari trainings.province_id.
     | Kabupaten/kota berasal dari participants.district.
     * ============================================================ */

    private function historyQuery(array $filters)
    {
        $query = DB::table('trainings')
            ->join(
                'training_histories',
                'training_histories.training_id',
                '=',
                'trainings.id'
            )
            ->join(
                'participants',
                'participants.id',
                '=',
                'training_histories.participant_id'
            )
            ->leftJoin(
                'provinces',
                'provinces.id',
                '=',
                'trainings.province_id'
            )
            ->whereYear('trainings.start_date', $filters['year']);

        /* Filter provinsi pelatihan */
        if (($filters['province'] ?? '') !== '') {
            $query->whereRaw(
                'TRIM(provinces.name) = ?',
                [$filters['province']]
            );
        }

        /* Filter kabupaten/kota peserta */
        if (($filters['district'] ?? '') !== '') {
            $query->whereRaw(
                'TRIM(participants.district) = ?',
                [$filters['district']]
            );
        }

        /* Filter sumber dana pelatihan */
        if (($filters['funding'] ?? '') !== '') {
            $query->whereRaw(
                self::FUNDING_EXPR . ' = ?',
                [$filters['funding']]
            );
        }

        return $query;
    }

    /* ============================================================
     | OPSI FILTER PROVINSI DAN KABUPATEN/KOTA
     |
     | Province : provinces.name berdasarkan trainings.province_id
     | District : participants.district
     * ============================================================ */

    private function participantOptions(array $filters, string $column)
    {
        if (!in_array($column, ['province', 'district'], true)) {
            return collect();
        }

        $query = DB::table('trainings')
            ->join(
                'training_histories',
                'training_histories.training_id',
                '=',
                'trainings.id'
            )
            ->join(
                'participants',
                'participants.id',
                '=',
                'training_histories.participant_id'
            )
            ->whereYear('trainings.start_date', $filters['year']);

        /* ---------- Opsi provinsi pelatihan ---------- */

        if ($column === 'province') {
            return $query
                ->join(
                    'provinces',
                    'provinces.id',
                    '=',
                    'trainings.province_id'
                )
                ->whereNotNull('provinces.name')
                ->whereRaw("TRIM(provinces.name) != ''")
                ->selectRaw('TRIM(provinces.name) AS name')
                ->distinct()
                ->orderBy('name')
                ->pluck('name');
        }

        /* ---------- Opsi kabupaten/kota peserta ---------- */

        if (($filters['province'] ?? '') !== '') {
            $query->join(
                'provinces',
                'provinces.id',
                '=',
                'trainings.province_id'
            );

            $query->whereRaw(
                'TRIM(provinces.name) = ?',
                [$filters['province']]
            );
        }

        return $query
            ->whereNotNull('participants.district')
            ->whereRaw("TRIM(participants.district) != ''")
            ->selectRaw('TRIM(participants.district) AS name')
            ->distinct()
            ->orderBy('name')
            ->pluck('name');
    }

    /* ============================================================
     | OPSI SUMBER DANA
     |
     | Berdasarkan pelatihan pada tahun terpilih,
     | provinsi pelatihan, dan kabupaten/kota peserta.
     * ============================================================ */

    private function fundingOptions(array $filters)
    {
        $query = DB::table('trainings')
            ->join(
                'training_histories',
                'training_histories.training_id',
                '=',
                'trainings.id'
            )
            ->join(
                'participants',
                'participants.id',
                '=',
                'training_histories.participant_id'
            )
            ->leftJoin(
                'provinces',
                'provinces.id',
                '=',
                'trainings.province_id'
            )
            ->whereYear('trainings.start_date', $filters['year']);

        /* Filter provinsi pelatihan */
        if (($filters['province'] ?? '') !== '') {
            $query->whereRaw(
                'TRIM(provinces.name) = ?',
                [$filters['province']]
            );
        }

        /* Filter kabupaten/kota peserta */
        if (($filters['district'] ?? '') !== '') {
            $query->whereRaw(
                'TRIM(participants.district) = ?',
                [$filters['district']]
            );
        }

        return $query
            ->selectRaw(self::FUNDING_EXPR . ' AS name')
            ->distinct()
            ->orderBy('name')
            ->pluck('name');
    }

    /* ============================================================
     | TAHUN PELATIHAN
     * ============================================================ */

    private function getAvailableTrainingYears()
    {
        $query = Training::query()
            ->whereNotNull('start_date');

        if (DB::connection()->getDriverName() === 'sqlite') {
            $query->selectRaw(
                "CAST(strftime('%Y', start_date) AS INTEGER) AS year"
            );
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

    /* ============================================================
     | RESOLVE TAHUN AKTIF
     * ============================================================ */

    private function resolveYear(Request $request, $years): int
    {
        $requestedYear = (int) $request->input('year');

        if ($years->isEmpty()) {
            return $requestedYear > 0
                ? $requestedYear
                : (int) now()->year;
        }

        if (
            $requestedYear > 0 &&
            $years->contains($requestedYear)
        ) {
            return $requestedYear;
        }

        return (int) $years->first();
    }
}