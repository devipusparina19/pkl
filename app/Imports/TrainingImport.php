<?php

namespace App\Imports;

use App\Models\District;
use App\Models\Participant;
use App\Models\Province;
use App\Models\Training;
use App\Models\TrainingHistory;
use App\Support\DistrictResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use Throwable;

class TrainingImport extends StringValueBinder implements ToCollection, WithCustomValueBinder
{
    private const HEADER_SCAN_LIMIT = 20;
    private const NIK_LENGTH = 16;

    /**
     * Kolom L Excel = indeks 11.
     * Digunakan sebagai fallback jika header provinsi peserta tidak ditemukan.
     */
    private const PROVINCE_EXCEL_COLUMN_INDEX = 11;

    private const REQUIRED_FIELDS = [
        'name' => 'Nama',
        'nik' => 'NIK',
        'gender' => 'Jenis Kelamin',
        'institution' => 'Instansi',
        'district' => 'Kabupaten/Kota',
        'email' => 'Email',
    ];

    private const FIELD_ALIASES = [
        'name' => [
            'nama lengkap',
            'nama peserta',
            'nama',
            'name',
        ],

        'nik' => [
            'nik',
            'no nik',
            'nomor nik',
            'nik ktp',
            'nomor induk kependudukan',
        ],

        'nip' => [
            'nip',
            'no nip',
            'nomor nip',
            'nomor induk pegawai',
        ],

        'gender' => [
            'jenis kelamin',
            'gender',
            'jk',
            'l p',
        ],

        'rank' => [
            'pangkat golongan',
            'pangkat gol',
            'pangkat',
            'golongan',
        ],

        'profession' => [
            'profesi nakes',
            'profesi',
            'jenis tenaga kesehatan',
        ],

        'email' => [
            'email',
            'e mail',
            'alamat email',
        ],

        'phone' => [
            'nomor telepon',
            'no telepon',
            'telepon',
            'no telp',
            'telp',
            'no hp',
            'nomor hp',
        ],

        /*
         * Instansi peserta.
         * Berbeda dari instansi pelatihan pada metadata Excel baris 4.
         */
        'institution' => [
            'instansi unit kerja',
            'nama instansi',
            'instansi',
            'unit kerja',
        ],

        /*
         * Kabupaten/kota asal peserta.
         * Berbeda dari lokasi pelatihan pada metadata Excel baris 7.
         */
        'district' => [
            'kabupaten kota',
            'kab kota',
            'kabupaten kota mitra mandiri',
            'kabupaten kota mitra',
            'kota kabupaten',
            'asal kabupaten kota',
            'wilayah',
        ],

        /*
         * Provinsi asal peserta.
         * Jika header tidak ditemukan, sistem membaca kolom L.
         */
        'province' => [
            'provinsi peserta',
            'provinsi peserta di excel',
            'provinsi asal peserta',
            'asal provinsi peserta',
            'province peserta',
            'participant province',
            'provinsi',
            'province',
        ],
    ];

    public int $createdParticipants = 0;
    public int $updatedParticipants = 0;
    public int $createdTrainings = 0;
    public int $createdHistories = 0;

    public int $processedParticipants = 0;
    public int $failedParticipants = 0;
    public int $successfulParticipants = 0;

    public bool $fatal = false;

    public array $errors = [];
    public array $previewRows = [];
    public array $districtSummary = [];
    public array $unrecognizedDistricts = [];

    public int $emptyDistrictRows = 0;
    public int $previewNew = 0;
    public int $previewUpdate = 0;

    private ?DistrictResolver $resolver = null;

    private bool $sheetHandled = false;

    private static array $columnCache = [];

    public function __construct(
        public string $batchNumber,
        public string $fundingSource,
        public string $trainingName,
        public ?int $provinceId = null,
        public string $provinceName = '',
        public string $facilitation = '',
        public string $organizer = '',
        public ?string $startDate = null,
        public ?string $endDate = null,
        public ?int $trainingCategoryId = null,
        public ?int $jpl = null,
        public bool $dryRun = false,

        /*
         * Metadata tambahan dari bagian atas Excel.
         */
        public string $trainingForm = '',
        public string $institution = '',
        public string $trainingDistrict = '',
    ) {
    }

    /* =====================================================
       TITIK MASUK
    ===================================================== */

