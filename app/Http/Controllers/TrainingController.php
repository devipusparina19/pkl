<?php

namespace App\Http\Controllers;

use App\Models\Training;
use App\Models\TrainingYear;
use App\Models\TrainingCategory;
use App\Models\FundingSource;
use App\Models\District;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Throwable;

class TrainingController extends Controller
{
    /**
     * Nama file template Excel resmi ARTA.
     * File fisiknya harus ada di: storage/app/templates/Template_Arta.xlsx
     * (huruf besar/kecil harus sama persis di server Linux).
     */
    private const TEMPLATE_FILE = 'Template_Arta.xlsx';

    /**
     * Parameter filter daftar pelatihan yang dipertahankan
     * saat kembali ke halaman daftar (setelah edit / hapus).
     */
    private const LIST_FILTERS = [
        'search',
        'year',
        'training_name',
        'province',
        'district',
        'funding_source',
    ];

    /**
     * Urutan keterikatan filter daftar pelatihan.
     * Filter di kiri mengikat filter di kanan; filter boleh dilewati.
     */
    private const FILTER_ORDER = [
        'year',
        'training_name',
        'province',
        'district',
        'funding_source',
    ];

    /**
     * Menampilkan daftar pelatihan, pencarian, dan filter berantai.
     *
     * Urutan keterikatan: Tahun > Nama Pelatihan > Provinsi > Kab/Kota > Sumber Dana.
     * Opsi tiap dropdown hanya berisi nilai yang ada datanya sesuai filter di sebelah kirinya.
     * Pilihan yang tidak valid lagi (mis. setelah provinsi diganti) dikosongkan otomatis.
     *
     * Provinsi dan Kab/Kota mengacu pada asal peserta (participants)
     * pada pelatihan tersebut, sama dengan Dashboard Publik dan Laporan.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $year = $request->input('year', '');

        $trainingName = trim((string) $request->input('training_name', ''));
        $province = trim((string) $request->input('province', ''));
        $district = trim((string) $request->input('district', ''));
        $fundingSource = trim((string) $request->input('funding_source', ''));

        // Mengambil tahun aktif dari Master Data.
        $years = TrainingYear::query()
            ->where('is_active', true)
            ->orderByDesc('year')
            ->pluck('year');

        // Opsi bertingkat + bersihkan pilihan yang tidak valid.
        $filters = [
            'year'           => ($year !== '' && ctype_digit((string) $year)) ? (int) $year : '',
            'training_name'  => $trainingName,
            'province'       => $province,
            'district'       => $district,
            'funding_source' => $fundingSource,
        ];

        $options = [];

        foreach (['training_name', 'province', 'district', 'funding_source'] as $field) {
            $options[$field] = $this->filterValues($field, $filters);

            $current = trim((string) ($filters[$field] ?? ''));

            if ($current !== '' && !$options[$field]->contains($current)) {
                $filters[$field] = '';
            }
        }

        $trainingName = $filters['training_name'];
        $province = $filters['province'];
        $district = $filters['district'];
        $fundingSource = $filters['funding_source'];

        $trainingNames = $options['training_name'];
        $provinces = $options['province'];
        $districts = $options['district'];
        $fundingSources = $options['funding_source'];

        // Mengambil data pelatihan.
        $trainings = Training::query()
            ->with('category')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('organizer', 'like', "%{$search}%")
                        ->orWhere('batch_number', 'like', "%{$search}%")
                        ->orWhere('funding_source', 'like', "%{$search}%")
                        ->orWhere('district', 'like', "%{$search}%")
                        ->orWhereHas('category', function ($categoryQuery) use ($search) {
                            $categoryQuery->where(
                                'name',
                                'like',
                                "%{$search}%"
                            );
                        });
                });
            })
            ->when(
                $year !== '' && ctype_digit((string) $year),
                function ($query) use ($year) {
                    $query->whereYear('start_date', (int) $year);
                }
            )
            ->when($trainingName !== '', function ($query) use ($trainingName) {
                $query->whereRaw('TRIM(name) = ?', [$trainingName]);
            })
            ->when($fundingSource !== '', function ($query) use ($fundingSource) {
                $query->whereRaw('TRIM(funding_source) = ?', [$fundingSource]);
            })
            ->when(
                $province !== '' || $district !== '',
                function ($query) use ($province, $district) {
                    // Pelatihan yang punya peserta dari provinsi / kab/kota terpilih.
                    $query->whereExists(function ($sub) use ($province, $district) {
                        $sub->select(DB::raw(1))
                            ->from('training_histories as th')
                            ->join('participants as p', 'p.id', '=', 'th.participant_id')
                            ->whereColumn('th.training_id', 'trainings.id')
                            ->when(
                                $province !== '',
                                fn ($q) => $q->whereRaw('TRIM(p.province) = ?', [$province])
                            )
                            ->when(
                                $district !== '',
                                fn ($q) => $q->whereRaw('TRIM(p.district) = ?', [$district])
                            );
                    });
                }
            )
            ->orderByDesc('start_date')
            ->orderByDesc('id')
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
            'fundingSource',
            'fundingSources'
        ));
    }

    /**
     * Daftar nilai unik untuk satu filter, dibatasi oleh filter di sebelah kirinya
     * (urutan: tahun > nama pelatihan > provinsi > kab/kota > sumber dana).
     *
     * - Nama pelatihan & sumber dana diambil dari tabel trainings.
     * - Provinsi & kab/kota diambil dari asal peserta pada pelatihan tersebut.
     * - Sumber dana ikut menyempit bila provinsi / kab/kota dipilih, sehingga
     *   kab/kota yang hanya memakai APBD dan APBN hanya menampilkan dua itu.
     */
    private function filterValues(string $field, array $filters)
    {
        $columns = [
            'training_name'  => 'trainings.name',
            'province'       => 'p.province',
            'district'       => 'p.district',
            'funding_source' => 'trainings.funding_source',
        ];

        if (!isset($columns[$field])) {
            return collect();
        }

        $scope = [];
        $position = array_search($field, self::FILTER_ORDER, true);

        foreach (array_slice(self::FILTER_ORDER, 0, $position) as $key) {
            $value = trim((string) ($filters[$key] ?? ''));

            if ($value !== '') {
                $scope[$key] = $value;
            }
        }

        $needParticipants = in_array($field, ['province', 'district'], true)
            || isset($scope['province'])
            || isset($scope['district']);

        $query = DB::table('trainings');

        if ($needParticipants) {
            $query
                ->join('training_histories as th', 'th.training_id', '=', 'trainings.id')
                ->join('participants as p', 'p.id', '=', 'th.participant_id');
        }

        if (isset($scope['year'])) {
            $query->whereYear('trainings.start_date', (int) $scope['year']);
        }

        if (isset($scope['training_name'])) {
            $query->whereRaw('TRIM(trainings.name) = ?', [$scope['training_name']]);
        }

        if (isset($scope['province'])) {
            $query->whereRaw('TRIM(p.province) = ?', [$scope['province']]);
        }

        if (isset($scope['district'])) {
            $query->whereRaw('TRIM(p.district) = ?', [$scope['district']]);
        }

        $column = $columns[$field];

        return $query
            ->whereNotNull($column)
            ->whereRaw("TRIM({$column}) != ''")
            ->selectRaw("TRIM({$column}) AS name")
            ->distinct()
            ->orderBy('name')
            ->pluck('name')
            ->values();
    }

