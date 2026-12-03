<?php

namespace App\Http\Controllers;

use App\Imports\TrainingImport;
use App\Models\District;
use App\Models\FundingSource;
use App\Models\Province;
use App\Models\TrainingCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Throwable;

class ImportController extends Controller
{
    private const ALLOWED_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const TMP_DIR = 'imports/tmp';

    private const TMP_DISK = 'local';

    /*
    |--------------------------------------------------------------------------
    | Halaman Import
    |--------------------------------------------------------------------------
    */

    public function index()
    {
        return view('imports.index', $this->formData());
    }

    /*
    |--------------------------------------------------------------------------
    | Preview Excel
    |--------------------------------------------------------------------------
    */

    public function preview(Request $request)
    {
        $validated = $request->validate(
            array_merge([
                'file' => [
                    'required',
                    'file',
                    'mimes:xlsx,xls,csv',
                    'max:10240',
                ],
            ], $this->commonRules()),
            $this->validationMessages()
        );

        $file = $request->file('file');

        $extension = strtolower($file->getClientOriginalExtension());

        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            $extension = 'xlsx';
        }

        $token = (string) Str::uuid();

        $relativePath = $file->storeAs(
            self::TMP_DIR,
            $token . '.' . $extension,
            self::TMP_DISK
        );

        if (!$relativePath) {
            return back()
                ->withInput($request->except('file'))
                ->withErrors([
                    'file' => 'File tidak dapat disimpan sementara. Silakan unggah kembali.',
                ]);
        }

