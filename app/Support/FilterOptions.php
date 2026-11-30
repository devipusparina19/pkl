<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Opsi filter bertingkat (keterikatan maju).
 * Urutan: tahun > kategori > nama pelatihan > provinsi > kab/kota > sumber dana > instansi.
 * Opsi sebuah filter hanya dibatasi oleh filter di sebelah kirinya yang terisi.
 * Provinsi/kab/kota/instansi mengacu pada asal PESERTA pada pelatihan tersebut.
 */
class FilterOptions
{
    public const ORDER = [
        'year', 'category', 'training_name', 'province',
        'district', 'funding_source', 'institution',
    ];

    /** true = instansi baru muncul setelah kab/kota dipilih. */
    public const INSTITUTION_NEEDS_DISTRICT = true;

    private const COLUMNS = [
        'training_name'  => 'trainings.name',
        'funding_source' => 'trainings.funding_source',
        'province'       => 'p.province',
        'district'       => 'p.district',
        'institution'    => 'p.institution',
    ];

    public static function values(string $field, array $filters = []): Collection
    {
        if (!isset(self::COLUMNS[$field])) {
            return collect();
        }

        if (
            $field === 'institution'
            && self::INSTITUTION_NEEDS_DISTRICT
            && !self::has($filters, 'district')
        ) {
            return collect();
        }

        // Hanya filter di sebelah kiri field ini yang berlaku.
        $scope = [];
        $position = array_search($field, self::ORDER, true);

        foreach (array_slice(self::ORDER, 0, $position) as $key) {
            if (self::has($filters, $key)) {
                $scope[$key] = trim((string) $filters[$key]);
            }
        }

        $needParticipants = in_array($field, ['province', 'district', 'institution'], true)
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

        if (isset($scope['category'])) {
            $query->where('trainings.training_category_id', (int) $scope['category']);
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

        if (isset($scope['funding_source'])) {
            $query->whereRaw('TRIM(trainings.funding_source) = ?', [$scope['funding_source']]);
        }

        $column = self::COLUMNS[$field];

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
     * Hitung opsi tiap field (berurutan) dan kosongkan pilihan yang
     * sudah tidak valid. Return: ['filters' => [...], 'options' => [field => Collection]]
     */
    public static function cascade(array $filters, array $fields): array
    {
        $options = [];

        foreach (self::ORDER as $field) {
            if (!in_array($field, $fields, true)) {
                continue;
            }

            $values = self::values($field, $filters);
            $options[$field] = $values;

            $current = trim((string) ($filters[$field] ?? ''));

            if ($current !== '' && !$values->contains($current)) {
                $filters[$field] = '';
            }
        }

        return ['filters' => $filters, 'options' => $options];
    }

    private static function has(array $filters, string $key): bool
    {
        return isset($filters[$key]) && trim((string) $filters[$key]) !== '';
    }
}