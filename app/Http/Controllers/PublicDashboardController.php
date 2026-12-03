<?php

namespace App\Http\Controllers;

use App\Models\HealthWorkerType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicDashboardController extends Controller
{
    private const SCOPES = ['peserta', 'pelatihan'];

    /** Label untuk data yang provinsi / kabupaten-kotanya belum terisi. */
    private const EMPTY_LABEL = 'Belum diisi';

    private const FUNDING_EXPR = "COALESCE(NULLIF(TRIM(trainings.funding_source), ''), 'Tidak disebutkan')";

    /* ============================================================
     | EKSPRESI SQL
     |
     | Dibuat satu tempat agar daftar pilihan, filter, dan penghitungan
     | selalu memakai aturan yang sama sehingga tidak ada data yang lolos.
     * ============================================================ */

    /**
     * Provinsi PELATIHAN.
     * 1) provinces.name via trainings.province_id
     * 2) cadangan: provinsi dari Master Data berdasarkan kab/kota pelatihan
     * 3) "Belum diisi"
     */
    private static function trainingProvinceExpr(): string
    {
        return "COALESCE("
            . "NULLIF(TRIM(provinces.name), ''), "
            . "NULLIF(TRIM(("
            .     "SELECT p2.name FROM districts d2 "
            .     "INNER JOIN provinces p2 ON p2.id = d2.province_id "
            .     "WHERE LOWER(TRIM(d2.name)) = LOWER(TRIM(trainings.district)) "
            .     "LIMIT 1"
            . ")), ''), "
            . "'" . self::EMPTY_LABEL . "')";
    }

    /** Kabupaten/kota PELATIHAN (kosong atau "-" menjadi "Belum diisi"). */
    private static function trainingDistrictExpr(): string
    {
        return "COALESCE(NULLIF(NULLIF(TRIM(trainings.district), ''), '-'), '"
            . self::EMPTY_LABEL . "')";
    }

    /**
     * Provinsi ASAL PESERTA.
     * 1) participants.province
     * 2) cadangan: provinsi dari Master Data berdasarkan kab/kota peserta
     * 3) "Belum diisi"
     */
    private static function participantProvinceExpr(): string
    {
        return "COALESCE("
            . "NULLIF(TRIM(participants.province), ''), "
            . "NULLIF(TRIM(("
            .     "SELECT p3.name FROM districts d3 "
            .     "INNER JOIN provinces p3 ON p3.id = d3.province_id "
            .     "WHERE LOWER(TRIM(d3.name)) = LOWER(TRIM(participants.district)) "
            .     "LIMIT 1"
            . ")), ''), "
            . "'" . self::EMPTY_LABEL . "')";
    }

    /** Kabupaten/kota ASAL PESERTA (kosong atau "-" menjadi "Belum diisi"). */
    private static function participantDistrictExpr(): string
    {
        return "COALESCE(NULLIF(NULLIF(TRIM(participants.district), ''), '-'), '"
            . self::EMPTY_LABEL . "')";
    }

    /* ============================================================
     | DASHBOARD
     |
     | Filter bertingkat:
     | Tahun > Data (Peserta / Pelatihan) > filter lanjutan
     |
     | Tanpa pilihan Data : seluruh peserta dan pelatihan pada tahun terpilih.
     | Data = Peserta     : fokus peserta (provinsi & kab/kota ASAL peserta)
     | Data = Pelatihan   : fokus pelatihan (provinsi, kab/kota, sumber dana)
     * ============================================================ */

    public function index(Request $request)
    {
        /* ---------- Tahun ---------- */

        $years = $this->getAvailableTrainingYears();
        $year = $this->resolveYear($request, $years);

        /* ---------- Jenis data ---------- */

        $scope = trim((string) $request->input('scope', ''));

        if (!in_array($scope, self::SCOPES, true)) {
            $scope = '';
        }

        /* ---------- Filter aktif ---------- */

        $filters = [
            'year'       => $year,
            'scope'      => $scope,
            'p_province' => trim((string) $request->input('p_province', '')),
            'p_district' => trim((string) $request->input('p_district', '')),
            't_province' => trim((string) $request->input('t_province', '')),
            't_district' => trim((string) $request->input('t_district', '')),
            'funding'    => trim((string) $request->input('funding_source', '')),
        ];

        /* Filter yang tidak sesuai jenis data dikosongkan */
        if ($scope !== 'peserta') {
            $filters['p_province'] = '';
            $filters['p_district'] = '';
        }

        if ($scope !== 'pelatihan') {
            $filters['t_province'] = '';
            $filters['t_district'] = '';
            $filters['funding'] = '';
        }

        /* ---------- Opsi filter ---------- */

        $pProvinces = collect();
        $pDistricts = collect();
        $tProvinces = collect();
        $tDistricts = collect();
        $fundingSources = collect();

        if ($scope === 'peserta') {
            $pProvinces = $this->participantOptions($filters, 'province');
            $filters['p_province'] = $this->matchOption($pProvinces, $filters['p_province']);

            $pDistricts = $this->participantOptions($filters, 'district');
            $filters['p_district'] = $this->matchOption($pDistricts, $filters['p_district']);
        }

        if ($scope === 'pelatihan') {
            $tProvinces = $this->trainingOptions($filters, 'province');
            $filters['t_province'] = $this->matchOption($tProvinces, $filters['t_province']);

            $tDistricts = $this->trainingOptions($filters, 'district');
            $filters['t_district'] = $this->matchOption($tDistricts, $filters['t_district']);

            $fundingSources = $this->trainingOptions($filters, 'funding');
            $filters['funding'] = $this->matchOption($fundingSources, $filters['funding']);
        }

        /* ========================================================
         | TOTAL PELATIHAN
         | Tidak dipakai pada fokus Peserta.
         * ======================================================== */

        $totalTrainings = $scope === 'peserta'
            ? 0
            : (int) $this->trainingBase($filters)
                ->distinct()
                ->count('trainings.id');

        /* ========================================================
         | TOTAL PESERTA (unik per individu)
         | Tidak dipakai pada fokus Pelatihan.
         * ======================================================== */

        $totalParticipants = $scope === 'pelatihan'
            ? 0
            : (int) $this->historyQuery($filters)
                ->distinct()
                ->count('training_histories.participant_id');

        /* ========================================================
         | DATA PESERTA (semua data atau fokus Peserta)
         * ======================================================== */

        $trainingByDistrict = collect();
        $genderStats = ['L' => 0, 'P' => 0];
        $topNakes = collect();
        $bottomNakes = collect();

        if ($scope !== 'pelatihan') {

            /* ---------- Rekap kabupaten/kota ---------- */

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

            /* ---------- Jenis kelamin ---------- */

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

            /* ---------- Profesi: 5 tertinggi dan 5 terendah ---------- */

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
        }

        /* ========================================================
         | DAFTAR PELATIHAN (semua data atau fokus Pelatihan)
         * ======================================================== */

        $trainingList = collect();

        if ($scope !== 'peserta') {
            $trainingList = $this->trainingBase($filters)
                ->select([
                    'trainings.id',
                    'trainings.name',
                    'trainings.batch_number',
                    'trainings.training_form',
                    'trainings.start_date',
                    'trainings.end_date',
                    'trainings.district',
                    'trainings.funding_source',
                ])
                ->selectRaw(self::trainingProvinceExpr() . ' AS province_name')
                ->selectSub(function ($sub) {
                    $sub->from('training_histories as th')
                        ->selectRaw('COUNT(DISTINCT th.participant_id)')
                        ->whereColumn('th.training_id', 'trainings.id');
                }, 'participant_count')
                ->orderByDesc('trainings.start_date')
                ->orderBy('trainings.name')
                ->get();
        }

        /* ========================================================
         | KIRIM DATA KE VIEW
         * ======================================================== */

        return view('public.dashboard', [
            'year'               => $year,
            'years'              => $years,
            'scope'              => $scope,

            'pProvince'          => $filters['p_province'],
            'pProvinces'         => $pProvinces,
            'pDistrict'          => $filters['p_district'],
            'pDistricts'         => $pDistricts,

            'tProvince'          => $filters['t_province'],
            'tProvinces'         => $tProvinces,
            'tDistrict'          => $filters['t_district'],
            'tDistricts'         => $tDistricts,

            'fundingSource'      => $filters['funding'],
            'fundingSources'     => $fundingSources,

            'totalTrainings'     => $totalTrainings,
            'totalParticipants'  => $totalParticipants,

            'trainingByDistrict' => $trainingByDistrict,
            'genderStats'        => $genderStats,

            'topNakes'           => $topNakes,
            'bottomNakes'        => $bottomNakes,

            'trainingList'       => $trainingList,
        ]);
    }

    /* ============================================================
     | QUERY DASAR PELATIHAN
     |
     | Pelatihan pada tahun terpilih. Pada fokus Pelatihan, filter
     | provinsi, kab/kota, dan sumber dana pelatihan diterapkan.
     * ============================================================ */

    private function trainingBase(array $filters)
    {
        $query = DB::table('trainings')
            ->leftJoin(
                'provinces',
                'provinces.id',
                '=',
                'trainings.province_id'
            )
            ->whereYear('trainings.start_date', $filters['year']);

        if (($filters['scope'] ?? '') === 'pelatihan') {
            $this->applyTrainingFilters($query, $filters);
        }

        if (($filters['scope'] ?? '') === 'peserta') {
            $query->whereExists(function ($sub) use ($filters) {
                $sub->select(DB::raw(1))
                    ->from('training_histories')
                    ->join(
                        'participants',
                        'participants.id',
                        '=',
                        'training_histories.participant_id'
                    )
                    ->whereColumn(
                        'training_histories.training_id',
                        'trainings.id'
                    );

                $this->applyParticipantFilters($sub, $filters);
            });
        }

        return $query;
    }

    /* ============================================================
     | QUERY BERSAMA
     | Pelatihan > Riwayat > Peserta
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

        if (($filters['scope'] ?? '') === 'peserta') {
            $this->applyParticipantFilters($query, $filters);
        }

        if (($filters['scope'] ?? '') === 'pelatihan') {
            $this->applyTrainingFilters($query, $filters);
        }

        return $query;
    }

    /* ============================================================
     | PENERAPAN FILTER
     |
     | Perbandingan tidak membedakan huruf besar/kecil.
     * ============================================================ */

    /* Provinsi dan kab/kota ASAL PESERTA */
    private function applyParticipantFilters($query, array $filters): void
    {
        if (($filters['p_province'] ?? '') !== '') {
            $query->whereRaw(
                'LOWER(' . self::participantProvinceExpr() . ') = LOWER(?)',
                [$filters['p_province']]
            );
        }

        if (($filters['p_district'] ?? '') !== '') {
            $query->whereRaw(
                'LOWER(' . self::participantDistrictExpr() . ') = LOWER(?)',
                [$filters['p_district']]
            );
        }
    }

    /* Provinsi, kab/kota, dan sumber dana PELATIHAN */
    private function applyTrainingFilters($query, array $filters): void
    {
        if (($filters['t_province'] ?? '') !== '') {
            $query->whereRaw(
                'LOWER(' . self::trainingProvinceExpr() . ') = LOWER(?)',
                [$filters['t_province']]
            );
        }

        if (($filters['t_district'] ?? '') !== '') {
            $query->whereRaw(
                'LOWER(' . self::trainingDistrictExpr() . ') = LOWER(?)',
                [$filters['t_district']]
            );
        }

        if (($filters['funding'] ?? '') !== '') {
            $query->whereRaw(
                'LOWER(' . self::FUNDING_EXPR . ') = LOWER(?)',
                [$filters['funding']]
            );
        }
    }

    /* ============================================================
     | OPSI FILTER PESERTA
     |
     | province : provinsi asal peserta
     | district : kab/kota asal peserta (mengikuti provinsi terpilih)
     * ============================================================ */

    private function participantOptions(array $filters, string $column)
    {
        if (!in_array($column, ['province', 'district'], true)) {
            return collect();
        }

        /* Opsi hanya mengikuti filter induknya */
        $scoped = $filters;
        $scoped['p_district'] = '';

        if ($column === 'province') {
            $scoped['p_province'] = '';
        }

        $expr = $column === 'province'
            ? self::participantProvinceExpr()
            : self::participantDistrictExpr();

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

        $this->applyParticipantFilters($query, $scoped);

        return $this->finalizeOptions(
            $query->selectRaw("{$expr} AS name")->distinct()->pluck('name')
        );
    }

    /* ============================================================
     | OPSI FILTER PELATIHAN
     |
     | province : provinsi pelatihan
     | district : kab/kota pelatihan (mengikuti provinsi terpilih)
     | funding  : sumber dana (mengikuti provinsi + kab/kota)
     * ============================================================ */

    private function trainingOptions(array $filters, string $column)
    {
        if (!in_array($column, ['province', 'district', 'funding'], true)) {
            return collect();
        }

        /* Opsi hanya mengikuti filter induknya */
        $scoped = $filters;

        if ($column === 'province') {
            $scoped['t_province'] = '';
            $scoped['t_district'] = '';
            $scoped['funding'] = '';
        } elseif ($column === 'district') {
            $scoped['t_district'] = '';
            $scoped['funding'] = '';
        } else {
            $scoped['funding'] = '';
        }

        $expr = match ($column) {
            'province' => self::trainingProvinceExpr(),
            'district' => self::trainingDistrictExpr(),
            default    => self::FUNDING_EXPR,
        };

        $query = DB::table('trainings')
            ->leftJoin(
                'provinces',
                'provinces.id',
                '=',
                'trainings.province_id'
            )
            ->whereYear('trainings.start_date', $filters['year']);

        $this->applyTrainingFilters($query, $scoped);

        return $this->finalizeOptions(
            $query->selectRaw("{$expr} AS name")->distinct()->pluck('name')
        );
    }

    /* ============================================================
     | BANTUAN OPSI
     * ============================================================ */

    /* Rapikan: buang kosong, hilangkan duplikat huruf besar/kecil, urutkan. */
    private function finalizeOptions($values)
    {
        $options = collect($values)
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn ($value) => $value !== '')
            ->unique(fn ($value) => mb_strtolower($value))
            ->sortBy(fn ($value) => mb_strtolower($value))
            ->values();

        /* "Belum diisi" selalu di urutan terakhir */
        $empty = $options->first(
            fn ($value) => mb_strtolower($value) === mb_strtolower(self::EMPTY_LABEL)
        );

        if ($empty !== null) {
            $options = $options
                ->reject(fn ($value) => $value === $empty)
                ->push($empty)
                ->values();
        }

        return $options;
    }

    /* Cocokkan nilai pilihan pengguna dengan opsi yang ada (tanpa beda huruf). */
    private function matchOption($options, string $value): string
    {
        if ($value === '') {
            return '';
        }

        $found = $options->first(
            fn ($option) => mb_strtolower(trim((string) $option)) === mb_strtolower($value)
        );

        return $found !== null ? (string) $found : '';
    }

    /* ============================================================
     | TAHUN PELATIHAN
     * ============================================================ */

    private function getAvailableTrainingYears()
    {
        $query = DB::table('trainings')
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