    public function collection(Collection $rows): void
    {
        if ($this->sheetHandled) {
            return;
        }

        $this->sheetHandled = true;

        /*
         * Validasi struktur tabel peserta.
         */
        $participantRequiredColumns = [
            'nik',
            'district',
            'province',
        ];

        foreach ($participantRequiredColumns as $column) {
            if (!$this->hasColumn('participants', $column)) {
                $this->fatalError(
                    0,
                    'Struktur database',
                    "Kolom \"{$column}\" belum tersedia pada tabel participants. Tambahkan kolom tersebut melalui migration terlebih dahulu."
                );

                return;
            }
        }

        /*
         * Validasi struktur tabel pelatihan.
         */
        if (!$this->hasColumn('trainings', 'province_id')) {
            $this->fatalError(
                0,
                'Struktur database',
                'Kolom "province_id" belum tersedia pada tabel trainings.'
            );

            return;
        }

        /*
         * Metadata yang memiliki nilai wajib tersedia di database.
         * Pemeriksaan ini mencegah metadata hilang karena helper
         * setTrainingColumn() melewati kolom yang tidak ditemukan.
         */
        $trainingMetadataColumns = [
            'training_form' => $this->trainingForm,
            'institution' => $this->institution,
            'organizer' => $this->organizer,
            'district' => $this->trainingDistrict,
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
        ];

        foreach ($trainingMetadataColumns as $column => $value) {
            if (
                trim((string) $value) !== '' &&
                !$this->hasColumn('trainings', $column)
            ) {
                $this->fatalError(
                    0,
                    'Struktur database',
                    "Kolom \"{$column}\" belum tersedia pada tabel trainings. Tambahkan kolom tersebut melalui migration agar metadata pelatihan dapat disimpan."
                );

                return;
            }
        }

        /*
         * Validasi provinsi pelatihan.
         * Provinsi ini berasal dari metadata pelatihan,
         * bukan dari provinsi asal peserta.
         */
        if ($this->provinceId !== null) {
            $provinceExists = Province::query()
                ->whereKey($this->provinceId)
                ->where('is_active', true)
                ->exists();

            if (!$provinceExists) {
                $this->fatalError(
                    0,
                    'Provinsi pelatihan',
                    'Provinsi pelatihan yang dipilih tidak ditemukan atau tidak aktif pada Master Data.'
                );

                return;
            }
        }

        $list = $rows->values();

        /*
         * Header peserta dicari otomatis.
         * Baris metadata pelatihan tidak akan diproses sebagai peserta.
         */
        $headerIndex = $this->locateHeaderIndex($list);

        if ($headerIndex === null) {
            $this->fatalError(
                0,
                'Baris header',
                'Baris header peserta tidak ditemukan pada ' .
                self::HEADER_SCAN_LIMIT .
                ' baris pertama. Pastikan template Excel benar.'
            );

            return;
        }

        $excelHeaderRow = $headerIndex + 1;

        $headers = $this->normalizeHeaders(
            $list[$headerIndex]
        );

        /*
         * Periksa kolom wajib.
         */
        $missingColumns = [];

        foreach (self::REQUIRED_FIELDS as $field => $label) {
            if (
                $this->findColumn(
                    $headers,
                    self::FIELD_ALIASES[$field]
                ) === null
            ) {
                $missingColumns[] = $label;
            }
        }

        if (!empty($missingColumns)) {
            $message = 'Kolom wajib tidak ditemukan pada baris header (baris ' .
                $excelHeaderRow . '): ' .
                implode(', ', $missingColumns) . '. ';

            if (in_array('NIK', $missingColumns, true)) {
                $message .= 'Kolom NIP tidak dapat menggantikan kolom NIK. ';
            }

            $message .= 'Periksa kembali template Excel.';

            $this->fatalError(
                $excelHeaderRow,
                implode(', ', $missingColumns),
                $message
            );

            return;
        }

        /*
         * Siapkan resolver kabupaten/kota peserta.
         */
        $this->resolver = new DistrictResolver(
            District::query()
                ->where('is_active', true)
                ->get()
        );

        /*
         * Validasi seluruh baris peserta.
         */
        $entries = $this->validateRows(
            $list,
            $headerIndex,
            $headers
        );

        /*
         * Mode preview tidak menyimpan data ke database.
         */
        if ($this->dryRun) {
            return;
        }

        /*
         * Tidak membuat data pelatihan jika tidak ada
         * peserta valid yang bisa diimpor.
         */
        if (count($entries) === 0) {
            return;
        }

        /*
         * Buat atau temukan data pelatihan.
         */
        try {
            $training = $this->findOrCreateTraining();
        } catch (Throwable $e) {
            $this->addError(
                0,
                '-',
                'Data pelatihan',
                $this->trainingName,
                'Gagal menyimpan data pelatihan: ' .
                $this->explainError($e)
            );

            $this->fatal = true;

            return;
        }

        /*
         * Simpan peserta dan riwayat pelatihan.
         */
        $this->saveEntries(
            $entries,
            $training,
            $headers
        );
    }

    /* =====================================================
       TAHAP 1: VALIDASI BARIS PESERTA
    ===================================================== */