    /**
     * Parameter filter daftar yang sedang aktif (untuk redirect).
     */
    private function listQuery(Request $request): array
    {
        return array_filter(
            $request->only(self::LIST_FILTERS),
            fn ($value) => $value !== null && $value !== ''
        );
    }

    /**
     * Menampilkan detail pelatihan dan daftar peserta.
     */
    public function show(Request $request, Training $training)
    {
        // Memuat kategori pelatihan.
        $training->load('category');

        $search = trim((string) $request->input('search', ''));

        // Mengambil daftar peserta berdasarkan training_histories.
        // Relasi:
        // training_histories.training_id -> trainings.id
        // training_histories.participant_id -> participants.id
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
            ->when($search !== '', function ($query) use ($search) {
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
            });

        // Jumlah seluruh peserta pada pelatihan ini.
        $totalParticipants = DB::table('training_histories')
            ->where('training_id', $training->id)
            ->count();

        // Daftar peserta dengan pagination.
        $participants = $participantQuery
            ->orderBy('p.name')
            ->paginate(15)
            ->withQueryString();

        return view('trainings.show', compact(
            'training',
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
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('trainings.create', compact(
            'categories',
            'fundingSources',
            'districts'
        ));
    }

    /**
     * Menyimpan data pelatihan baru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'training_category_id' => [
                'required',
                'integer',
                'exists:training_categories,id',
            ],
            'batch_number' => [
                'nullable',
                'string',
                'max:100',
            ],
            'funding_source' => [
                'nullable',
                'string',
                'max:255',
            ],
            'organizer' => [
                'nullable',
                'string',
                'max:255',
            ],
            'start_date' => [
                'required',
                'date',
            ],
            'end_date' => [
                'nullable',
                'date',
                'after_or_equal:start_date',
            ],
            'jpl' => [
                'nullable',
                'integer',
                'min:0',
            ],
            'district' => [
                'nullable',
                'string',
                'max:255',
            ],
            'description' => [
                'nullable',
                'string',
            ],
        ], [
            'name.required' => 'Nama pelatihan wajib diisi.',
            'training_category_id.required' => 'Kategori pelatihan wajib dipilih.',
            'training_category_id.exists' => 'Kategori pelatihan tidak ditemukan.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'jpl.integer' => 'JPL harus berupa angka.',
            'jpl.min' => 'JPL tidak boleh kurang dari 0.',
        ]);

        // Menghitung durasi pelatihan secara inklusif.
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
        // Kategori aktif dan kategori yang sedang digunakan.
        $categories = TrainingCategory::query()
            ->where(function ($query) use ($training) {
                $query->where('is_active', true);

                if ($training->training_category_id) {
                    $query->orWhere(
                        'id',
                        $training->training_category_id
                    );
                }
            })
            ->orderBy('name')
            ->get();

        $fundingSources = FundingSource::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $districts = District::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('trainings.edit', compact(
            'training',
            'categories',
            'fundingSources',
            'districts'
        ));
    }

    /**
     * Memperbarui data pelatihan.
     */
    public function update(Request $request, Training $training)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'training_category_id' => [
                'required',
                'integer',
                'exists:training_categories,id',
            ],
            'batch_number' => [
                'nullable',
                'string',
                'max:100',
            ],
            'funding_source' => [
                'nullable',
                'string',
                'max:255',
            ],
            'organizer' => [
                'nullable',
                'string',
                'max:255',
            ],
            'start_date' => [
                'required',
                'date',
            ],
            'end_date' => [
                'nullable',
                'date',
                'after_or_equal:start_date',
            ],
            'jpl' => [
                'nullable',
                'integer',
                'min:0',
            ],
            'district' => [
                'nullable',
                'string',
                'max:255',
            ],
            'description' => [
                'nullable',
                'string',
            ],

            // [BARU] Penyesuaian durasi manual.
            'duration_manual' => [
                'nullable',
                'integer',
                'min:0',
                'max:365',
            ],
            'duration_note' => [
                'nullable',
                'string',
                'max:255',
            ],
        ], [
            'name.required' => 'Nama pelatihan wajib diisi.',
            'training_category_id.required' => 'Kategori pelatihan wajib dipilih.',
            'training_category_id.exists' => 'Kategori pelatihan tidak ditemukan.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'jpl.integer' => 'JPL harus berupa angka.',
            'jpl.min' => 'JPL tidak boleh kurang dari 0.',
            'duration_manual.integer' => 'Durasi harus berupa angka bulat.',
            'duration_manual.min' => 'Durasi tidak boleh kurang dari 0 hari.',
            'duration_manual.max' => 'Durasi tidak boleh lebih dari 365 hari.',
        ]);

