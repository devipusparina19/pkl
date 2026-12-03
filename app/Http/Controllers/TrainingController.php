<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Training;
use App\Models\TrainingCategory;
use App\Models\FundingSource;
use App\Models\District;
use App\Models\Province;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use Throwable;

class TrainingController extends Controller
{
    /**
     * Nama file template Excel resmi ARTA.
     */
    private const TEMPLATE_FILE = 'Template_Arta.xlsx';

    /**
     * Parameter filter daftar pelatihan.
     */
    private const LIST_FILTERS = [
        'search',
        'year',
        'training_name',
        'province',
        'district',
        'training_form',
        'funding_source',
    ];

    /**
     * Urutan filter bertingkat.
     */
    private const FILTER_ORDER = [
        'year',
        'training_name',
        'province',
        'district',
        'training_form',
        'funding_source',
    ];

    /**
     * Ekspresi SQL: bentuk pelatihan kosong, NULL, atau "-"
     * dianggap satu pilihan, yaitu "-".
     */
    private const FORM_EXPR =
        "COALESCE(NULLIF(NULLIF(TRIM(t.training_form), ''), '-'), '-')";

    /**
     * Pilihan tetap Bentuk Pelatihan.
     * Selalu tampil di filter walaupun belum ada datanya.
     */
    private const TRAINING_FORMS = [
        'Kerja Sama',
        'Mandiri',
    ];

    /**
     * Ekspresi SQL: kabupaten/kota yang kosong, NULL, atau "-"
     * dianggap satu pilihan, yaitu "-".
     */
    private const DISTRICT_EXPR =
        "COALESCE(NULLIF(NULLIF(TRIM(t.district), ''), '-'), '-')";