    private function validateRows(
        Collection $list,
        int $headerIndex,
        array $headers
    ): array {
        $valid = [];

        /*
         * Menyimpan NIK yang sudah ditemukan dalam file.
         * NIK tetap dicatat walaupun baris memiliki kesalahan
         * pada kolom lain.
         */
        $seenNik = [];

        for (
            $i = $headerIndex + 1;
            $i < $list->count();
            $i++
        ) {
            $row = $list[$i];

            $excelRow = $i + 1;

            if (!$row instanceof Collection) {
                continue;
            }

            $data = $this->mapRow(
                $row,
                $headers
            );

            if ($this->isEmptyRow($data)) {
                continue;
            }

            $this->processedParticipants++;

            $name = trim((string) ($data['name'] ?? ''));
            $nik = trim((string) ($data['nik'] ?? ''));
            $nip = trim((string) ($data['nip'] ?? ''));
            $email = trim((string) ($data['email'] ?? ''));

            $rawDistrict = trim(
                (string) ($data['district'] ?? '')
            );

            $rawProvince = trim(
                (string) ($data['province'] ?? '')
            );

            $rowErrors = [];

            $fail = function (
                string $column,
                string $value,
                string $message
            ) use (&$rowErrors): void {
                $rowErrors[] = [
                    'column' => $column,
                    'value' => $value,
                    'message' => $message,
                ];
            };

            /*
             * Validasi kolom wajib.
             */
            foreach (self::REQUIRED_FIELDS as $field => $label) {
                if (
                    trim((string) ($data[$field] ?? '')) !== ''
                ) {
                    continue;
                }

                if ($field === 'district') {
                    $this->emptyDistrictRows++;
                }

                $fail(
                    $this->getColumnLabel($headers, $field),
                    '',
                    $field === 'nik'
                        ? 'NIK wajib diisi. Kolom NIP tidak dapat menggantikan NIK.'
                        : "Kolom {$label} wajib diisi. Lengkapi data pada baris ini."
                );
            }

            /*
             * Validasi NIK.
             */
            $nikValid = false;

            if ($nik !== '') {
                if (preg_match('/e\s*\+/i', $nik)) {
                    $fail(
                        $this->getColumnLabel($headers, 'nik'),
                        $nik,
                        'NIK terbaca dalam notasi ilmiah. Ubah format kolom NIK pada Excel menjadi Teks.'
                    );
                } elseif (!ctype_digit($nik)) {
                    $fail(
                        $this->getColumnLabel($headers, 'nik'),
                        $nik,
                        'NIK hanya boleh berisi angka.'
                    );
                } elseif (strlen($nik) !== self::NIK_LENGTH) {
                    $fail(
                        $this->getColumnLabel($headers, 'nik'),
                        $nik,
                        'NIK harus ' . self::NIK_LENGTH .
                        ' digit (terbaca ' . strlen($nik) . ' digit).'
                    );
                } else {
                    $nikValid = true;

                    /*
                     * Periksa NIK ganda di dalam file.
                     */
                    if (isset($seenNik[$nik])) {
                        $fail(
                            $this->getColumnLabel($headers, 'nik'),
                            $nik,
                            'NIK ini sudah muncul pada baris ' .
                            $seenNik[$nik] .
                            ' di file yang sama.'
                        );
                    } else {
                        $seenNik[$nik] = $excelRow;
                    }
                }
            }

            /*
             * Validasi email.
             */
            if (
                $email !== '' &&
                !filter_var($email, FILTER_VALIDATE_EMAIL)
            ) {
                $fail(
                    $this->getColumnLabel($headers, 'email'),
                    $email,
                    'Format email tidak valid. Contoh: nama@email.com.'
                );
            }

            /*
             * Resolusi kabupaten/kota peserta.
             */
            $district = null;

            if ($rawDistrict !== '') {
                $resolved = $this->resolver->resolve(
                    $rawDistrict
                );

                $district = $resolved['district'];

                if ($district === null) {
                    $districtLabel = $this->getColumnLabel(
                        $headers,
                        'district'
                    );

                    $cleanRaw = DistrictResolver::clean(
                        $rawDistrict
                    );

                    if (
                        $resolved['reason'] ===
                        DistrictResolver::REASON_EMPTY
                    ) {
                        $this->emptyDistrictRows++;

                        $fail(
                            $districtLabel,
                            '',
                            'Kabupaten/Kota pada baris ini masih kosong.'
                        );
                    } elseif (
                        $resolved['reason'] ===
                        DistrictResolver::REASON_AMBIGUOUS
                    ) {
                        $this->unrecognizedDistricts[$cleanRaw] =
                            ($this->unrecognizedDistricts[$cleanRaw] ?? 0) + 1;

                        $fail(
                            $districtLabel,
                            $cleanRaw,
                            'Kabupaten/Kota cocok dengan lebih dari satu wilayah pada Master Data. Tulis nama lengkap.'
                        );
                    } else {
                        $this->unrecognizedDistricts[$cleanRaw] =
                            ($this->unrecognizedDistricts[$cleanRaw] ?? 0) + 1;

                        $fail(
                            $districtLabel,
                            $cleanRaw,
                            'Kabupaten/Kota tidak dikenali di Master Data ARTA. Periksa penulisannya.'
                        );
                    }
                }
            }

            /*
             * Provinsi peserta berasal dari kolom L
             * atau kolom dengan header provinsi peserta.
             *
             * Tidak menggunakan provinceName atau provinceId
             * milik metadata pelatihan.
             */
            $participantProvince = $rawProvince !== ''
                ? $rawProvince
                : null;

            /*
             * Pemeriksaan identitas peserta.
             */
            $existing = null;

            if ($nikValid) {
                $identityCheck = $this->checkIdentity(
                    $nik,
                    $nip
                );

                if ($identityCheck['error'] !== null) {
                    $identityColumn = $identityCheck['column'];

                    $fail(
                        $identityColumn === 'NIP'
                            ? $this->getColumnLabel($headers, 'nip')
                            : $this->getColumnLabel($headers, 'nik'),

                        $identityColumn === 'NIP'
                            ? $nip
                            : $nik,

                        $identityCheck['error']
                    );
                } else {
                    $existing = $identityCheck['participant'];
                }
            }

            /*
             * Jika terdapat kesalahan, peserta tidak disimpan.
             */
            if (!empty($rowErrors)) {
                $this->failedParticipants++;

                foreach ($rowErrors as $error) {
                    $this->addError(
                        $excelRow,
                        $name !== '' ? $name : '-',
                        $error['column'],
                        $error['value'],
                        $error['message']
                    );
                }

                if ($this->dryRun) {
                    $this->previewRows[] = [
                        'row' => $excelRow,
                        'name' => $name !== '' ? $name : '-',
                        'identity' => $nik !== '' ? $nik : '-',
                        'nik' => $nik !== '' ? $nik : '-',
                        'nip' => $nip !== '' ? $nip : '-',

                        'district_raw' => $rawDistrict !== ''
                            ? DistrictResolver::clean($rawDistrict)
                            : '',

                        'province_raw' => $rawProvince !== ''
                            ? $rawProvince
                            : '-',

                        'province' => $rawProvince !== ''
                            ? $rawProvince
                            : '-',

                        'district' => null,
                        'status' => 'error',
                        'action' => null,

                        'message' => implode(
                            ' ',
                            array_map(
                                fn (array $error): string =>
                                    '[' . $error['column'] . '] ' .
                                    $error['message'],
                                $rowErrors
                            )
                        ),
                    ];
                }

                continue;
            }

            /*
             * Baris valid dimasukkan ke daftar penyimpanan.
             */
            $valid[] = [
                'row' => $excelRow,
                'name' => $name,
                'nik' => $nik,
                'nip' => $nip,
                'data' => $data,
                'district' => $district,
                'province' => $participantProvince,
            ];

            /*
             * Informasi preview.
             */
            if ($this->dryRun) {
                $districtName = trim(
                    (string) $district->name
                );

                $this->districtSummary[$districtName] =
                    ($this->districtSummary[$districtName] ?? 0) + 1;

                if ($existing !== null) {
                    $this->previewUpdate++;
                } else {
                    $this->previewNew++;
                }

                $this->previewRows[] = [
                    'row' => $excelRow,
                    'name' => $name,
                    'identity' => $nik,
                    'nik' => $nik,
                    'nip' => $nip !== '' ? $nip : '-',

                    'district_raw' => DistrictResolver::clean(
                        $rawDistrict
                    ),

                    'province_raw' => $rawProvince !== ''
                        ? $rawProvince
                        : '-',

                    'province' => $rawProvince !== ''
                        ? $rawProvince
                        : '-',

                    'district' => $districtName,
                    'status' => 'ok',
                    'action' => $existing !== null
                        ? 'update'
                        : 'new',

                    'message' => '',
                ];
            }
        }

        return $valid;
    }

