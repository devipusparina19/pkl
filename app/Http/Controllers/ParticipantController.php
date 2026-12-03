<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\User;
use App\Models\District;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ParticipantController extends Controller
{
    /**
     * Menampilkan daftar peserta.
     *
     * Filter berantai:
     * Tahun Pelatihan > Provinsi Asal Peserta > Kabupaten/Kota Asal Peserta.
     *
     * Data peserta tetap berasal dari proses impor Excel.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        /*
         * Pengurutan nama peserta.
         */
        $sort = strtolower((string) $request->query('sort', 'asc'));

        if (!in_array($sort, ['asc', 'desc'], true)) {
            $sort = 'asc';
        }

        /*
         * Mengambil tahun pelatihan yang memiliki riwayat peserta.
         * Mendukung MySQL dan SQLite.
         */
        $yearsQuery = DB::table('training_histories')
            ->join(
                'trainings',
                'trainings.id',
                '=',
                'training_histories.training_id'
            )
            ->whereNotNull('trainings.start_date');

        if (DB::connection()->getDriverName() === 'sqlite') {
            $yearsQuery->selectRaw(
                "CAST(strftime('%Y', trainings.start_date) AS INTEGER) as year"
            );
        } else {
            $yearsQuery->selectRaw(
                'YEAR(trainings.start_date) as year'
            );
        }

        $years = $yearsQuery
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->map(fn ($year) => (string) $year)
            ->values();

        /*
         * Filter tahun pelatihan.
         */
        $yearFilter = (string) $request->query('year', 'all');

        if (
            $yearFilter !== 'all' &&
            !$years->contains($yearFilter)
        ) {
            $yearFilter = 'all';
        }

        $selectedYear = $yearFilter !== 'all'
            ? $yearFilter
            : null;

        /*
         * Pilihan provinsi berdasarkan data asal peserta.
         * Bukan provinsi tempat pelatihan diselenggarakan.
         */
        $provinces = $this->participantOptions(
            'province',
            $selectedYear
        );

        $province = trim(
            (string) $request->query('province', '')
        );

        if (
            $province !== '' &&
            !$provinces->contains($province)
        ) {
            $province = '';
        }

        /*
         * Pilihan kabupaten/kota berdasarkan provinsi peserta.
         */
        $districts = $this->participantOptions(
            'district',
            $selectedYear,
            $province
        );

        $districtFilter = trim(
            (string) $request->query('district', '')
        );

        if (
            $districtFilter !== '' &&
            !$districts->contains($districtFilter)
        ) {
            $districtFilter = '';
        }

        /*
         * Query utama peserta.
         */
        $participantsQuery = Participant::query()
            ->with(['histories.training'])
            ->withCount('histories');

        /*
         * Filter berdasarkan tahun pelatihan.
         *
         * Peserta akan tampil apabila memiliki riwayat
         * mengikuti pelatihan pada tahun yang dipilih.
         */
        $participantsQuery->when(
            $selectedYear,
            function ($query) use ($selectedYear) {
                $query->whereHas(
                    'histories.training',
                    function ($trainingQuery) use ($selectedYear) {
                        $trainingQuery->whereYear(
                            'start_date',
                            $selectedYear
                        );
                    }
                );
            }
        );

        /*
         * Filter provinsi asal peserta.
         */
        if (
            $province !== '' &&
            Schema::hasColumn('participants', 'province')
        ) {
            $participantsQuery->where(
                'province',
                $province
            );
        }

        /*
         * Filter kabupaten/kota asal peserta.
         */
        if (
            $districtFilter !== '' &&
            Schema::hasColumn('participants', 'district')
        ) {
            $participantsQuery->where(
                'district',
                $districtFilter
            );
        }

        /*
         * Pencarian berdasarkan data peserta.
         */
        $participantsQuery->when(
            $search !== '',
            function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $columns = [
                        'name',
                        'nik',
                        'nip',
                        'gender',
                        'rank',
                        'institution',
                        'unit',
                        'district',
                        'province',
                        'position',
                        'profession',
                        'email',
                        'phone',
                        'notes',
                    ];

                    foreach ($columns as $column) {
                        if (
                            Schema::hasColumn(
                                'participants',
                                $column
                            )
                        ) {
                            $subQuery->orWhere(
                                $column,
                                'like',
                                "%{$search}%"
                            );
                        }
                    }
                });
            }
        );

        /*
         * Pengurutan dan pagination.
         */
        $participants = $participantsQuery
            ->orderBy('name', $sort)
            ->orderBy('id', $sort)
            ->paginate(15)
            ->withQueryString();

        return view('participants.index', compact(
            'participants',
            'search',
            'years',
            'selectedYear',
            'yearFilter',
            'provinces',
            'province',
            'districts',
            'districtFilter',
            'sort'
        ));
    }

    /**
     * Mengambil pilihan unik provinsi atau kabupaten/kota
     * berdasarkan data yang sudah tercatat pada peserta.
     *
     * Filter tahun dan provinsi diterapkan jika dipilih.
     */
    private function participantOptions(
        string $column,
        ?string $year = null,
        string $province = ''
    ) {
        if (
            !in_array($column, ['province', 'district'], true) ||
            !Schema::hasColumn('participants', $column)
        ) {
            return collect();
        }

        $query = Participant::query()
            ->whereNotNull($column)
            ->whereRaw("TRIM({$column}) != ''");

        /*
         * Batasi pilihan berdasarkan tahun pelatihan.
         */
        if ($year) {
            $query->whereHas(
                'histories.training',
                function ($trainingQuery) use ($year) {
                    $trainingQuery->whereYear(
                        'start_date',
                        $year
                    );
                }
            );
        }

        /*
         * Untuk kabupaten/kota, batasi berdasarkan provinsi.
         */
        if (
            $column === 'district' &&
            $province !== '' &&
            Schema::hasColumn('participants', 'province')
        ) {
            $query->whereRaw(
                'TRIM(province) = ?',
                [$province]
            );
        }

        return $query
            ->selectRaw("TRIM({$column}) AS name")
            ->distinct()
            ->orderBy('name')
            ->pluck('name')
            ->values();
    }

    /**
     * Menampilkan detail peserta beserta riwayat pelatihan.
     */
    public function show(Participant $participant)
    {
        $participant->load([
            'histories' => function ($query) {
                $query->with('training')
                    ->orderByDesc(
                        DB::raw(
                            '(SELECT start_date
                              FROM trainings
                              WHERE trainings.id = training_histories.training_id)'
                        )
                    );
            },
        ]);

        return view(
            'participants.show',
            compact('participant')
        );
    }

    /**
     * Menampilkan form edit peserta.
     *
     * Penambahan peserta baru tetap melalui impor Excel.
     */
    public function edit(Participant $participant)
    {
        /*
         * Ambil kabupaten/kota aktif dari master data.
         */
        $districts = District::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name');

        /*
         * Pertahankan kabupaten/kota yang sudah tersimpan
         * meskipun belum terdaftar atau tidak aktif di master.
         *
         * Hal ini diperlukan agar data hasil impor Excel
         * tetap dapat ditampilkan dan diedit.
         */
        $currentDistrict = trim(
            (string) $participant->district
        );

        if (
            $currentDistrict !== '' &&
            !$districts->contains($currentDistrict)
        ) {
            $districts->push($currentDistrict);

            $districts = $districts
                ->unique()
                ->sort()
                ->values();
        }

        return view('participants.form', compact(
            'participant',
            'districts'
        ));
    }

    /**
     * Memperbarui data peserta.
     */
    public function update(
        Request $request,
        Participant $participant
    ) {
        $data = $this->validateParticipant(
            $request,
            $participant
        );

        DB::transaction(function () use ($data, $participant) {
            /*
             * Perbarui data peserta.
             */
            $participant->update($data);

            /*
             * Sinkronkan nama dan email akun pengguna
             * apabila peserta memiliki akun.
             */
            if ($participant->user_id) {
                $userData = [];

                if (array_key_exists('name', $data)) {
                    $userData['name'] = $data['name'];
                }

                if (array_key_exists('email', $data)) {
                    $userData['email'] = $data['email'];
                }

                if (!empty($userData)) {
                    User::whereKey($participant->user_id)
                        ->update($userData);
                }
            }
        });

        return redirect()
            ->route('participants.show', $participant)
            ->with(
                'success',
                'Data peserta berhasil diperbarui.'
            );
    }

    /**
     * Menghapus data peserta beserta riwayat pelatihannya.
     */
    public function destroy(Participant $participant)
    {
        DB::transaction(function () use ($participant) {
            $userId = $participant->user_id;

            /*
             * Hapus riwayat pelatihan peserta.
             */
            $participant->histories()->delete();

            /*
             * Hapus data peserta.
             */
            $participant->delete();

            /*
             * Hapus akun pengguna jika peserta memilikinya.
             */
            if ($userId) {
                User::whereKey($userId)->delete();
            }
        });

        return redirect()
            ->route('participants.index')
            ->with(
                'success',
                'Data peserta berhasil dihapus.'
            );
    }

    /**
     * Validasi data peserta.
     *
     * Field disesuaikan dengan data peserta dari Excel:
     * NIK, NIP, nama, jenis kelamin, pangkat, instansi,
     * unit, kabupaten/kota, provinsi, jabatan, profesi,
     * email, nomor telepon, dan catatan.
     */
    private function validateParticipant(
        Request $request,
        ?Participant $participant = null
    ): array {
        $rules = [
            'nip' => [
                'required',
                'string',
                'max:30',
                Rule::unique('participants', 'nip')
                    ->ignore($participant?->id),
            ],

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'nik' => [
                'nullable',
                'string',
                'max:30',
                Rule::unique('participants', 'nik')
                    ->ignore($participant?->id),
            ],

            'gender' => [
                'nullable',
                Rule::in(['L', 'P']),
            ],

            'rank' => [
                'nullable',
                'string',
                'max:100',
            ],

            'institution' => [
                'nullable',
                'string',
                'max:255',
            ],

            'unit' => [
                'nullable',
                'string',
                'max:255',
            ],

            /*
             * Kabupaten/kota merupakan wilayah asal peserta.
             * Tidak diwajibkan harus berasal dari tabel districts,
             * karena data ini juga dapat berasal langsung dari Excel.
             */
            'district' => [
                'nullable',
                'string',
                'max:255',
            ],

            /*
             * Provinsi asal peserta dari kolom Excel.
             * Bukan provinsi tempat pelatihan.
             */
            'province' => [
                'nullable',
                'string',
                'max:255',
            ],

            'position' => [
                'nullable',
                'string',
                'max:255',
            ],

            'profession' => [
                'nullable',
                'string',
                'max:255',
            ],

            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('participants', 'email')
                    ->ignore($participant?->id),
            ],

            'phone' => [
                'nullable',
                'string',
                'max:30',
            ],

            'notes' => [
                'nullable',
                'string',
            ],
        ];

        /*
         * Hilangkan aturan untuk kolom yang memang tidak tersedia
         * pada tabel participants.
         */
        foreach (array_keys($rules) as $column) {
            if (
                !Schema::hasColumn('participants', $column)
            ) {
                unset($rules[$column]);
            }
        }

        /*
         * Jalankan validasi.
         */
        $data = $request->validate($rules);

        /*
         * Simpan hanya field yang benar-benar tersedia
         * pada tabel participants.
         */
        return array_filter(
            $data,
            function ($value, $key) {
                return Schema::hasColumn(
                    'participants',
                    $key
                );
            },
            ARRAY_FILTER_USE_BOTH
        );
    }
}