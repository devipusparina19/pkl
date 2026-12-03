@extends('layouts.app')

@section('title', 'Edit Pelatihan')

@section('content')

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">

<style>
    .tr {
        --navy: #081b33;
        --midnight: #0b2545;
        --royal: #2457d6;
        --electric: #3478f6;
        --soft: #eaf2ff;
        --ice: #f3f7fc;
        --slate: #64748b;
        --ink: #14243a;
        --line: #e1e9f2;
        --cyan: #38c6e8;
        --red: #b42333;
        --red-soft: #fef2f2;
        --red-line: #fecaca;
        --warning: #946200;
        --warning-bg: #fff7e6;
        --warning-line: #f5dca6;
        --f-display: 'Sora', system-ui, sans-serif;
        --f-body: 'Plus Jakarta Sans', system-ui, sans-serif;
        --ease: cubic-bezier(.2, .7, .3, 1);

        width: 100%;
        color: var(--ink);
        font-family: var(--f-body);
        font-size: 16px;
        line-height: 1.7;
    }

    .tr *, .tr *::before, .tr *::after {
        box-sizing: border-box;
    }

    .tr svg {
        display: block;
        flex: 0 0 auto;
    }

    .tr input, .tr select, .tr button {
        font: inherit;
    }

    .tr :focus-visible {
        outline: 3px solid rgba(52, 120, 246, .55);
        outline-offset: 3px;
        border-radius: 8px;
    }

    .tr-progress {
        position: fixed;
        top: 0;
        left: 0;
        z-index: 60;
        width: 100%;
        height: 3px;
        background: linear-gradient(90deg, var(--electric), var(--cyan));
        transform: scaleX(0);
        transform-origin: 0 50%;
        pointer-events: none;
    }

    .tr.is-js [data-reveal] {
        opacity: 0;
        transform: translateY(20px);
        transition: opacity .7s var(--ease), transform .7s var(--ease);
    }

    .tr.is-js [data-reveal].is-in {
        opacity: 1;
        transform: none;
    }

    /* HERO */
    .tr-hero {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        margin-bottom: 28px;
        padding: clamp(28px, 5vw, 52px);
        color: #fff;
        border-radius: 24px;
        background: linear-gradient(160deg, var(--navy) 0%, var(--midnight) 100%);
    }

    .tr-hero::before {
        content: "";
        position: absolute;
        inset: 0;
        z-index: -2;
        opacity: .1;
        background-image:
            linear-gradient(rgba(255,255,255,.6) 1px, transparent 1px),
            linear-gradient(90deg, rgba(255,255,255,.6) 1px, transparent 1px);
        background-size: 56px 56px;
        -webkit-mask-image: linear-gradient(160deg, #000 5%, transparent 75%);
        mask-image: linear-gradient(160deg, #000 5%, transparent 75%);
    }

    .tr-orbit {
        position: absolute;
        z-index: -1;
        right: -150px;
        bottom: -190px;
        width: 460px;
        height: 460px;
        border-radius: 50%;
        border: 1px solid rgba(130,183,255,.25);
        box-shadow: 0 0 0 54px rgba(130,183,255,.04),
                    0 0 0 108px rgba(130,183,255,.025);
        animation: tr-float 14s ease-in-out infinite;
    }

    @keyframes tr-float {
        50% { transform: translateY(-18px); }
    }

    .tr-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 20px;
        color: #bcd8ff;
        font-size: 14px;
        font-weight: 700;
    }

    .tr-eyebrow::before {
        content: "";
        width: 32px;
        height: 2px;
        background: var(--cyan);
    }

    .tr-hero-grid {
        display: grid;
        align-items: end;
        gap: 36px;
        grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
    }

    .tr-hero h1 {
        margin: 0;
        font-family: var(--f-display);
        font-size: clamp(34px, 5.2vw, 68px);
        font-weight: 800;
        letter-spacing: -.05em;
        line-height: 1.02;
    }

    .tr-hero h1 span {
        display: block;
        color: #82b7ff;
    }

    .tr-hero p {
        max-width: 52ch;
        margin: 20px 0 0;
        color: rgba(255,255,255,.76);
        font-size: clamp(16px, 1.3vw, 18px);
        line-height: 1.8;
    }

    .tr-current {
        border-top: 1px solid rgba(255,255,255,.2);
    }

    .tr-current-label {
        margin: 14px 0 6px;
        color: #bcd8ff;
        font-size: 13px;
        font-weight: 700;
    }

    .tr-current strong {
        display: block;
        font-family: var(--f-display);
        font-size: clamp(18px, 2vw, 24px);
        font-weight: 700;
        letter-spacing: -.02em;
        line-height: 1.35;
        overflow-wrap: anywhere;
    }

    .tr-tag {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin-top: 16px;
        padding: 7px 14px;
        border: 1px solid rgba(255,255,255,.2);
        border-radius: 999px;
        background: rgba(255,255,255,.07);
        color: #bcd8ff;
        font-size: 13px;
        font-weight: 600;
    }

    .tr-tag svg {
        width: 15px;
        height: 15px;
    }

    /* ALERT */
    .tr-alert {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        margin-bottom: 24px;
        padding: 18px 20px;
        color: var(--red);
        border: 1px solid var(--red-line);
        border-left: 4px solid #d74747;
        border-radius: 14px;
        background: var(--red-soft);
        font-size: 14px;
        line-height: 1.7;
    }

    .tr-alert > svg {
        width: 22px;
        height: 22px;
        margin-top: 2px;
    }

    .tr-alert strong {
        display: block;
        font-family: var(--f-display);
        font-size: 16px;
        font-weight: 700;
    }

    .tr-alert ul {
        margin: 8px 0 0;
        padding-left: 20px;
    }

    .tr-alert li {
        overflow-wrap: anywhere;
    }

    /* FORM SECTION */
    .tr-section {
        display: grid;
        gap: 28px 56px;
        grid-template-columns: minmax(0, .5fr) minmax(0, 1.5fr);
        padding: 36px 0;
        border-top: 2px solid var(--navy);
    }

    .tr-section-head {
        align-self: start;
        position: sticky;
        top: 90px;
    }

    .tr-num {
        display: block;
        margin-bottom: 10px;
        color: var(--royal);
        font-family: var(--f-display);
        font-size: 15px;
        font-weight: 800;
    }

    .tr-section-head h2 {
        margin: 0;
        color: var(--navy);
        font-family: var(--f-display);
        font-size: clamp(24px, 2.6vw, 34px);
        font-weight: 800;
        letter-spacing: -.04em;
        line-height: 1.12;
    }

    .tr-section-head p {
        margin: 10px 0 0;
        color: var(--slate);
        font-size: 14px;
        line-height: 1.7;
    }

    .tr-grid {
        display: grid;
        gap: 22px 24px;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .tr-field {
        min-width: 0;
    }

    .tr-full {
        grid-column: 1 / -1;
    }

    .tr-field label {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px;
        margin-bottom: 9px;
        color: #40536a;
        font-size: 14px;
        font-weight: 700;
    }

    .tr-req {
        color: var(--red);
        font-size: 16px;
        line-height: 1;
    }

    .tr .tr-control {
        display: block;
        width: 100%;
        min-width: 0;
        height: 56px;
        padding: 0 16px;
        border: 1.5px solid var(--line);
        border-radius: 14px;
        outline: none;
        background: #fff;
        color: var(--ink);
        font-size: 16px;
        transition: border-color .25s, box-shadow .25s;
    }

    .tr .tr-control::placeholder {
        color: #8998ab;
    }

    .tr .tr-control:hover {
        border-color: #a6bddb;
    }

    .tr .tr-control:focus {
        border-color: var(--royal);
        box-shadow: 0 0 0 4px rgba(36,87,214,.12);
    }

    .tr .tr-control:disabled {
        background: var(--ice);
        color: var(--slate);
        cursor: not-allowed;
    }

    .tr .tr-control.input-error {
        border-color: #e48a93;
        background: var(--red-soft);
    }

    .tr select.tr-control {
        padding-right: 40px;
        cursor: pointer;
    }

    .tr-suffix-wrap {
        position: relative;
    }

    .tr-suffix-wrap .tr-control {
        padding-right: 70px;
    }

    .tr-suffix {
        position: absolute;
        top: 50%;
        right: 16px;
        transform: translateY(-50%);
        color: var(--slate);
        font-size: 13px;
        font-weight: 700;
        pointer-events: none;
    }

    .tr-error {
        display: flex;
        align-items: flex-start;
        gap: 7px;
        margin: 8px 0 0;
        color: var(--red);
        font-size: 13px;
        font-weight: 600;
        line-height: 1.5;
    }

    /* DURASI */
    .tr-duration-box {
        padding: 22px;
        border: 1.5px solid var(--line);
        border-radius: 18px;
        background: var(--ice);
        transition: background .25s, border-color .25s;
    }

    .tr-duration-box.is-manual {
        border-color: var(--warning-line);
        background: var(--warning-bg);
    }

    .tr-duration-row {
        display: grid;
        gap: 22px 24px;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .tr-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 999px;
        background: var(--warning-bg);
        color: var(--warning);
        border: 1px solid var(--warning-line);
        font-size: 12px;
        font-weight: 700;
    }

    .tr-badge[hidden] {
        display: none;
    }

    .tr-hint {
        margin: 8px 0 0;
        color: var(--slate);
        font-size: 13px;
        line-height: 1.6;
    }

    .tr-hint b {
        color: var(--navy);
    }

    .tr-reset {
        margin-top: 10px;
        padding: 0;
        border: 0;
        background: none;
        cursor: pointer;
        color: var(--royal);
        font-size: 13px;
        font-weight: 700;
        text-decoration: underline;
        text-underline-offset: 3px;
    }

    .tr-reset:hover {
        color: var(--navy);
    }

    .tr-reset[hidden] {
        display: none;
    }

    /* FOOTER */
    .tr-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 18px;
        padding: 26px 0 0;
        border-top: 2px solid var(--navy);
    }

    .tr-note {
        color: var(--slate);
        font-size: 13px;
        line-height: 1.7;
    }

    .tr-note b {
        color: var(--red);
    }

    .tr-actions {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .tr .tr-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        min-height: 54px;
        padding: 12px 26px;
        border: 1.5px solid transparent;
        border-radius: 999px;
        font-size: 15px;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
        transition: transform .25s var(--ease),
                    box-shadow .25s,
                    background .25s,
                    color .25s,
                    border-color .25s;
    }

    .tr .tr-btn svg {
        width: 18px;
        height: 18px;
        transition: transform .25s var(--ease);
    }

    .tr .tr-btn:active {
        transform: scale(.98);
    }

    .tr .tr-btn-primary {
        background: var(--royal);
        color: #fff;
    }

    .tr .tr-btn-primary:hover {
        background: var(--navy);
        transform: translateY(-2px);
        box-shadow: 0 14px 30px rgba(36,87,214,.28);
    }

    .tr .tr-btn-primary:disabled {
        background: #7f9bd8;
        box-shadow: none;
        transform: none;
        cursor: wait;
    }

    .tr .tr-btn-ghost {
        background: transparent;
        border-color: var(--line);
        color: #40536a;
    }

    .tr .tr-btn-ghost:hover {
        border-color: var(--royal);
        color: var(--royal);
    }

    .tr .tr-btn-ghost:hover svg {
        transform: translateX(-3px);
    }

    @keyframes tr-spin {
        to { transform: rotate(360deg); }
    }

    .tr .is-spin {
        animation: tr-spin 1s linear infinite;
    }

    .tr-bottom {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-top: 22px;
        color: var(--slate);
        font-size: 13px;
        line-height: 1.6;
    }

    .tr-bottom::before {
        content: "";
        width: 8px;
        height: 8px;
        flex: 0 0 auto;
        border-radius: 50%;
        background: var(--cyan);
    }

    /* RESPONSIVE */
    @media (max-width: 1000px) {
        .tr-hero-grid {
            grid-template-columns: 1fr;
        }

        .tr-section {
            grid-template-columns: 1fr;
            gap: 22px;
            padding: 30px 0;
        }

        .tr-section-head {
            position: static;
        }
    }

    @media (max-width: 640px) {
        .tr-hero {
            border-radius: 18px;
        }

        .tr-grid {
            grid-template-columns: 1fr;
            gap: 20px;
        }

        .tr-duration-row {
            grid-template-columns: 1fr;
            gap: 20px;
        }

        .tr-full {
            grid-column: auto;
        }

        .tr .tr-control {
            height: 54px;
        }

        .tr-footer {
            flex-direction: column;
            align-items: stretch;
        }

        .tr-actions {
            flex-direction: column-reverse;
            align-items: stretch;
        }

        .tr .tr-btn {
            width: 100%;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .tr *, .tr *::before, .tr *::after {
            animation: none !important;
            transition-duration: .01ms !important;
        }

        .tr.is-js [data-reveal] {
            opacity: 1;
            transform: none;
        }
    }
</style>

@php
    /*
    |--------------------------------------------------------------------------
    | FILTER DAFTAR PELATIHAN
    |--------------------------------------------------------------------------
    | Filter dari halaman index dibawa lewat form agar setelah menyimpan
    | pengguna kembali ke daftar dengan filter yang sama.
    */

    $listFilters = collect(request()->only([
        'search',
        'year',
        'training_name',
        'province',
        'district',
        'training_form',
        'funding_source',
    ]))->filter(fn ($value) => filled($value))->all();

    /*
    |--------------------------------------------------------------------------
    | TANGGAL
    |--------------------------------------------------------------------------
    */

    $dateValue = function ($date) {
        if (!$date) {
            return '';
        }

        try {
            return \Carbon\Carbon::parse($date)->format('Y-m-d');
        } catch (\Throwable $e) {
            return '';
        }
    };

    /*
    |--------------------------------------------------------------------------
    | DURASI
    |--------------------------------------------------------------------------
    | duration_days   = durasi hasil hitung / import Excel
    | duration_manual = durasi yang diubah secara manual
    */

    $importedDuration = $training->duration_days;

    $effectiveDuration = $training->effective_duration
        ?? $training->duration_manual
        ?? $training->duration_days;

    $isManual = (bool) ($training->is_duration_manual
        ?? filled($training->duration_manual));

    $hasImportedDuration = $importedDuration !== null;

    $durationValue = old('duration_manual', $effectiveDuration);

    /*
    |--------------------------------------------------------------------------
    | BENTUK PELATIHAN
    |--------------------------------------------------------------------------
    | Pilihan tetap: Kerja Sama dan Mandiri (sama dengan filter di index).
    | Nilai lama yang berbeda tetap ditampilkan agar tidak hilang.
    */

    $formOptions = ['Kerja Sama', 'Mandiri'];

    $normalizeForm = fn ($value) => str_replace(
        ' ',
        '',
        mb_strtolower(trim((string) $value))
    );

    $currentForm = trim((string) old('training_form', $training->training_form));

    if ($currentForm === '-') {
        $currentForm = '';
    }

    $matchedForm = collect($formOptions)->first(
        fn ($option) => $normalizeForm($option) === $normalizeForm($currentForm)
    );

    $selectedForm = $matchedForm ?? $currentForm;

    /*
    |--------------------------------------------------------------------------
    | PROVINSI & KABUPATEN/KOTA PELATIHAN
    |--------------------------------------------------------------------------
    | Kolom di database: trainings.province_id dan trainings.district.
    | Kabupaten/kota dipilih dari Master Data sesuai provinsi.
    */

    $provinceId = old('province_id', $training->province_id);

    $selectedDistrict = trim((string) old('district', $training->district));

    if ($selectedDistrict === '-') {
        $selectedDistrict = '';
    }

    $districtData = $districts->map(fn ($district) => [
        'name' => $district->name,
        'province_id' => (int) $district->province_id,
    ])->values();

    $visibleDistricts = $districtData->filter(
        fn ($district) => (string) $district['province_id'] === (string) $provinceId
    );

    $districtKnown = $visibleDistricts->contains(
        fn ($district) => mb_strtolower(trim($district['name']))
            === mb_strtolower($selectedDistrict)
    );
@endphp

<div class="tr" id="tr">

    <div class="tr-progress" id="trProgress" aria-hidden="true"></div>

    {{-- HERO --}}
    <header class="tr-hero" data-reveal>
        <div class="tr-orbit" aria-hidden="true"></div>

        <span class="tr-eyebrow">Data Master / Pelatihan</span>

        <div class="tr-hero-grid">

            <div>
                <h1>Edit <span>Pelatihan</span></h1>

                <p>
                    Perbarui informasi pelatihan untuk memastikan seluruh
                    data tersimpan dengan lengkap dan sesuai dengan data
                    yang tercantum pada file Excel.
                </p>
            </div>

            <div class="tr-current">
                <p class="tr-current-label">Pelatihan yang diedit</p>

                <strong>{{ $training->name ?: '-' }}</strong>

                <span class="tr-tag">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <path d="M12 20h9"/>
                        <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/>
                    </svg>
                    Mode: Perubahan Data
                </span>
            </div>

        </div>
    </header>

    {{-- VALIDATION ERRORS --}}
    @if ($errors->any())
        <div class="tr-alert" role="alert">
            <svg viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round"
                 aria-hidden="true">
                <circle cx="12" cy="12" r="10"/>
                <path d="M12 8v4"/>
                <path d="M12 16h.01"/>
            </svg>

            <div>
                <strong>Periksa kembali data yang dimasukkan.</strong>

                <span>Ada beberapa bagian yang perlu diperbaiki:</span>

                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    {{-- FORM EDIT --}}
    <form
        id="trainingForm"
        action="{{ route('trainings.update', $training) }}"
        method="POST"
    >
        @csrf
        @method('PUT')

        {{-- Bawa filter daftar agar kembali ke daftar yang sama --}}
        @foreach ($listFilters as $filterKey => $filterValue)
            <input type="hidden" name="{{ $filterKey }}" value="{{ $filterValue }}">
        @endforeach

        {{-- 01 INFORMASI PELATIHAN --}}
        <section class="tr-section" data-reveal aria-labelledby="trInfo">

            <div class="tr-section-head">
                <span class="tr-num">01</span>
                <h2 id="trInfo">Informasi Pelatihan</h2>
                <p>
                    Identitas, bentuk, instansi, dan klasifikasi
                    program pelatihan.
                </p>
            </div>

            <div class="tr-grid">

                {{-- NAMA PELATIHAN --}}
                <div class="tr-field tr-full">
                    <label for="name">
                        Nama Pelatihan
                        <span class="tr-req" aria-hidden="true">*</span>
                    </label>

                    <input
                        id="name"
                        type="text"
                        name="name"
                        value="{{ old('name', $training->name) }}"
                        maxlength="255"
                        class="tr-control @error('name') input-error @enderror"
                        placeholder="Contoh: Pelatihan Kepemimpinan Administrator"
                        autocomplete="off"
                        required
                        @error('name') aria-invalid="true" @enderror
                    >

                    @error('name')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror
                </div>

                {{-- BENTUK PELATIHAN --}}
                <div class="tr-field">
                    <label for="training_form">Bentuk Pelatihan</label>

                    <select
                        id="training_form"
                        name="training_form"
                        class="tr-control @error('training_form') input-error @enderror"
                        @error('training_form') aria-invalid="true" @enderror
                    >
                        <option value="">Pilih bentuk pelatihan</option>

                        @foreach ($formOptions as $option)
                            <option
                                value="{{ $option }}"
                                @selected($selectedForm === $option)
                            >
                                {{ $option }}
                            </option>
                        @endforeach

                        @if ($selectedForm !== '' && !in_array($selectedForm, $formOptions, true))
                            <option value="{{ $selectedForm }}" selected>
                                {{ $selectedForm }}
                            </option>
                        @endif
                    </select>

                    @error('training_form')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror
                </div>

                {{-- KATEGORI --}}
                <div class="tr-field">
                    <label for="training_category_id">
                        Kategori Pelatihan
                        <span class="tr-req" aria-hidden="true">*</span>
                    </label>

                    <select
                        id="training_category_id"
                        name="training_category_id"
                        class="tr-control @error('training_category_id') input-error @enderror"
                        required
                        @error('training_category_id') aria-invalid="true" @enderror
                    >
                        <option value="">Pilih kategori pelatihan</option>

                        @foreach ($categories as $category)
                            <option
                                value="{{ $category->id }}"
                                @selected(
                                    (string) old(
                                        'training_category_id',
                                        $training->training_category_id
                                    ) === (string) $category->id
                                )
                            >
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>

                    @error('training_category_id')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror
                </div>

                {{-- INSTANSI --}}
                <div class="tr-field tr-full">
                    <label for="institution">Instansi</label>

                    <input
                        id="institution"
                        type="text"
                        name="institution"
                        value="{{ old('institution', $training->institution) }}"
                        maxlength="255"
                        class="tr-control @error('institution') input-error @enderror"
                        placeholder="Masukkan nama instansi"
                        @error('institution') aria-invalid="true" @enderror
                    >

                    @error('institution')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror
                </div>

                {{-- ANGKATAN --}}
                <div class="tr-field">
                    <label for="batch_number">Angkatan</label>

                    <input
                        id="batch_number"
                        type="text"
                        name="batch_number"
                        value="{{ old('batch_number', $training->batch_number) }}"
                        maxlength="100"
                        class="tr-control @error('batch_number') input-error @enderror"
                        placeholder="Masukkan nomor angkatan"
                        @error('batch_number') aria-invalid="true" @enderror
                    >

                    @error('batch_number')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror
                </div>

            </div>
        </section>

        {{-- 02 PENYELENGGARAAN --}}
        <section class="tr-section" data-reveal aria-labelledby="trOrg">

            <div class="tr-section-head">
                <span class="tr-num">02</span>
                <h2 id="trOrg">Penyelenggaraan</h2>
                <p>
                    Informasi penyelenggara, sumber dana, serta lokasi
                    provinsi dan kabupaten/kota pelaksanaan pelatihan.
                </p>
            </div>

            <div class="tr-grid">

                {{-- PENYELENGGARA --}}
                <div class="tr-field tr-full">
                    <label for="organizer">Penyelenggara</label>

                    <input
                        id="organizer"
                        type="text"
                        name="organizer"
                        value="{{ old('organizer', $training->organizer) }}"
                        maxlength="255"
                        class="tr-control @error('organizer') input-error @enderror"
                        placeholder="Nama instansi penyelenggara"
                        @error('organizer') aria-invalid="true" @enderror
                    >

                    @error('organizer')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror
                </div>

                {{-- SUMBER DANA --}}
                <div class="tr-field tr-full">
                    <label for="funding_source">Sumber Dana</label>

                    @php
                        $selectedFunding = old('funding_source', $training->funding_source);
                    @endphp

                    <select
                        id="funding_source"
                        name="funding_source"
                        class="tr-control @error('funding_source') input-error @enderror"
                        @error('funding_source') aria-invalid="true" @enderror
                    >
                        <option value="">Pilih sumber dana</option>

                        @foreach ($fundingSources as $source)
                            <option
                                value="{{ $source->name }}"
                                @selected(trim((string) $selectedFunding) === trim($source->name))
                            >
                                {{ $source->name }}
                            </option>
                        @endforeach

                        @if (
                            filled($selectedFunding) &&
                            !$fundingSources->contains(fn ($source) => trim($source->name) === trim((string) $selectedFunding))
                        )
                            <option value="{{ $selectedFunding }}" selected>
                                {{ $selectedFunding }}
                            </option>
                        @endif
                    </select>

                    @error('funding_source')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror
                </div>

                {{-- PROVINSI PELATIHAN --}}
                <div class="tr-field">
                    <label for="province_id">Provinsi Pelatihan</label>

                    <select
                        id="province_id"
                        name="province_id"
                        class="tr-control @error('province_id') input-error @enderror"
                        @error('province_id') aria-invalid="true" @enderror
                    >
                        <option value="">Pilih provinsi pelatihan</option>

                        @foreach ($provinces as $province)
                            <option
                                value="{{ $province->id }}"
                                @selected((string) $provinceId === (string) $province->id)
                            >
                                {{ $province->name }}
                            </option>
                        @endforeach
                    </select>

                    @error('province_id')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror
                </div>

                {{-- KABUPATEN/KOTA PELATIHAN --}}
                <div class="tr-field">
                    <label for="district">Kabupaten/Kota Pelatihan</label>

                    <select
                        id="district"
                        name="district"
                        class="tr-control @error('district') input-error @enderror"
                        data-selected="{{ $selectedDistrict }}"
                        @disabled(!$provinceId)
                        @error('district') aria-invalid="true" @enderror
                    >
                        <option value="">
                            {{ $provinceId ? 'Pilih kabupaten/kota (opsional)' : 'Pilih provinsi terlebih dahulu' }}
                        </option>

                        @foreach ($visibleDistricts as $district)
                            <option
                                value="{{ $district['name'] }}"
                                @selected(
                                    mb_strtolower(trim($district['name']))
                                    === mb_strtolower($selectedDistrict)
                                )
                            >
                                {{ $district['name'] }}
                            </option>
                        @endforeach

                        @if ($selectedDistrict !== '' && !$districtKnown)
                            <option value="{{ $selectedDistrict }}" selected>
                                {{ $selectedDistrict }}
                            </option>
                        @endif
                    </select>

                    @error('district')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror

                    <p class="tr-hint">
                        Lokasi pelaksanaan pelatihan, bukan kabupaten/kota
                        asal peserta. Boleh dikosongkan.
                    </p>
                </div>

            </div>
        </section>

        {{-- 03 WAKTU DAN DURASI --}}
        <section class="tr-section" data-reveal aria-labelledby="trTime">

            <div class="tr-section-head">
                <span class="tr-num">03</span>
                <h2 id="trTime">Waktu &amp; Durasi</h2>
                <p>
                    Atur jadwal pelaksanaan, durasi hari, dan jumlah
                    jam pelajaran.
                </p>
            </div>

            <div class="tr-grid">

                {{-- TANGGAL MULAI --}}
                <div class="tr-field">
                    <label for="start_date">
                        Tanggal Mulai
                        <span class="tr-req" aria-hidden="true">*</span>
                    </label>

                    <input
                        id="start_date"
                        type="date"
                        name="start_date"
                        value="{{ old('start_date', $dateValue($training->start_date)) }}"
                        class="tr-control @error('start_date') input-error @enderror"
                        required
                        @error('start_date') aria-invalid="true" @enderror
                    >

                    @error('start_date')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror
                </div>

                {{-- TANGGAL SELESAI --}}
                <div class="tr-field">
                    <label for="end_date">Tanggal Selesai</label>

                    <input
                        id="end_date"
                        type="date"
                        name="end_date"
                        value="{{ old('end_date', $dateValue($training->end_date)) }}"
                        class="tr-control @error('end_date') input-error @enderror"
                        @error('end_date') aria-invalid="true" @enderror
                    >

                    @error('end_date')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror
                </div>

                {{-- DURASI MANUAL --}}
                <div class="tr-field tr-full" id="duration_manual_anchor">

                    <div
                        class="tr-duration-box {{ $isManual ? 'is-manual' : '' }}"
                        id="durationBox"
                    >

                        <div class="tr-duration-row">

                            <div class="tr-field">

                                <label for="duration_manual">
                                    Durasi (Hari)

                                    <span
                                        class="tr-badge"
                                        id="durationBadge"
                                        @unless ($isManual) hidden @endunless
                                    >
                                        Diubah Manual
                                    </span>
                                </label>

                                <div class="tr-suffix-wrap">
                                    <input
                                        id="duration_manual"
                                        type="number"
                                        name="duration_manual"
                                        value="{{ $durationValue }}"
                                        min="0"
                                        max="365"
                                        step="1"
                                        data-original="{{ $importedDuration ?? '' }}"
                                        class="tr-control @error('duration_manual') input-error @enderror"
                                        placeholder="Contoh: 5"
                                        @error('duration_manual') aria-invalid="true" @enderror
                                    >

                                    <span class="tr-suffix" aria-hidden="true">
                                        Hari
                                    </span>
                                </div>

                                @error('duration_manual')
                                    <p class="tr-error">{{ $message }}</p>
                                @enderror

                                <p class="tr-hint" id="durationHint">
                                    @if ($hasImportedDuration)
                                        Durasi asli:
                                        <b id="durationOriginalText">{{ $importedDuration }} hari</b>.
                                    @else
                                        Belum ada durasi asli dari tanggal/Excel.
                                    @endif

                                    Ubah durasi jika terdapat hari libur,
                                    tanggal merah, atau hari nonaktif.

                                    Perubahan durasi tidak mengubah tanggal
                                    mulai dan tanggal selesai.
                                </p>

                                @if ($hasImportedDuration)
                                    <button
                                        type="button"
                                        class="tr-reset"
                                        id="resetDuration"
                                        @unless ($isManual) hidden @endunless
                                    >
                                        Kembalikan ke durasi asli
                                        (<span id="resetDurationValue">{{ $importedDuration }}</span> hari)
                                    </button>
                                @endif

                            </div>

                        </div>

                    </div>
                </div>

                {{-- JPL --}}
                <div class="tr-field">
                    <label for="jpl">Jumlah Jam Pelajaran (JPL)</label>

                    <div class="tr-suffix-wrap">
                        <input
                            id="jpl"
                            type="number"
                            name="jpl"
                            value="{{ old('jpl', $training->jpl) }}"
                            min="0"
                            step="1"
                            class="tr-control @error('jpl') input-error @enderror"
                            placeholder="Contoh: 40"
                            @error('jpl') aria-invalid="true" @enderror
                        >

                        <span class="tr-suffix" aria-hidden="true">
                            JPL
                        </span>
                    </div>

                    @error('jpl')
                        <p class="tr-error">{{ $message }}</p>
                    @enderror
                </div>

            </div>
        </section>

        {{-- AKSI FORM --}}
        <div class="tr-footer" data-reveal>

            <div class="tr-note">
                <b>*</b> Wajib diisi
            </div>

            <div class="tr-actions">

                <a href="{{ route('trainings.index', $listFilters) }}"
                   class="tr-btn tr-btn-ghost">

                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <path d="m15 18-6-6 6-6"/>
                    </svg>

                    Batal
                </a>

                <button
                    type="submit"
                    class="tr-btn tr-btn-primary"
                    id="saveTrainingButton"
                >
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <path d="M5 12.5 9.5 17 19 7"/>
                    </svg>

                    <span>Simpan Perubahan</span>
                </button>

            </div>

        </div>

    </form>

    <div class="tr-bottom" data-reveal>
        Pastikan seluruh informasi pelatihan sudah benar sebelum
        menyimpan perubahan.
    </div>

</div>

<script>
(function () {
    const DISTRICTS = @json($districtData);

    function initializeTrainingForm() {
        const page = document.getElementById('tr');

        if (!page || page.dataset.initialized === 'true') {
            return;
        }

        page.dataset.initialized = 'true';

        const reduceMotion = window.matchMedia(
            '(prefers-reduced-motion: reduce)'
        ).matches;

        /* SCROLL REVEAL */
        if ('IntersectionObserver' in window && !reduceMotion) {
            page.classList.add('is-js');

            const observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-in');
                        observer.unobserve(entry.target);
                    }
                });
            }, {
                threshold: .1,
                rootMargin: '0px 0px -40px 0px'
            });

            page.querySelectorAll('[data-reveal]').forEach(function (element) {
                observer.observe(element);
            });
        }

        /* SCROLL PROGRESS */
        const progressBar = document.getElementById('trProgress');
        let ticking = false;

        function updateProgress() {
            const maxScroll =
                document.documentElement.scrollHeight - window.innerHeight;

            const ratio = maxScroll > 0
                ? window.scrollY / maxScroll
                : 0;

            progressBar.style.transform =
                'scaleX(' + Math.min(Math.max(ratio, 0), 1) + ')';

            ticking = false;
        }

        window.addEventListener('scroll', function () {
            if (!ticking) {
                ticking = true;
                requestAnimationFrame(updateProgress);
            }
        }, { passive: true });

        updateProgress();

        /* KABUPATEN/KOTA MENGIKUTI PROVINSI */
        const provinceSelect = page.querySelector('#province_id');
        const districtSelect = page.querySelector('#district');

        function buildDistrictOptions(keepSelected) {
            if (!provinceSelect || !districtSelect) {
                return;
            }

            const provinceId = provinceSelect.value;
            const selected = keepSelected
                ? (districtSelect.dataset.selected || '').trim()
                : '';

            districtSelect.innerHTML = '';

            const placeholder = document.createElement('option');
            placeholder.value = '';

            if (!provinceId) {
                placeholder.textContent = 'Pilih provinsi terlebih dahulu';
                districtSelect.appendChild(placeholder);
                districtSelect.disabled = true;
                return;
            }

            placeholder.textContent = 'Pilih kabupaten/kota (opsional)';
            districtSelect.appendChild(placeholder);
            districtSelect.disabled = false;

            let found = false;

            DISTRICTS
                .filter(function (item) {
                    return String(item.province_id) === String(provinceId);
                })
                .forEach(function (item) {
                    const option = document.createElement('option');
                    option.value = item.name;
                    option.textContent = item.name;

                    if (
                        selected !== '' &&
                        item.name.trim().toLowerCase() === selected.toLowerCase()
                    ) {
                        option.selected = true;
                        found = true;
                    }

                    districtSelect.appendChild(option);
                });

            /* Nilai lama yang tidak ada di Master Data tetap ditampilkan */
            if (selected !== '' && !found) {
                const legacy = document.createElement('option');
                legacy.value = selected;
                legacy.textContent = selected;
                legacy.selected = true;
                districtSelect.appendChild(legacy);
            }
        }

        if (provinceSelect && districtSelect) {
            provinceSelect.addEventListener('change', function () {
                districtSelect.dataset.selected = '';
                buildDistrictOptions(false);
            });
        }

        /* DURASI */
        const startInput = page.querySelector('#start_date');
        const endInput = page.querySelector('#end_date');
        const durationInput = page.querySelector('#duration_manual');
        const durationBox = page.querySelector('#durationBox');
        const durationBadge = page.querySelector('#durationBadge');
        const resetButton = page.querySelector('#resetDuration');
        const resetValue = page.querySelector('#resetDurationValue');
        const originalText = page.querySelector('#durationOriginalText');

        function isManualNow() {
            if (!durationInput) {
                return false;
            }

            const original = durationInput.dataset.original;
            const current = durationInput.value;

            return (
                original !== '' &&
                current !== '' &&
                Number(current) !== Number(original)
            );
        }

        function refreshDurationState() {
            if (!durationInput) {
                return;
            }

            const manual = isManualNow();

            if (durationBox) {
                durationBox.classList.toggle('is-manual', manual);
            }

            if (durationBadge) {
                durationBadge.hidden = !manual;
            }

            if (resetButton) {
                resetButton.hidden = !manual;
            }
        }

        function calculateDays() {
            if (!startInput || !endInput || !startInput.value || !endInput.value) {
                return null;
            }

            const start = new Date(startInput.value + 'T00:00:00');
            const end = new Date(endInput.value + 'T00:00:00');

            if (isNaN(start) || isNaN(end) || end < start) {
                return null;
            }

            return Math.round((end - start) / 86400000) + 1;
        }

        /*
         * Saat tanggal berubah dan durasi belum diubah manual,
         * durasi mengikuti hasil hitung tanggal baru.
         */
        function onDatesChange() {
            if (!durationInput) {
                return;
            }

            const days = calculateDays();

            if (days === null) {
                return;
            }

            const wasManual = isManualNow();

            durationInput.dataset.original = String(days);

            if (!wasManual) {
                durationInput.value = String(days);
            }

            if (resetValue) {
                resetValue.textContent = days;
            }

            if (originalText) {
                originalText.textContent = days + ' hari';
            }

            refreshDurationState();
        }

        if (durationInput) {
            durationInput.addEventListener('input', refreshDurationState);
            refreshDurationState();
        }

        if (startInput) {
            startInput.addEventListener('change', onDatesChange);
        }

        if (endInput) {
            endInput.addEventListener('change', onDatesChange);
        }

        if (resetButton && durationInput) {
            resetButton.addEventListener('click', function () {
                durationInput.value = durationInput.dataset.original;

                refreshDurationState();

                durationInput.focus();
            });
        }

        /* PENCEGAHAN SUBMIT BERULANG */
        const form = page.querySelector('#trainingForm');
        const submitButton = page.querySelector('#saveTrainingButton');

        if (!form || !submitButton) {
            return;
        }

        const originalButtonContent = submitButton.innerHTML;

        form.addEventListener('submit', function () {
            if (!form.checkValidity()) {
                return;
            }

            if (submitButton.disabled) {
                return;
            }

            submitButton.disabled = true;

            submitButton.innerHTML = `
                <svg class="is-spin"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="2"
                     stroke-linecap="round"
                     stroke-linejoin="round"
                     aria-hidden="true">
                    <path d="M21 12a9 9 0 1 1-6.22-8.56"/>
                </svg>

                <span>Menyimpan data...</span>
            `;
        });

        /* PULIHKAN TOMBOL SAAT KEMBALI KE HALAMAN */
        window.addEventListener('pageshow', function () {
            submitButton.disabled = false;
            submitButton.innerHTML = originalButtonContent;
        });

        /* ANCHOR #duration_manual DARI TOMBOL "EDIT DURASI" */
        if (window.location.hash === '#duration_manual' && durationInput) {
            setTimeout(function () {
                durationInput.scrollIntoView({
                    behavior: reduceMotion ? 'auto' : 'smooth',
                    block: 'center'
                });

                durationInput.focus();
            }, 250);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            initializeTrainingForm
        );
    } else {
        initializeTrainingForm();
    }
})();
</script>

@endsection