    /* =====================================================
       PEMERIKSAAN IDENTITAS PESERTA
    ===================================================== */

    private function checkIdentity(
        string $nik,
        string $nip
    ): array {
        $byNik = Participant::query()
            ->where('nik', $nik)
            ->first();

        $byNip = null;

        if (
            $nip !== '' &&
            $this->hasColumn('participants', 'nip')
        ) {
            $byNip = Participant::query()
                ->where('nip', $nip)
                ->first();
        }

        /*
         * NIK dan NIP ditemukan pada dua peserta berbeda.
         */
        if (
            $byNik &&
            $byNip &&
            (int) $byNik->id !== (int) $byNip->id
        ) {
            return [
                'error' => 'NIK dan NIP pada baris ini terdaftar pada dua peserta yang berbeda.',
                'column' => 'NIK',
                'participant' => null,
            ];
        }

        /*
         * NIP ditemukan tetapi NIK tidak sesuai.
         */
        if (!$byNik && $byNip) {
            $existingNik = trim(
                (string) ($byNip->nik ?? '')
            );

            if (
                $existingNik !== '' &&
                $existingNik !== $nik
            ) {
                return [
                    'error' => 'NIP ini sudah terdaftar pada peserta dengan NIK ' .
                        $existingNik .
                        '. Periksa kembali NIK dan NIP.',
                    'column' => 'NIP',
                    'participant' => null,
                ];
            }
        }

        return [
            'error' => null,
            'column' => null,
            'participant' => $byNik ?? $byNip,
        ];
    }