        try {
            $absolutePath = Storage::disk(self::TMP_DISK)->path($relativePath);

            /*
             * Membaca metadata pelatihan pada baris 2-8.
             */
            $meta = $this->readMetadata($absolutePath);

            $import = $this->makeImport($meta, $validated, true);

            Excel::import($import, $relativePath, self::TMP_DISK);
        } catch (Throwable $e) {
            $this->deleteTempFile($relativePath);

            Log::warning('Pratinjau import Excel ARTA gagal', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return back()
                ->withInput($request->except('file'))
                ->withErrors([
                    'file' => $e->getMessage(),
                ]);
        }

        if ($import->fatal) {
            $this->deleteTempFile($relativePath);

            $messages = collect($this->normalizeImportErrors($import->errors))
                ->pluck('message')
                ->filter()
                ->values()
                ->all();

            return back()
                ->withInput($request->except('file'))
                ->withErrors([
                    'file' => $messages ?: [
                        'File Excel tidak dapat dibaca.',
                    ],
                ]);
        }

        session()->put('import_tmp.' . $token, [
            'path' => $relativePath,
            'name' => $file->getClientOriginalName(),
        ]);

        $errors = $this->normalizeImportErrors($import->errors);

        $districtSummary = $import->districtSummary;

        ksort($districtSummary, SORT_NATURAL | SORT_FLAG_CASE);

        $validRows = collect($import->previewRows)
            ->where('status', 'ok')
            ->count();

        $request->flashExcept('file');

        return view('imports.index', array_merge(
            $this->formData(),
            [
                'preview' => [
                    'token' => $token,
                    'file_name' => $file->getClientOriginalName(),

                    /*
                     * Metadata pelatihan dari Excel.
                     * Bentuk, instansi, penyelenggara, dan
                     * kabupaten/kota yang berisi "-" sudah
                     * dijadikan kosong oleh readMetadata().
                     */
                    'training_name' => $meta['training_name'],
                    'training_form' => $meta['training_form'],
                    'institution' => $meta['institution'],
                    'organizer' => $meta['organizer'],

                    'province' => $meta['province_name'],
                    'province_id' => $meta['province_id'],
                    'training_province' => $meta['province_name'],

                    'training_district' => $meta['training_district'],

                    'start_date' => $meta['start_date'],
                    'end_date' => $meta['end_date'],

                    /*
                     * Ringkasan data peserta.
                     */
                    'total_rows' => $import->processedParticipants,
                    'valid_rows' => $validRows,
                    'invalid_rows' => $import->failedParticipants,
                    'new_rows' => $import->previewNew,
                    'update_rows' => $import->previewUpdate,

                    'empty_district_rows' => $import->emptyDistrictRows,
                    'unrecognized_districts' => $import->unrecognizedDistricts,

                    'district_summary' => $districtSummary,
                    'rows' => $import->previewRows,
                    'errors' => $errors,

                    'params' => [
                        'angkatan' => $validated['angkatan'] ?? '',
                        'sumber_dana' => $validated['sumber_dana'],
                        'training_category_id' => $validated['training_category_id'] ?? '',
                        'jpl' => $validated['jpl'] ?? '',
                    ],
                ],
            ]
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | Simpan Hasil Import
    |--------------------------------------------------------------------------
    */

    public function store(Request $request)
    {
        $validated = $request->validate(
            array_merge([
                'token' => [
                    'required',
                    'string',
                    'regex:/^[0-9a-fA-F\-]{36}$/',
                ],
            ], $this->commonRules()),
            array_merge(
                $this->validationMessages(),
                [
                    'token.required' => 'Sesi pratinjau tidak ditemukan. Unggah ulang file Excel.',
                    'token.regex' => 'Sesi pratinjau tidak valid. Unggah ulang file Excel.',
                ]
            )
        );

        $token = $validated['token'];

        $tmp = session('import_tmp.' . $token);

        if (
            !is_array($tmp) ||
            empty($tmp['path']) ||
            !Storage::disk(self::TMP_DISK)->exists($tmp['path'])
        ) {
            session()->forget('import_tmp.' . $token);

            return redirect()
                ->route('imports.index')
                ->withErrors([
                    'file' => 'Sesi pratinjau sudah berakhir. Unggah ulang file Excel untuk melanjutkan.',
                ]);
        }

        $relativePath = $tmp['path'];

        $originalName = $tmp['name'] ?? basename($relativePath);

        try {
            $absolutePath = Storage::disk(self::TMP_DISK)->path($relativePath);

            /*
             * Baca ulang metadata dari file asli.
             */
            $meta = $this->readMetadata($absolutePath);

            $import = $this->makeImport($meta, $validated, false);

            Excel::import($import, $relativePath, self::TMP_DISK);

            $errors = $this->normalizeImportErrors($import->errors ?? []);

            $createdParticipants = (int) $import->createdParticipants;
            $updatedParticipants = (int) $import->updatedParticipants;
            $createdTrainings = (int) $import->createdTrainings;
            $createdHistories = (int) $import->createdHistories;

            $processedParticipants = (int) $import->processedParticipants;
            $failedRows = (int) $import->failedParticipants;
            $successfulRows = (int) $import->successfulParticipants;

            if ($import->fatal && $successfulRows === 0) {
                $status = 'failed';
            } elseif ($failedRows > 0 && $successfulRows > 0) {
                $status = 'partial';
            } elseif ($failedRows > 0 || $import->fatal) {
                $status = 'failed';
            } else {
                $status = 'success';
            }

            $districtSummary = $import->districtSummary;

            ksort($districtSummary, SORT_NATURAL | SORT_FLAG_CASE);

            Log::info('Import Excel ARTA selesai', [
                'training_name' => $meta['training_name'],
                'training_form' => $meta['training_form'],
                'institution' => $meta['institution'],
                'organizer' => $meta['organizer'],
                'training_province' => $meta['province_name'],
                'training_district' => $meta['training_district'],
                'start_date' => $meta['start_date'],
                'end_date' => $meta['end_date'],

                'created_participants' => $createdParticipants,
                'updated_participants' => $updatedParticipants,
                'processed_participants' => $processedParticipants,
                'successful_rows' => $successfulRows,
                'failed_rows' => $failedRows,
                'created_trainings' => $createdTrainings,
                'created_histories' => $createdHistories,

                'district_summary' => $districtSummary,
                'errors' => $errors,
            ]);

            return redirect()
                ->route('imports.index')
                ->with('import_result', [
                    'status' => $status,

                    'created_participants' => $createdParticipants,
                    'updated_participants' => $updatedParticipants,
                    'processed_participants' => $processedParticipants,
                    'successful_rows' => $successfulRows,
                    'failed_rows' => $failedRows,
                    'created_trainings' => $createdTrainings,
                    'created_histories' => $createdHistories,

                    'district_summary' => $districtSummary,
                    'errors' => $errors,

                    'training_name' => $meta['training_name'],
                    'training_form' => $meta['training_form'],
                    'institution' => $meta['institution'],
                    'organizer' => $meta['organizer'],

                    'training_province' => $meta['province_name'],
                    'training_district' => $meta['training_district'],

                    'start_date' => $meta['start_date'],
                    'end_date' => $meta['end_date'],

                    'file_name' => $originalName,
                ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Import Excel ARTA gagal', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()
                ->route('imports.index')
                ->withInput()
                ->with('import_result', [
                    'status' => 'failed',

                    'created_participants' => 0,
                    'updated_participants' => 0,
                    'processed_participants' => 0,
                    'successful_rows' => 0,
                    'failed_rows' => 0,
                    'created_trainings' => 0,
                    'created_histories' => 0,

                    'district_summary' => [],

                    'errors' => [
                        [
                            'row' => '-',
                            'name' => '-',
                            'column' => 'File / Metadata Pelatihan',
                            'message' => $e->getMessage(),
                            'value' => '',
                        ],
                    ],

                    'training_name' => null,
                    'file_name' => $originalName,
                ]);
        } finally {
            $this->deleteTempFile($relativePath);

            session()->forget('import_tmp.' . $token);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Batalkan Preview
    |--------------------------------------------------------------------------
    */

    public function cancel(Request $request)
    {
        $token = (string) $request->input('token', '');

        if (preg_match('/^[0-9a-fA-F\-]{36}$/', $token)) {
            $tmp = session('import_tmp.' . $token);

            if (is_array($tmp) && !empty($tmp['path'])) {
                $this->deleteTempFile($tmp['path']);
            }

            session()->forget('import_tmp.' . $token);
        }

        return redirect()->route('imports.index');
    }

    /*
    |--------------------------------------------------------------------------
    | Data Form dan Validasi
    |--------------------------------------------------------------------------
    */

    private function formData(): array
    {
        $fundingSources = FundingSource::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $categories = TrainingCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return compact('fundingSources', 'categories');
    }

    private function commonRules(): array
    {
        return [
            'angkatan' => ['nullable', 'string', 'max:100'],

            'sumber_dana' => [
                'required',
                'string',
                'max:255',
                Rule::exists('funding_sources', 'name')
                    ->where('is_active', true),
            ],

            'training_category_id' => [
                'nullable',
                'integer',
                Rule::exists('training_categories', 'id')
                    ->where('is_active', true),
            ],

            'jpl' => ['nullable', 'integer', 'min:0'],
        ];
    }

    private function validationMessages(): array
    {
        return [
            'file.required' => 'Silakan pilih file Excel.',
            'file.mimes' => 'File harus berformat XLSX, XLS, atau CSV.',
            'file.max' => 'Ukuran file maksimal 10 MB.',

            'sumber_dana.required' => 'Sumber dana wajib dipilih.',
            'sumber_dana.exists' => 'Sumber dana tidak valid atau tidak aktif.',

            'training_category_id.exists' => 'Kategori pelatihan tidak valid atau tidak aktif.',

            'jpl.integer' => 'JPL harus berupa angka.',
            'jpl.min' => 'JPL tidak boleh kurang dari 0.',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Membuat Object TrainingImport
    |--------------------------------------------------------------------------
    */

    private function makeImport(
        array $meta,
        array $validated,
        bool $dryRun
    ): TrainingImport {
        return new TrainingImport(
            batchNumber: trim((string) ($validated['angkatan'] ?? '')),

            fundingSource: trim((string) $validated['sumber_dana']),

            trainingName: (string) ($meta['training_name'] ?? ''),

            provinceId: !empty($meta['province_id'])
                ? (int) $meta['province_id']
                : null,

            provinceName: (string) ($meta['province_name'] ?? ''),

            facilitation: '',

            organizer: (string) ($meta['organizer'] ?? ''),

            startDate: $meta['start_date'] ?? null,

            endDate: $meta['end_date'] ?? null,

            trainingCategoryId: !empty($validated['training_category_id'])
                ? (int) $validated['training_category_id']
                : null,

            jpl: isset($validated['jpl']) && $validated['jpl'] !== ''
                ? (int) $validated['jpl']
                : null,

            dryRun: $dryRun,

            trainingForm: (string) ($meta['training_form'] ?? ''),

            institution: (string) ($meta['institution'] ?? ''),

            trainingDistrict: (string) ($meta['training_district'] ?? ''),
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Membaca Metadata Excel Baris 2-8
    |--------------------------------------------------------------------------
    |
    | Baris 2 : Nama pelatihan
    | Baris 3 : Bentuk pelatihan
    | Baris 4 : Instansi pelatihan
    | Baris 5 : Penyelenggara pelatihan
    | Baris 6 : Provinsi pelatihan
    | Baris 7 : Kabupaten/Kota pelatihan
    | Baris 8 : Tanggal mulai dan selesai
    |
    | Baris 3, 4, 5, dan 7 yang hanya berisi tanda strip ("-")
    | disimpan sebagai kosong, sehingga pelatihan tersebut
    | muncul pada filter "-" di Data Pelatihan.
    |
    */

    private function readMetadata(string $absolutePath): array
    {
        $spreadsheet = null;

        try {
            $spreadsheet = IOFactory::load($absolutePath);

            $sheet = $spreadsheet->getActiveSheet();

            Log::info('Isi baris metadata Excel ARTA', $this->dumpRows($sheet));

            $trainingName = $this->readMetadataRow(
                $sheet,
                2,
                [
                    'nama pelatihan',
                    'judul pelatihan',
                    'nama kegiatan',
                ]
            );

            if ($trainingName === '') {
                throw new \RuntimeException(
                    'Nama pelatihan tidak ditemukan pada baris 2 Excel.'
                );
            }

            /*
             * Baris 3: Bentuk pelatihan (wajib Kerja Sama atau Mandiri).
             */
            $trainingForm = $this->readTrainingForm($sheet);

            /*
             * Instansi pelatihan, bukan instansi peserta.
             */
            $institution = $this->readMetadataRow(
                $sheet,
                4,
                [
                    'instansi pelatihan',
                    'instansi penyelenggara',
                    'instansi',
                    'institusi',
                    'unit kerja',
                ]
            );

            $organizer = $this->readMetadataRow(
                $sheet,
                5,
                [
                    'penyelenggara pelatihan',
                    'penyelenggara',
                    'organizer',
                ]
            );

            $provinceRaw = $this->readMetadataRow(
                $sheet,
                6,
                [
                    'provinsi pelatihan',
                    'provinsi penyelenggara',
                    'provinsi',
                ]
            );

            if ($provinceRaw === '') {
                throw new \RuntimeException(
                    'Provinsi pelatihan tidak ditemukan pada baris 6 Excel.'
                );
            }

            $provinceName = $this->cleanRegionName($provinceRaw, 'province');

            $provinceKey = $this->normalizeText($provinceName);

            $province = Province::query()
                ->where('is_active', true)
                ->get(['id', 'name'])
                ->first(function ($item) use ($provinceKey) {
                    return $this->normalizeText($item->name) === $provinceKey;
                });

            if (!$province) {
                throw new \RuntimeException(
                    'Provinsi pelatihan "' . $provinceRaw .
                    '" pada baris 6 tidak ditemukan atau tidak aktif di Master Data Provinsi. ' .
                    'Periksa penulisan nama provinsi atau aktifkan data provinsi tersebut.'
                );
            }

            /*
             * Kabupaten/Kota lokasi pelatihan (boleh kosong atau "-").
             */
            $trainingDistrict = $this->readMetadataRow(
                $sheet,
                7,
                [
                    'kabupaten kota pelatihan',
                    'kabupaten kota lokasi pelatihan',
                    'kab kota pelatihan',
                    'lokasi pelatihan',
                    'tempat pelatihan',
                    'kabupaten kota',
                    'kab kota',
                    'kabupaten',
                    'kota',
                ]
            );

            $trainingDistrict = $this->cleanRegionName(
                $trainingDistrict,
                'district'
            );

            /*
             * Kabupaten/kota baris 7 harus terdaftar di Master Data
             * (Super Admin) untuk provinsi pelatihan yang sama.
             * Nilai kosong atau "-" dibolehkan.
             */
            $trainingDistrict = $this->resolveTrainingDistrict(
                (int) $province->id,
                (string) $province->name,
                $this->emptyIfDash($trainingDistrict)
            );

            $dateText = $this->readMetadataRow(
                $sheet,
                8,
                [
                    'tanggal pelaksanaan',
                    'tanggal pelatihan',
                    'tanggal mulai dan selesai',
                    'tanggal mulai',
                    'waktu pelaksanaan',
                    'tanggal',
                ]
            );

            [$startDate, $endDate] = $this->parseDateRange($dateText);

            return [
                'training_name' => trim($trainingName),
                'training_form' => $this->canonicalForm(
                    $this->emptyIfDash($trainingForm)
                ),
                'institution' => $this->emptyIfDash($institution),
                'organizer' => $this->emptyIfDash($organizer),

                'province_id' => (int) $province->id,
                'province_name' => $province->name,

                'training_district' => $this->emptyIfDash($trainingDistrict),

                'date_text' => $dateText,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ];
        } finally {
            if ($spreadsheet !== null) {
                $spreadsheet->disconnectWorksheets();

                unset($spreadsheet);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Membaca Satu Baris Metadata
    |--------------------------------------------------------------------------
    |
    | Mendukung:
    | - Nilai langsung dalam satu sel.
    | - Format "Label: Nilai".
    | - Label di satu sel dan nilai di sel sebelahnya.
    | - Sel yang digabung.
    |
    */

    private function readMetadataRow(
        $sheet,
        int $rowNumber,
        array $labels
    ): string {
        /*
         * Hanya membaca baris yang ditentukan
         * (baris 3 = bentuk pelatihan, baris 7 = kabupaten/kota).
         */
        return $this->readRowValue($sheet, $rowNumber, $labels);
    }

    /**
     * Membaca Bentuk Pelatihan dari baris 3 Excel.
     *
     * Semua sel pada baris 3 diperiksa, apa pun posisi kolomnya.
     * Nilai yang diterima hanya "Kerja Sama" atau "Mandiri".
     * Jika tidak ditemukan, impor dihentikan dengan pesan yang
     * menampilkan isi baris 3 yang berhasil terbaca.
     */
    private function readTrainingForm($sheet): string
    {
        $row = 3;

        $lastColumnIndex = Coordinate::columnIndexFromString(
            $sheet->getHighestDataColumn($row)
        );

        $cells = [];

        for ($column = 1; $column <= $lastColumnIndex; $column++) {
            $value = trim(
                (string) $sheet->getCell([$column, $row])->getFormattedValue()
            );

            if ($value !== '') {
                $cells[] = $value;
            }
        }

        $candidates = [];

        foreach ($cells as $cell) {
            /*
             * "Bentuk Pelatihan : Mandiri" dalam satu sel.
             */
            if (preg_match('/^[^:：]*bentuk[^:：]*[:：]\s*(.+)$/iu', $cell, $m)) {
                $candidates[] = $m[1];

                continue;
            }

            /*
             * Sel label saja ("Bentuk Pelatihan") dilewati.
             */
            if (preg_match('/bentuk/iu', $cell)) {
                continue;
            }

            $candidates[] = $cell;
        }

        /*
         * Nilai biasanya berada di kanan label, jadi periksa dari kanan.
         */
        foreach (array_reverse($candidates) as $candidate) {
            $key = preg_replace('/[^a-z]/', '', mb_strtolower($candidate));

            if (str_contains($key, 'kerjasama')) {
                return 'Kerja Sama';
            }

            if (str_contains($key, 'mandiri')) {
                return 'Mandiri';
            }
        }

        throw new \RuntimeException(
            'Bentuk pelatihan pada baris 3 Excel harus berisi "Kerja Sama" atau "Mandiri". ' .
            'Isi baris 3 yang terbaca: ' .
            ($cells ? implode(' | ', $cells) : '(kosong)') . '.'
        );
    }

    /**
     * Membaca nilai satu baris.
     *
     * Format yang didukung:
     * - "Label : Nilai" dalam satu sel
     * - Label | Nilai
     * - Label | : | Nilai
     * - Nilai saja (hanya mode tidak ketat)
     *
     * Sel yang hanya berisi ":" atau "-" diabaikan.
     * Mode ketat hanya menerima baris yang memiliki label.
     */
    private function readRowValue(
        $sheet,
        int $rowNumber,
        array $labels,
        bool $strict = false
    ): string {
        $lastColumnIndex = Coordinate::columnIndexFromString(
            $sheet->getHighestDataColumn($rowNumber)
        );

        $cells = [];

        for ($column = 1; $column <= $lastColumnIndex; $column++) {
            $value = trim(
                (string) $sheet->getCell([$column, $rowNumber])->getFormattedValue()
            );

            if ($value === '' || preg_match('/^[:：\-–—\s]+$/u', $value)) {
                continue;
            }

            $cells[$column] = $value;
        }

        if (!$cells) {
            return '';
        }

        $normalizedLabels = array_map(
            fn ($label) => $this->normalizeText($label),
            $labels
        );

        /*
         * Label dan nilai dalam satu sel.
         */
        foreach ($cells as $value) {
            foreach ($labels as $label) {
                $words = preg_split('/\s+/u', trim($label));

                $pattern = implode(
                    '[\s\/\-_]*',
                    array_map(fn ($w) => preg_quote($w, '/'), $words)
                );

                if (
                    preg_match(
                        '/^' . $pattern . '\s*[:：]\s*(.+)$/iu',
                        $value,
                        $m
                    ) && trim($m[1]) !== ''
                ) {
                    return trim($m[1]);
                }

                if (
                    !$strict &&
                    count($words) >= 2 &&
                    preg_match(
                        '/^' . $pattern . '\s+(.+)$/iu',
                        $value,
                        $m
                    ) && trim($m[1]) !== ''
                ) {
                    return trim($m[1]);
                }
            }
        }

        /*
         * Label di satu sel, nilai di sel sebelah kanan.
         */
        foreach ($cells as $column => $value) {
            if (
                !in_array($this->normalizeText($value), $normalizedLabels, true)
            ) {
                continue;
            }

            foreach ($cells as $nextColumn => $nextValue) {
                if (
                    $nextColumn > $column &&
                    !in_array(
                        $this->normalizeText($nextValue),
                        $normalizedLabels,
                        true
                    )
                ) {
                    return trim($nextValue);
                }
            }

            return '';
        }

        if ($strict) {
            return '';
        }

        /*
         * Tidak ada label dikenal: ambil sel terakhir pada baris.
         */
        return trim((string) end($cells));
    }

    /**
     * Isi baris 1-10 Excel untuk keperluan pengecekan di log.
     */
    private function dumpRows($sheet): array
    {
        $dump = [];

        for ($row = 1; $row <= 10; $row++) {
            $lastColumnIndex = Coordinate::columnIndexFromString(
                $sheet->getHighestDataColumn($row)
            );

            $cells = [];

            for ($column = 1; $column <= $lastColumnIndex; $column++) {
                $value = trim(
                    (string) $sheet->getCell([$column, $row])->getFormattedValue()
                );

                if ($value !== '') {
                    $cells[Coordinate::stringFromColumnIndex($column)] = $value;
                }
            }

            $dump['baris_' . $row] = $cells;
        }

        return $dump;
    }

    /*
    |--------------------------------------------------------------------------
    | Membersihkan Nama Wilayah
    |--------------------------------------------------------------------------
    */

    private function cleanRegionName(string $value, string $type): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if ($type === 'province') {
            $value = preg_replace(
                '/^\s*(provinsi|provinis)\s*[:\-]?\s*/iu',
                '',
                $value
            ) ?? $value;
        }

        if ($type === 'district') {
            $value = preg_replace(
                '/^\s*(kabupaten\s*\/?\s*kota(\s+pelatihan)?|kab\s*\/?\s*kota)\s*[:：]\s*/iu',
                '',
                $value
            ) ?? $value;
        }

        return trim($value);
    }

    /*
    |--------------------------------------------------------------------------
    | Mencocokkan Kabupaten/Kota Pelatihan dengan Master Data
    |--------------------------------------------------------------------------
    |
    | Cocok jika sama dengan nama wilayah, atau nama dengan jenisnya
    | (contoh: "Kota Bandung", "Kabupaten Bandung"), pada provinsi
    | pelatihan yang sama dan berstatus aktif.
    |
    */

    private function resolveTrainingDistrict(
        int $provinceId,
        string $provinceName,
        string $raw
    ): string {
        $raw = trim($raw);

        if ($raw === '') {
            return '';
        }

        $key = $this->normalizeText($raw);

        $typeWords = [
            'kabupaten' => ['kabupaten', 'kab'],
            'kota' => ['kota'],
            'mitra' => ['mitra'],
            'mandiri' => ['mandiri'],
        ];

        $matches = District::query()
            ->where('province_id', $provinceId)
            ->where('is_active', true)
            ->get()
            ->filter(function ($district) use ($key, $typeWords) {
                $name = trim((string) $district->name);

                if ($this->normalizeText($name) === $key) {
                    return true;
                }

                foreach ($typeWords[strtolower((string) $district->type)] ?? [] as $word) {
                    if ($this->normalizeText($word . ' ' . $name) === $key) {
                        return true;
                    }
                }

                return false;
            })
            ->values();

        if ($matches->isEmpty()) {
            throw new \RuntimeException(
                'Kabupaten/Kota pelatihan "' . $raw . '" pada baris 7 tidak terdaftar ' .
                'di Master Data untuk provinsi ' . $provinceName . '. ' .
                'Periksa penulisannya atau minta Super Admin menambahkan wilayah tersebut.'
            );
        }

        if ($matches->count() > 1) {
            throw new \RuntimeException(
                'Kabupaten/Kota pelatihan "' . $raw . '" pada baris 7 cocok dengan lebih dari ' .
                'satu wilayah di provinsi ' . $provinceName . '. ' .
                'Tulis lengkap dengan jenisnya, misalnya "Kota ' . $raw . '" atau "Kabupaten ' . $raw . '".'
            );
        }

        return trim((string) $matches->first()->name);
    }

    /*
    |--------------------------------------------------------------------------
    | Menyeragamkan Penulisan Bentuk Pelatihan
    |--------------------------------------------------------------------------
    |
    | "kerjasama", "KERJA SAMA"  => "Kerja Sama"
    | "mandiri", "MANDIRI"       => "Mandiri"
    |
    */

    private function canonicalForm(string $value): string
    {
        $value = trim($value);

        $key = str_replace(' ', '', mb_strtolower($value));

        return match ($key) {
            'kerjasama' => 'Kerja Sama',
            'mandiri' => 'Mandiri',
            default => $value,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Mengosongkan Nilai yang Hanya Berisi Strip
    |--------------------------------------------------------------------------
    */

    private function emptyIfDash(string $value): string
    {
        $value = trim($value);

        return preg_match('/^[\-–—]+$/u', $value) ? '' : $value;
    }

    /*
    |--------------------------------------------------------------------------
    | Membaca Rentang Tanggal
    |--------------------------------------------------------------------------
    */

    private function parseDateRange(string $text): array
    {
        $text = trim($text);

        if ($text === '') {
            throw new \RuntimeException(
                'Tanggal pelatihan tidak ditemukan pada baris 8 Excel.'
            );
        }

        $months = [
            'januari' => 'January',
            'februari' => 'February',
            'maret' => 'March',
            'april' => 'April',
            'mei' => 'May',
            'juni' => 'June',
            'juli' => 'July',
            'agustus' => 'August',
            'september' => 'September',
            'oktober' => 'October',
            'november' => 'November',
            'desember' => 'December',
        ];

        $normalized = mb_strtolower($text);

        foreach ($months as $indonesian => $english) {
            $normalized = str_replace($indonesian, $english, $normalized);
        }

        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        $normalized = preg_replace(
            '/^\s*(tanggal pelaksanaan|tanggal pelatihan|tanggal)\s*[:\-]?\s*/iu',
            '',
            $normalized
        ) ?? $normalized;

        /*
         * Memisahkan dua tanggal berdasarkan tanda pisah
         * yang memiliki spasi di sekitarnya.
         */
        $parts = preg_split('/\s+[-–—]\s+/u', trim($normalized));

        if (!$parts || count($parts) !== 2) {
            throw new \RuntimeException(
                'Format tanggal pada baris 8 Excel tidak dikenali. ' .
                'Gunakan format seperti: 20 DESEMBER 2027 - 29 DESEMBER 2027.'
            );
        }

        $start = strtotime(trim($parts[0]));
        $end = strtotime(trim($parts[1]));

        if ($start === false || $end === false) {
            throw new \RuntimeException(
                'Tanggal mulai atau tanggal selesai pada baris 8 Excel tidak valid.'
            );
        }

        if ($end < $start) {
            throw new \RuntimeException(
                'Tanggal selesai lebih awal daripada tanggal mulai.'
            );
        }

        return [
            date('Y-m-d', $start),
            date('Y-m-d', $end),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Menghapus File Sementara
    |--------------------------------------------------------------------------
    */

    private function deleteTempFile(?string $relativePath): void
    {
        if (!$relativePath) {
            return;
        }

        try {
            Storage::disk(self::TMP_DISK)->delete($relativePath);
        } catch (Throwable $e) {
            Log::warning('File sementara import tidak dapat dihapus', [
                'path' => $relativePath,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Normalisasi Error Import
    |--------------------------------------------------------------------------
    */

    private function normalizeImportErrors(array $errors): array
    {
        $normalized = [];

        foreach ($errors as $error) {
            if (is_string($error)) {
                $normalized[] = [
                    'row' => '-',
                    'name' => '-',
                    'column' => 'Data peserta',
                    'message' => $error,
                    'value' => '',
                ];

                continue;
            }

            if (is_object($error)) {
                $error = method_exists($error, 'toArray')
                    ? $error->toArray()
                    : (array) $error;
            }

            if (!is_array($error)) {
                continue;
            }

            $normalized[] = [
                'row' => $error['row'] ?? $error['excel_row'] ?? '-',
                'name' => $error['name'] ?? $error['participant_name'] ?? '-',
                'column' => $error['column'] ?? $error['attribute'] ?? 'Data peserta',
                'message' => $error['message'] ?? $error['error'] ?? 'Data tidak dapat diproses.',
                'value' => $error['value'] ?? '',
            ];
        }

        return $normalized;
    }

    /*
    |--------------------------------------------------------------------------
    | Normalisasi Teks
    |--------------------------------------------------------------------------
    */

    private function normalizeText(string $text): string
    {
        $text = mb_strtolower(trim($text));

        $text = str_replace([':', '：', '/', '-', '_'], ' ', $text);

        return preg_replace('/\s+/u', ' ', $text) ?? $text;
    }
}