        // [DIUBAH] Durasi dari Excel hanya dihitung ulang jika tanggal
        // berubah atau nilainya belum ada. Jika tidak, nilai Excel dibiarkan.
        $newStart = Carbon::parse($validated['start_date']);
        $newEnd = !empty($validated['end_date'])
            ? Carbon::parse($validated['end_date'])
            : null;

        $startChanged = !$training->start_date
            || !$training->start_date->isSameDay($newStart);

        $endChanged = ($training->end_date === null) !== ($newEnd === null)
            || ($newEnd !== null && !$training->end_date->isSameDay($newEnd));

        if ($startChanged || $endChanged || $training->duration_days === null) {
            $validated['duration_days'] = $this->calculateDuration(
                $validated['start_date'],
                $validated['end_date'] ?? null
            );
        }

        // Nilai dasar (Excel / hitungan otomatis) sebagai pembanding.
        $baseDuration = $validated['duration_days'] ?? $training->duration_days;

        // [BARU] Proses durasi manual.
        $manual = $request->filled('duration_manual')
            ? (int) $request->input('duration_manual')
            : null;

        $note = $request->input('duration_note');

        unset($validated['duration_manual'], $validated['duration_note']);

        // Jika sama dengan durasi dasar, anggap tidak ada penyesuaian.
        if ($manual !== null && $manual === (int) $baseDuration) {
            $manual = null;
        }