    /* =====================================================
       TAHAP 2: PENYIMPANAN PESERTA
    ===================================================== */

    private function saveEntries(
        array $entries,
        Training $training,
        array $headers
    ): void {
        foreach ($entries as $entry) {
            $data = $entry['data'];

            $name = $entry['name'];
            $nik = $entry['nik'];
            $nip = $entry['nip'];

            $districtName = trim(
                (string) $entry['district']->name
            );

            /*
             * Provinsi peserta berasal dari kolom L Excel.
             */
            $participantProvince = trim(
                (string) ($entry['province'] ?? '')
            );

            try {
                $result = DB::transaction(function () use (
                    $data,
                    $name,
                    $nik,
                    $nip,
                    $training,
                    $districtName,
                    $participantProvince
                ): array {
                    $participant = $this->findParticipant(
                        $nik,
                        $nip
                    );

                    $isNew = !$participant;

                    if (!$participant) {
                        $participant = new Participant();
                    }

                    $participant->name = $name;

                    $this->setParticipantColumn(
                        $participant,
                        'nik',
                        $nik
                    );

                    $this->setParticipantColumn(
                        $participant,
                        'gender',
                        $data['gender'] ?? null
                    );

                    /*
                     * Instansi peserta.
                     */
                    $this->setParticipantColumn(
                        $participant,
                        'institution',
                        $data['institution'] ?? null
                    );

                    $this->setParticipantColumn(
                        $participant,
                        'email',
                        $data['email'] ?? null
                    );

                    /*
                     * Provinsi asal peserta.
                     * Sumber: kolom L atau header provinsi peserta.
                     */
                    $this->setParticipantColumn(
                        $participant,
                        'province',
                        $participantProvince,
                        true
                    );

                    /*
                     * Kabupaten/kota asal peserta.
                     */
                    $this->setParticipantColumn(
                        $participant,
                        'district',
                        $districtName,
                        true
                    );

                    $this->setParticipantColumn(
                        $participant,
                        'nip',
                        $nip
                    );

                    $this->setParticipantColumn(
                        $participant,
                        'rank',
                        $data['rank'] ?? null
                    );

                    $this->setParticipantColumn(
                        $participant,
                        'profession',
                        $data['profession'] ?? null
                    );

                    $this->setParticipantColumn(
                        $participant,
                        'phone',
                        $data['phone'] ?? null
                    );

                    $participant->save();

                    /*
                     * Buat riwayat pelatihan peserta.
                     */
                    $history = TrainingHistory::firstOrCreate(
                        [
                            'participant_id' => $participant->id,
                            'training_id' => $training->id,
                        ],
                        [
                            'status' => 'selesai',
                        ]
                    );

                    /*
                     * Simpan kabupaten/kota peserta pada riwayat
                     * jika kolom tersebut tersedia.
                     */
                    if (
                        $this->hasColumn(
                            'training_histories',
                            'district'
                        ) &&
                        $history->district !== $districtName
                    ) {
                        $history->district = $districtName;
                        $history->save();
                    }

                    return [
                        'is_new' => $isNew,
                        'history_created' => $history->wasRecentlyCreated,
                    ];
                });

                if ($result['is_new']) {
                    $this->createdParticipants++;
                } else {
                    $this->updatedParticipants++;
                }

                if ($result['history_created']) {
                    $this->createdHistories++;
                }

                $this->successfulParticipants++;

                $this->districtSummary[$districtName] =
                    ($this->districtSummary[$districtName] ?? 0) + 1;

            } catch (Throwable $e) {
                [$column, $value] = $this->identifyErrorField(
                    $e,
                    $data,
                    $headers
                );

                $this->addParticipantError(
                    $entry['row'],
                    $name,
                    $column,
                    $value,
                    $this->explainError($e)
                );
            }
        }
    }

    private function findParticipant(
        string $nik,
        string $nip
    ): ?Participant {
        $participant = Participant::query()
            ->where('nik', $nik)
            ->first();

        if (
            !$participant &&
            $nip !== '' &&
            $this->hasColumn('participants', 'nip')
        ) {
            $participant = Participant::query()
                ->where('nip', $nip)
                ->first();
        }

        return $participant;
    }

    /* =====================================================
       PENGELOLAAN ERROR
    ===================================================== */

    private function addError(
        int $row,
        string $name,
        string $column,
        mixed $value,
        string $message
    ): void {
        $this->errors[] = [
            'row' => $row,
            'name' => $name,
            'column' => $column,
            'value' => $value === null
                ? ''
                : (string) $value,
            'message' => $message,
        ];
    }