    /**
     * Menampilkan daftar pelatihan.
     *
     * Filter lokasi hanya memakai lokasi pelatihan
     * (bukan lokasi asal peserta). Pelatihan tanpa
     * kabupaten/kota ditampilkan sebagai pilihan "-".
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        $filters = [
            'year' => $request->input('year', ''),
            'training_name' => trim((string) $request->input('training_name', '')),
            'province' => trim((string) $request->input('province', '')),
            'district' => trim((string) $request->input('district', '')),
            'training_form' => trim((string) $request->input('training_form', '')),
            'funding_source' => trim((string) $request->input('funding_source', '')),
        ];

        /*
         * Tahun diambil dari tanggal pelatihan yang tersimpan.
         */
        $years = DB::table('trainings')
            ->whereNotNull('start_date')
            ->selectRaw('YEAR(start_date) AS year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->map(fn ($value) => (string) $value);

        if (
            $filters['year'] !== '' &&
            (
                !ctype_digit((string) $filters['year']) ||
                !$years->contains((string) $filters['year'])
            )
        ) {
            $filters['year'] = '';
        }

        /*
         * Pilihan filter bertingkat: setiap pilihan mengikuti
         * filter sebelumnya.
         */
        $options = [];

        foreach ([
            'training_name',
            'province',
            'district',
            'training_form',
            'funding_source',
        ] as $field) {
            $options[$field] = $this->filterValues($field, $filters);

            /*
             * Kabupaten/Kota: pelatihan tanpa kabupaten/kota
             * tidak ditampilkan sebagai pilihan.
             */
            if ($field === 'district') {
                $options[$field] = $options[$field]
                    ->reject(fn ($value) => $value === '-')
                    ->values();
            }

            /*
             * Bentuk Pelatihan: hanya Kerja Sama dan Mandiri.
             */
            if ($field === 'training_form') {
                $options[$field] = collect(self::TRAINING_FORMS);
            }

            $current = trim((string) ($filters[$field] ?? ''));

            if ($current !== '' && !$options[$field]->contains($current)) {
                $filters[$field] = '';
            }
        }

        $year = $filters['year'];
        $trainingName = $filters['training_name'];
        $province = $filters['province'];
        $district = $filters['district'];
        $trainingForm = $filters['training_form'];
        $fundingSource = $filters['funding_source'];

        $trainingNames = $options['training_name'];
        $provinces = $options['province'];
        $districts = $options['district'];
        $trainingForms = $options['training_form'];
        $fundingSources = $options['funding_source'];

        /*
         * Query utama daftar pelatihan.
         */
        $trainings = Training::query()
            ->with([
                'category',
                'province',
            ])
            ->addSelect([
                'training_province_name' => DB::table('provinces as pr')
                    ->select('pr.name')
                    ->whereColumn('pr.id', 'trainings.province_id')
                    ->limit(1),
            ])

            /*
             * Pencarian bebas.
             */
            ->when(
                $search !== '',
                function ($query) use ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('trainings.name', 'like', "%{$search}%")
                            ->orWhere('trainings.training_form', 'like', "%{$search}%")
                            ->orWhere('trainings.institution', 'like', "%{$search}%")
                            ->orWhere('trainings.organizer', 'like', "%{$search}%")
                            ->orWhere('trainings.batch_number', 'like', "%{$search}%")
                            ->orWhere('trainings.funding_source', 'like', "%{$search}%")
                            ->orWhere('trainings.district', 'like', "%{$search}%")
                            ->orWhereExists(function ($sub) use ($search) {
                                $sub->select(DB::raw(1))
                                    ->from('provinces as pr')
                                    ->whereColumn('pr.id', 'trainings.province_id')
                                    ->where('pr.name', 'like', "%{$search}%");
                            })
                            ->orWhereHas(
                                'category',
                                function ($categoryQuery) use ($search) {
                                    $categoryQuery->where('name', 'like', "%{$search}%");
                                }
                            );
                    });
                }
            )

            /*
             * Filter tahun.
             */
            ->when(
                $year !== '',
                fn ($query) => $query->whereYear('trainings.start_date', (int) $year)
            )

            /*
             * Filter nama pelatihan.
             */
            ->when(
                $trainingName !== '',
                fn ($query) => $query->whereRaw('TRIM(trainings.name) = ?', [$trainingName])
            )

            /*
             * Filter provinsi pelatihan.
             */
            ->when(
                $province !== '',
                function ($query) use ($province) {
                    $query->whereExists(function ($sub) use ($province) {
                        $sub->select(DB::raw(1))
                            ->from('provinces as pr')
                            ->whereColumn('pr.id', 'trainings.province_id')
                            ->where('pr.name', $province);
                    });
                }
            )

            /*
             * Filter kabupaten/kota pelatihan.
             *
             * "-" berarti pelatihan tanpa kabupaten/kota
             * (NULL, kosong, atau tanda strip).
             */
            ->when(
                $district !== '',
                function ($query) use ($district) {
                    if ($district === '-') {
                        $query->where(function ($q) {
                            $q->whereNull('trainings.district')
                                ->orWhereRaw("TRIM(trainings.district) IN ('', '-')");
                        });
                    } else {
                        $query->whereRaw(
                            'LOWER(TRIM(trainings.district)) = LOWER(?)',
                            [$district]
                        );
                    }
                }
            )

            /*
             * Filter bentuk pelatihan.
             *
             * "-" berarti bentuk pelatihan belum diisi.
             */
            ->when(
                $trainingForm !== '',
                function ($query) use ($trainingForm) {
                    if ($trainingForm === '-') {
                        $query->where(function ($q) {
                            $q->whereNull('trainings.training_form')
                                ->orWhereRaw("TRIM(trainings.training_form) IN ('', '-')");
                        });
                    } else {
                        /*
                         * Spasi diabaikan: "Kerjasama" = "Kerja Sama".
                         */
                        $query->whereRaw(
                            "LOWER(REPLACE(TRIM(trainings.training_form), ' ', '')) = LOWER(REPLACE(?, ' ', ''))",
                            [$trainingForm]
                        );
                    }
                }
            )

            /*
             * Filter sumber dana.
             */
            ->when(
                $fundingSource !== '',
                fn ($query) => $query->whereRaw('TRIM(trainings.funding_source) = ?', [$fundingSource])
            )

            ->orderByDesc('trainings.start_date')
            ->orderByDesc('trainings.id')
            ->paginate(10)
            ->withQueryString();

        return view('trainings.index', compact(
            'trainings',
            'search',
            'year',
            'years',
            'trainingName',
            'trainingNames',
            'province',
            'provinces',
            'district',
            'districts',
            'trainingForm',
            'trainingForms',
            'fundingSource',
            'fundingSources'
        ));
    }

    /**
     * Mengambil pilihan filter berdasarkan data pelatihan.
     *
     * Kabupaten/kota diambil langsung dari trainings.district
     * (tidak lagi bergantung pada join ke Master Data),
     * sehingga pelatihan tanpa kabupaten/kota tetap bisa
     * difilter melalui pilihan "-".
     */
    private function filterValues(string $field, array $filters)
    {
        if (!in_array($field, [
            'training_name',
            'province',
            'district',
            'training_form',
            'funding_source',
        ], true)) {
            return collect();
        }

        $position = array_search($field, self::FILTER_ORDER, true);

        /*
         * Hanya filter yang posisinya sebelum filter ini.
         */
        $scope = [];

        foreach (array_slice(self::FILTER_ORDER, 0, $position) as $key) {
            $value = trim((string) ($filters[$key] ?? ''));

            if ($value !== '') {
                $scope[$key] = $value;
            }
        }

        $query = DB::table('trainings as t');

        /*
         * Join provinsi bila diperlukan.
         */
        if ($field === 'province' || isset($scope['province'])) {
            $query->join('provinces as pr', 'pr.id', '=', 't.province_id');
        }

        if (isset($scope['year'])) {
            $query->whereYear('t.start_date', (int) $scope['year']);
        }

        if (isset($scope['training_name'])) {
            $query->whereRaw('TRIM(t.name) = ?', [$scope['training_name']]);
        }

        if (isset($scope['province'])) {
            $query->where('pr.name', $scope['province']);
        }

        if (isset($scope['district'])) {
            if ($scope['district'] === '-') {
                $query->whereRaw(self::DISTRICT_EXPR . " = '-'");
            } else {
                $query->whereRaw(
                    'LOWER(' . self::DISTRICT_EXPR . ') = LOWER(?)',
                    [$scope['district']]
                );
            }
        }

        if (isset($scope['training_form'])) {
            if ($scope['training_form'] === '-') {
                $query->whereRaw(self::FORM_EXPR . " = '-'");
            } else {
                $query->whereRaw(
                    "LOWER(REPLACE(" . self::FORM_EXPR . ", ' ', '')) = LOWER(REPLACE(?, ' ', ''))",
                    [$scope['training_form']]
                );
            }
        }

        $columns = [
            'training_name' => 'TRIM(t.name)',
            'province' => 'TRIM(pr.name)',
            'district' => self::DISTRICT_EXPR,
            'training_form' => self::FORM_EXPR,
            'funding_source' => 'TRIM(t.funding_source)',
        ];

        $column = $columns[$field];

        return $query
            ->whereRaw("{$column} IS NOT NULL")
            ->whereRaw("{$column} != ''")
            ->selectRaw("{$column} AS name")
            ->distinct()
            ->orderBy('name')
            ->pluck('name')
            ->values();
    }

    /**
     * Mengambil parameter filter daftar pelatihan.
     */
    private function listQuery(Request $request): array
    {
        return array_filter(
            $request->only(self::LIST_FILTERS),
            fn ($value) => $value !== null && $value !== ''
        );
    }

    /**
     * Mengubah nilai kosong atau tanda strip menjadi null.
     */
    private function emptyIfDash(?string $value): ?string
    {
        $value = trim((string) $value);

        return ($value === '' || preg_match('/^[\-–—]+$/u', $value))
            ? null
            : $value;
    }

    /**
     * Menyeragamkan penulisan bentuk pelatihan.
     * "kerjasama", "KERJA SAMA" menjadi "Kerja Sama";
     * "mandiri" menjadi "Mandiri".
     */
    private function canonicalForm(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        $key = str_replace(' ', '', mb_strtolower($value));

        return match ($key) {
            'kerjasama' => 'Kerja Sama',
            'mandiri' => 'Mandiri',
            default => $value === '' ? null : $value,
        };
    }

    /**
     * Memastikan kabupaten/kota yang diisi benar-benar
     * tersedia di Master Data dan sesuai provinsinya.
     * Kabupaten/kota kosong dibolehkan.
     */
    private function validateTrainingDistrict(
        ?int $provinceId,
        ?string $districtName
    ): void {
        if (blank($districtName)) {
            return;
        }

        if (!$provinceId) {
            throw ValidationException::withMessages([
                'province_id' => 'Pilih provinsi pelatihan terlebih dahulu.',
            ]);
        }

        $exists = District::query()
            ->where('province_id', $provinceId)
            ->where('is_active', true)
            ->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [trim($districtName)])
            ->exists();

        if (!$exists) {
            throw ValidationException::withMessages([
                'district' => 'Kabupaten/kota tidak ditemukan pada Master Data untuk provinsi yang dipilih. Periksa data wilayah melalui Super Admin.',
            ]);
        }
    }

    /**
     * Menampilkan detail pelatihan dan daftar peserta.
     */
    public function show(Request $request, Training $training)
    {
        $training->load([
            'category',
        ]);

        /*
         * Provinsi PELATIHAN diambil langsung dari tabel provinces
         * lewat trainings.province_id, tanpa bergantung pada relasi
         * model. Ini berbeda dari provinsi asal peserta
         * (participants.province) pada tabel peserta.
         */
        $trainingProvince = $training->province_id
            ? DB::table('provinces')
                ->where('id', $training->province_id)
                ->value('name')
            : null;

        $search = trim((string) $request->input('search', ''));

        $participantQuery = DB::table('training_histories as th')
            ->join('participants as p', 'p.id', '=', 'th.participant_id')
            ->where('th.training_id', $training->id)
            ->select([
                'th.id as history_id',
                'th.certificate_number',
                'th.status as participation_status',
                'th.notes as history_notes',

                'p.id as participant_id',
                'p.nip',
                'p.nik',
                'p.name as participant_name',
                'p.gender',
                'p.institution',
                'p.unit',
                'p.district as participant_district',
                'p.province',
                'p.position',
                'p.profession',
                'p.email',
                'p.phone',
                'p.rank',
            ])
            ->when(
                $search !== '',
                function ($query) use ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('p.name', 'like', "%{$search}%")
                            ->orWhere('p.nip', 'like', "%{$search}%")
                            ->orWhere('p.nik', 'like', "%{$search}%")
                            ->orWhere('p.institution', 'like', "%{$search}%")
                            ->orWhere('p.unit', 'like', "%{$search}%")
                            ->orWhere('p.profession', 'like', "%{$search}%")
                            ->orWhere('p.position', 'like', "%{$search}%")
                            ->orWhere('p.district', 'like', "%{$search}%")
                            ->orWhere('p.province', 'like', "%{$search}%")
                            ->orWhere('th.certificate_number', 'like', "%{$search}%");
                    });
                }
            );

        $totalParticipants = DB::table('training_histories')
            ->where('training_id', $training->id)
            ->count();

        $participants = $participantQuery
            ->orderBy('p.name')
            ->paginate(15)
            ->withQueryString();

        return view('trainings.show', compact(
            'training',
            'trainingProvince',
            'participants',
            'totalParticipants',
            'search'
        ));
    }

    /**
     * Menampilkan form tambah pelatihan.
     */
    public function create()
    {
        $categories = TrainingCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $fundingSources = FundingSource::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $districts = District::query()
            ->with('province')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $provinces = Province::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('trainings.create', compact(
            'categories',
            'fundingSources',
            'districts',
            'provinces'
        ));
    }

    /**
     * Menyimpan data pelatihan baru.
     */
    public function store(Request $request)
    {
        /*
         * Kabupaten/kota "-" disimpan sebagai kosong.
         */
        $request->merge([
            'district' => $this->emptyIfDash($request->input('district')),
            'training_form' => $this->canonicalForm(
                $this->emptyIfDash($request->input('training_form'))
            ),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'training_form' => ['nullable', 'string', 'max:255'],
            'institution' => ['nullable', 'string', 'max:255'],
            'training_category_id' => ['required', 'integer', 'exists:training_categories,id'],
            'province_id' => ['nullable', 'integer', 'exists:provinces,id'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'funding_source' => ['nullable', 'string', 'max:255'],
            'organizer' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'jpl' => ['nullable', 'integer', 'min:0'],
            'district' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ], [
            'name.required' => 'Nama pelatihan wajib diisi.',
            'training_category_id.required' => 'Kategori pelatihan wajib dipilih.',
            'training_category_id.exists' => 'Kategori pelatihan tidak ditemukan.',
            'province_id.exists' => 'Provinsi pelatihan tidak ditemukan.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'jpl.integer' => 'JPL harus berupa angka.',
            'jpl.min' => 'JPL tidak boleh kurang dari 0.',
        ]);

        $this->validateTrainingDistrict(
            isset($validated['province_id'])
                ? (int) $validated['province_id']
                : null,
            $validated['district'] ?? null
        );

        $validated['duration_days'] = $this->calculateDuration(
            $validated['start_date'],
            $validated['end_date'] ?? null
        );

        Training::create($validated);

        return redirect()
            ->route('trainings.index')
            ->with('success', 'Data pelatihan berhasil ditambahkan.');
    }

    /**
     * Menampilkan form edit pelatihan.
     */
    public function edit(Training $training)
    {
        $categories = TrainingCategory::query()
            ->where(function ($query) use ($training) {
                $query->where('is_active', true);

                if ($training->training_category_id) {
                    $query->orWhere('id', $training->training_category_id);
                }
            })
            ->orderBy('name')
            ->get();

        $fundingSources = FundingSource::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $districts = District::query()
            ->with('province')
            ->where(function ($query) use ($training) {
                $query->where('is_active', true);

                if ($training->district && $training->province_id) {
                    $query->orWhere(function ($sub) use ($training) {
                        $sub->where('name', $training->district)
                            ->where('province_id', $training->province_id);
                    });
                }
            })
            ->orderBy('name')
            ->get();

        $provinces = Province::query()
            ->where(function ($query) use ($training) {
                $query->where('is_active', true);

                if ($training->province_id) {
                    $query->orWhere('id', $training->province_id);
                }
            })
            ->orderBy('name')
            ->get();

        return view('trainings.edit', compact(
            'training',
            'categories',
            'fundingSources',
            'districts',
            'provinces'
        ));
    }

    /**
     * Memperbarui data pelatihan.
     */
    public function update(Request $request, Training $training)
    {
        /*
         * Kabupaten/kota "-" disimpan sebagai kosong.
         */
        $request->merge([
            'district' => $this->emptyIfDash($request->input('district')),
            'training_form' => $this->canonicalForm(
                $this->emptyIfDash($request->input('training_form'))
            ),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'training_form' => ['nullable', 'string', 'max:255'],
            'institution' => ['nullable', 'string', 'max:255'],
            'training_category_id' => ['required', 'integer', 'exists:training_categories,id'],
            'province_id' => ['nullable', 'integer', 'exists:provinces,id'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'funding_source' => ['nullable', 'string', 'max:255'],
            'organizer' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'jpl' => ['nullable', 'integer', 'min:0'],
            'district' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'duration_manual' => ['nullable', 'integer', 'min:0', 'max:365'],
            'duration_note' => ['nullable', 'string', 'max:255'],
        ], [
            'name.required' => 'Nama pelatihan wajib diisi.',
            'training_category_id.required' => 'Kategori pelatihan wajib dipilih.',
            'training_category_id.exists' => 'Kategori pelatihan tidak ditemukan.',
            'province_id.exists' => 'Provinsi pelatihan tidak ditemukan.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'jpl.integer' => 'JPL harus berupa angka.',
            'jpl.min' => 'JPL tidak boleh kurang dari 0.',
            'duration_manual.integer' => 'Durasi harus berupa angka bulat.',
            'duration_manual.min' => 'Durasi tidak boleh kurang dari 0 hari.',
            'duration_manual.max' => 'Durasi tidak boleh lebih dari 365 hari.',
        ]);

        $this->validateTrainingDistrict(
            isset($validated['province_id'])
                ? (int) $validated['province_id']
                : null,
            $validated['district'] ?? null
        );

        /*
         * Membandingkan tanggal lama dan baru.
         */
        $newStart = Carbon::parse($validated['start_date']);

        $newEnd = !empty($validated['end_date'])
            ? Carbon::parse($validated['end_date'])
            : null;

        $oldStart = $training->start_date
            ? Carbon::parse($training->start_date)
            : null;

        $oldEnd = $training->end_date
            ? Carbon::parse($training->end_date)
            : null;

        $startChanged = !$oldStart || !$oldStart->isSameDay($newStart);

        $endChanged = (
            $oldEnd?->toDateString() !== $newEnd?->toDateString()
        );

        if (
            $startChanged ||
            $endChanged ||
            $training->duration_days === null
        ) {
            $validated['duration_days'] = $this->calculateDuration(
                $validated['start_date'],
                $validated['end_date'] ?? null
            );
        }

        $baseDuration = $validated['duration_days']
            ?? $training->duration_days;

        $manual = $request->filled('duration_manual')
            ? (int) $request->input('duration_manual')
            : null;

        $note = $request->input('duration_note');

        unset(
            $validated['duration_manual'],
            $validated['duration_note']
        );

        if ($manual !== null && $manual === (int) $baseDuration) {
            $manual = null;
        }

        if ($manual !== null) {
            $validated['duration_manual'] = $manual;

            $validated['duration_note'] = filled($note) ? $note : null;

            if ($manual !== $training->duration_manual) {
                $validated['duration_adjusted_at'] = now();
                $validated['duration_adjusted_by'] = auth()->id();
            }
        } else {
            $validated['duration_manual'] = null;
            $validated['duration_note'] = null;
            $validated['duration_adjusted_at'] = null;
            $validated['duration_adjusted_by'] = null;
        }

        $training->update($validated);

        return redirect()
            ->route('trainings.index', $this->listQuery($request))
            ->with('success', 'Data pelatihan berhasil diperbarui.');
    }

    /**
     * Menghitung durasi pelatihan dalam hari.
     */
    private function calculateDuration(
        string $startDate,
        ?string $endDate
    ): int {
        if (!$endDate) {
            return 0;
        }

        return (int) Carbon::parse($startDate)
            ->diffInDays(Carbon::parse($endDate)) + 1;
    }

    /**
     * Menghapus pelatihan beserta riwayat peserta.
     *
     * Peserta yang masih memiliki riwayat pelatihan lain
     * tetap dipertahankan.
     */
    public function destroy(Request $request, Training $training)
    {
        $trainingName = $training->name;

        $deletedHistories = 0;
        $deletedParticipants = 0;
        $deletedUsers = 0;

        try {
            DB::transaction(function () use (
                $training,
                &$deletedHistories,
                &$deletedParticipants,
                &$deletedUsers
            ) {
                $participantIds = DB::table('training_histories')
                    ->where('training_id', $training->id)
                    ->distinct()
                    ->pluck('participant_id');

                $deletedHistories = $training->histories()->delete();

                $orphanParticipants = Participant::query()
                    ->whereIn('id', $participantIds)
                    ->whereDoesntHave('histories')
                    ->get(['id', 'user_id']);

                $userIds = $orphanParticipants
                    ->pluck('user_id')
                    ->filter()
                    ->unique()
                    ->values();

                foreach ($orphanParticipants as $participant) {
                    $participant->delete();

                    $deletedParticipants++;
                }

                if ($userIds->isNotEmpty()) {
                    $deletedUsers = User::query()
                        ->whereIn('id', $userIds)
                        ->delete();
                }

                $training->delete();
            });
        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('trainings.index', $this->listQuery($request))
                ->with(
                    'error',
                    'Pelatihan gagal dihapus. Tidak ada data yang berubah, silakan coba lagi.'
                );
        }

        $message = "Pelatihan \"{$trainingName}\" berhasil dihapus. ";

        $message .= "{$deletedHistories} riwayat peserta pada pelatihan tersebut dihapus. ";

        if ($deletedParticipants > 0) {
            $message .= "{$deletedParticipants} peserta yang tidak memiliki riwayat pelatihan lain juga dihapus.";
        } else {
            $message .= "Data peserta yang masih mengikuti pelatihan lain tetap dipertahankan.";
        }

        return redirect()
            ->route('trainings.index', $this->listQuery($request))
            ->with('success', $message);
    }

    /**
     * Mengunduh template Excel resmi ARTA.
     */
    public function downloadTemplate()
    {
        $path = storage_path('app/templates/' . self::TEMPLATE_FILE);

        if (!is_file($path)) {
            abort(
                404,
                'File ' . self::TEMPLATE_FILE . ' tidak ditemukan. '
                . 'Letakkan file di folder storage/app/templates.'
            );
        }

        return response()->download(
            $path,
            self::TEMPLATE_FILE,
            [
                'Content-Type' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]
        );
    }
}