        if ($manual !== null) {
            $validated['duration_manual'] = $manual;
            $validated['duration_note'] = filled($note) ? $note : null;

            // Catat waktu & admin hanya jika nilainya benar-benar berubah.
            if ($manual !== $training->duration_manual) {
                $validated['duration_adjusted_at'] = now();
                $validated['duration_adjusted_by'] = auth()->id();
            }
        } else {
            // Kembali ke durasi dasar (Excel).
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

        return Carbon::parse($startDate)
            ->diffInDays(Carbon::parse($endDate)) + 1;
    }

    /**
     * Menghapus pelatihan beserta SELURUH riwayat peserta pada pelatihan tersebut.
     *
     * - Hanya baris training_histories milik pelatihan ini yang dihapus.
     * - Data peserta (participants) dan akun pengguna TIDAK disentuh.
     * - Riwayat peserta pada pelatihan lain tetap aman.
     * - Semua dalam satu transaksi: gagal satu, batal semua.
     */
    public function destroy(Request $request, Training $training)
    {
        $trainingName = $training->name;
        $deletedHistories = 0;

        try {
            DB::transaction(function () use ($training, &$deletedHistories) {
                // Hapus dulu riwayat peserta pada pelatihan ini
                // agar tidak terhalang foreign key & tidak ada data yatim.
                $deletedHistories = $training->histories()->delete();

                // Setelah itu hapus pelatihannya.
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

        $message = $deletedHistories > 0
            ? "Pelatihan \"{$trainingName}\" dan {$deletedHistories} riwayat peserta terkait berhasil dihapus."
            : "Pelatihan \"{$trainingName}\" berhasil dihapus.";

        return redirect()
            ->route('trainings.index', $this->listQuery($request))
            ->with('success', $message);
    }

    /**
     * Mengunduh template Excel resmi ARTA (Template_Arta.xlsx).
     * Route: training.download-template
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
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]
        );
    }
}