    private function fatalError(
        int $row,
        string $column,
        string $message
    ): void {
        $this->addError(
            $row,
            '-',
            $column,
            '',
            $message
        );

        $this->fatal = true;
    }

    private function addParticipantError(
        int $row,
        string $name,
        string $column,
        mixed $value,
        string $message
    ): void {
        $this->addError(
            $row,
            $name,
            $column,
            $value,
            $message
        );

        $this->failedParticipants++;
    }

    /* =====================================================
       PEMBACAAN DAN PENCARIAN HEADER EXCEL
    ===================================================== */

    private function locateHeaderIndex(
        Collection $list
    ): ?int {
        $limit = min(
            self::HEADER_SCAN_LIMIT,
            $list->count()
        );

        for ($i = 0; $i < $limit; $i++) {
            $row = $list[$i];

            if (!$row instanceof Collection) {
                continue;
            }

            $headers = $this->normalizeHeaders($row);

            if (
                $this->findColumn(
                    $headers,
                    self::FIELD_ALIASES['name']
                ) !== null
            ) {
                return $i;
            }
        }

        return null;
    }

    private function isEmptyRow(
        array $data
    ): bool {
        foreach ([
            'name',
            'nik',
            'nip',
            'gender',
            'rank',
            'profession',
            'email',
            'phone',
            'institution',
            'district',
        ] as $field) {
            if (
                trim((string) ($data[$field] ?? '')) !== ''
            ) {
                return false;
            }
        }

        return true;
    }

    private function normalizeHeaders(
        Collection $row
    ): array {
        $headers = [];

        foreach ($row as $index => $value) {
            $headers[$index] = $this->normalizeText($value);
        }

        return $headers;
    }

    private function normalizeText(
        mixed $value
    ): string {
        return Str::of(
            DistrictResolver::clean($value)
        )
            ->lower()
            ->replace(['/', '.', '-', '_'], ' ')
            ->squish()
            ->toString();
    }

    private function findColumn(
        array $headers,
        array $aliases
    ): ?int {
        $normalizedAliases = array_map(
            fn ($alias) => $this->normalizeText($alias),
            $aliases
        );

        foreach ($headers as $index => $header) {
            if (
                in_array(
                    $header,
                    $normalizedAliases,
                    true
                )
            ) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Membaca semua kolom biodata peserta.
     *
     * Provinsi peserta:
     * 1. Cari berdasarkan header provinsi.
     * 2. Jika header tidak ditemukan, gunakan kolom L.
     */
    private function mapRow(
        Collection $row,
        array $headers
    ): array {
        $result = [];

        foreach (self::FIELD_ALIASES as $field => $aliases) {
            $column = $this->findColumn(
                $headers,
                $aliases
            );

            /*
             * Fallback provinsi peserta ke kolom L.
             */
            if (
                $field === 'province' &&
                $column === null
            ) {
                $column = self::PROVINCE_EXCEL_COLUMN_INDEX;
            }

            $value = $column !== null
                ? $this->cellToString($row->get($column))
                : '';

            /*
             * Normalisasi NIK dan NIP.
             */
            if (
                in_array(
                    $field,
                    ['nik', 'nip'],
                    true
                )
            ) {
                $value = ltrim($value, "'`");

                $value = preg_replace(
                    '/\s+/u',
                    '',
                    $value
                ) ?? $value;
            }

            $result[$field] = $this->emptyIfDash($value);
        }

        return $result;
    }

    private function emptyIfDash(
        string $value
    ): string {
        $value = trim($value);

        if (
            $value !== '' &&
            preg_match('/^[\-–—]+$/u', $value)
        ) {
            return '';
        }

        return $value;
    }

    private function cellToString(
        mixed $value
    ): string {
        if ($value === null) {
            return '';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (
            is_float($value) &&
            floor($value) === $value &&
            abs($value) < 1e20
        ) {
            return sprintf('%.0f', $value);
        }

        return DistrictResolver::clean($value);
    }

    private function getColumnLabel(
        array $headers,
        string $field
    ): string {
        $columnIndex = $this->findColumn(
            $headers,
            self::FIELD_ALIASES[$field] ?? []
        );

        /*
         * Jika header provinsi tidak ditemukan,
         * label tetap menunjukkan kolom L.
         */
        if (
            $columnIndex === null &&
            $field === 'province'
        ) {
            $columnIndex = self::PROVINCE_EXCEL_COLUMN_INDEX;
        }

        if ($columnIndex === null) {
            return strtoupper($field);
        }

        $headerName = trim(
            (string) ($headers[$columnIndex] ?? '')
        );

        $excelColumn = Coordinate::stringFromColumnIndex(
            $columnIndex + 1
        );

        $label = $headerName !== ''
            ? Str::title($headerName)
            : strtoupper($field);

        return "{$label} (Kolom {$excelColumn})";
    }

    /* =====================================================
       PENJELASAN ERROR DATABASE
    ===================================================== */

    private function identifyErrorField(
        Throwable $e,
        array $data,
        array $headers
    ): array {
        $message = strtolower(
            $e->getMessage()
        );

        if (
            str_contains($message, 'duplicate') ||
            str_contains($message, 'unique')
        ) {
            if (str_contains($message, 'nip')) {
                return [
                    $this->getColumnLabel($headers, 'nip'),
                    (string) ($data['nip'] ?? ''),
                ];
            }

            return [
                $this->getColumnLabel($headers, 'nik'),
                (string) ($data['nik'] ?? ''),
            ];
        }

        $columnMap = [
            'nik' => [
                'participants.nik',
                'nik',
            ],

            'nip' => [
                'participants.nip',
                'nip',
            ],

            'name' => [
                'participants.name',
            ],

            'gender' => [
                'gender',
                'jenis kelamin',
            ],

            'rank' => [
                'rank',
                'pangkat',
                'golongan',
            ],

            'profession' => [
                'profession',
                'profesi',
            ],

            'email' => [
                'email',
            ],

            'phone' => [
                'phone',
                'telepon',
                'no_hp',
            ],

            'institution' => [
                'institution',
                'instansi',
                'unit_kerja',
            ],

            'district' => [
                'district',
                'wilayah',
            ],

            'province' => [
                'province',
            ],
        ];

        foreach ($columnMap as $field => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($message, $keyword)) {
                    return [
                        $this->getColumnLabel(
                            $headers,
                            $field
                        ),
                        (string) ($data[$field] ?? ''),
                    ];
                }
            }
        }

        if (
            str_contains($message, 'foreign key') ||
            str_contains($message, 'constraint')
        ) {
            return [
                'Relasi data peserta / pelatihan',
                '',
            ];
        }

        return [
            'Data peserta (periksa format atau struktur kolom)',
            '',
        ];
    }

    private function explainError(
        Throwable $e
    ): string {
        $message = $e->getMessage();

        $lower = strtolower($message);

        if (
            str_contains($lower, 'duplicate entry') ||
            str_contains($lower, 'unique constraint') ||
            str_contains($lower, 'unique violation')
        ) {
            return 'Data memiliki nomor identitas yang sudah digunakan. Periksa NIK atau NIP peserta.';
        }

        if (
            str_contains($lower, 'foreign key constraint') ||
            str_contains($lower, 'foreign key')
        ) {
            return 'Data memiliki relasi yang tidak sesuai. Periksa data peserta, pelatihan, dan relasi database.';
        }

        if (
            str_contains($lower, 'data too long') ||
            str_contains($lower, 'value too long') ||
            str_contains($lower, 'string data right truncation')
        ) {
            return 'Nilai terlalu panjang untuk kolom database. Persingkat isi data.';
        }

        if (
            str_contains($lower, 'cannot be null') ||
            str_contains($lower, 'not null constraint') ||
            str_contains($lower, 'doesn\'t have a default value')
        ) {
            return 'Ada kolom database yang belum memiliki nilai. Periksa kolom wajib dan nullable.';
        }

        if (
            str_contains($lower, 'incorrect date') ||
            str_contains($lower, 'invalid datetime') ||
            str_contains($lower, 'date/time field value out of range')
        ) {
            return 'Format tanggal tidak sesuai. Periksa format tanggal pada Excel.';
        }

        if (
            str_contains($lower, 'incorrect integer') ||
            str_contains($lower, 'invalid input syntax for type integer') ||
            str_contains($lower, 'out of range')
        ) {
            return 'Nilai harus berupa angka atau berada di luar batas yang diizinkan.';
        }

        if (
            str_contains($lower, 'no such column') ||
            str_contains($lower, 'unknown column')
        ) {
            return 'Kolom yang dibutuhkan tidak ditemukan pada database. Periksa struktur tabel dan migration.';
        }

        if (
            str_contains($lower, 'connection refused') ||
            str_contains($lower, 'could not connect')
        ) {
            return 'Koneksi ke database bermasalah. Periksa koneksi database.';
        }

        return 'Data gagal disimpan: ' . $message;
    }

    /* =====================================================
       DATA PELATIHAN
    ===================================================== */

    /**
     * Membuat atau menemukan data pelatihan.
     *
     * Metadata Excel:
     *
     * Baris 2 : Nama pelatihan
     * Baris 3 : Bentuk pelatihan
     * Baris 4 : Instansi pelatihan
     * Baris 5 : Penyelenggara
     * Baris 6 : Provinsi pelatihan
     * Baris 7 : Kabupaten/kota pelatihan
     * Baris 8 : Tanggal mulai dan tanggal selesai
     *
     * Data peserta:
     *
     * Kolom Instansi peserta : participants.institution
     * Kolom Kabupaten/kota   : participants.district
     * Kolom Provinsi         : participants.province
     */
    private function findOrCreateTraining(): Training
    {
        $batchNumber = trim(
            $this->batchNumber
        );

        /*
         * Membuat kode berdasarkan gabungan metadata.
         * Metadata berbeda akan menghasilkan kode berbeda.
         */
        $codeSource = implode('|', [
            trim($this->trainingName),
            trim($this->trainingForm),
            trim($this->institution),
            trim($this->trainingDistrict),
            $this->startDate ?? '',
            $this->endDate ?? '',
            trim($this->organizer),
            $batchNumber,
            trim($this->fundingSource),
            (string) ($this->provinceId ?? ''),
            (string) ($this->trainingCategoryId ?? ''),
            (string) ($this->jpl ?? ''),
        ]);

        $code = 'IMP-' . strtoupper(
            substr(
                hash('sha256', $codeSource),
                0,
                16
            )
        );

        $training = Training::firstOrNew([
            'code' => $code,
        ]);

        $isNew = !$training->exists;

        $training->name = trim(
            $this->trainingName
        );

        $this->setTrainingColumn(
            $training,
            'batch_number',
            trim($this->batchNumber)
        );

        $this->setTrainingColumn(
            $training,
            'funding_source',
            trim($this->fundingSource)
        );

        /*
         * Provinsi pelatihan.
         * Menggunakan province_id dari metadata baris 6.
         */
        if ($this->provinceId !== null) {
            $training->province_id = $this->provinceId;
        }

        /*
         * Bentuk pelatihan dari baris 3.
         */
        $this->setTrainingColumn(
            $training,
            'training_form',
            trim($this->trainingForm)
        );

        /*
         * Instansi pelatihan dari baris 4.
         * Bukan instansi peserta.
         */
        $this->setTrainingColumn(
            $training,
            'institution',
            trim($this->institution)
        );

        /*
         * Penyelenggara dari baris 5.
         */
        $this->setTrainingColumn(
            $training,
            'organizer',
            trim($this->organizer)
        );

        /*
         * Kabupaten/kota lokasi pelatihan dari baris 7.
         * Bukan kabupaten/kota peserta.
         */
        $this->setTrainingColumn(
            $training,
            'district',
            trim($this->trainingDistrict)
        );

        /*
         * Kategori pelatihan.
         */
        $this->setTrainingColumn(
            $training,
            'training_category_id',
            $this->trainingCategoryId
        );

        /*
         * Jumlah JPL.
         */
        $this->setTrainingColumn(
            $training,
            'jpl',
            $this->jpl
        );

        /*
         * Tanggal mulai pelatihan dari baris 8.
         */
        if ($this->startDate !== null) {
            $this->setTrainingColumn(
                $training,
                'start_date',
                $this->startDate
            );
        }

        /*
         * Tanggal selesai pelatihan dari baris 8.
         */
        if ($this->endDate !== null) {
            $this->setTrainingColumn(
                $training,
                'end_date',
                $this->endDate
            );
        }

        /*
         * Keterangan tambahan jika digunakan.
         */
        if (trim($this->facilitation) !== '') {
            $this->setTrainingColumn(
                $training,
                'description',
                trim($this->facilitation)
            );
        }

        /*
         * Menghitung durasi pelatihan.
         */
        if (
            $this->startDate !== null &&
            $this->endDate !== null
        ) {
            $start = new \DateTimeImmutable(
                $this->startDate
            );

            $end = new \DateTimeImmutable(
                $this->endDate
            );

            if ($end < $start) {
                throw new \InvalidArgumentException(
                    'Tanggal selesai pelatihan tidak boleh lebih awal dari tanggal mulai.'
                );
            }

            $this->setTrainingColumn(
                $training,
                'duration_days',
                $start->diff($end)->days + 1
            );
        }

        $training->save();

        if ($isNew) {
            $this->createdTrainings++;
        }

        return $training;
    }

    /* =====================================================
       HELPER KOLOM DATABASE
    ===================================================== */

    private function hasColumn(
        string $table,
        string $column
    ): bool {
        $key = $table . '.' . $column;

        if (!array_key_exists($key, self::$columnCache)) {
            self::$columnCache[$key] = Schema::hasColumn(
                $table,
                $column
            );
        }

        return self::$columnCache[$key];
    }

    private function setParticipantColumn(
        Participant $participant,
        string $column,
        mixed $value,
        bool $allowEmpty = false
    ): void {
        if (
            !$this->hasColumn(
                $participant->getTable(),
                $column
            )
        ) {
            return;
        }

        if (
            !$allowEmpty &&
            ($value === null || $value === '')
        ) {
            return;
        }

        $participant->{$column} = $value;
    }

    private function setTrainingColumn(
        Training $training,
        string $column,
        mixed $value
    ): void {
        if (
            $this->hasColumn(
                $training->getTable(),
                $column
            )
        ) {
            $training->{$column} = $value;
        }
    }
}