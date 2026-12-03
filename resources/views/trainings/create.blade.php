
@extends('layouts.app')

@section('title', 'Tambah Pelatihan')

@section('content')

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Sora:wght@500;600;700;800&display=swap" rel="stylesheet">

<style>
    .training-create {
        --navy: #081B33;
        --midnight: #0B2545;
        --royal: #2457D6;
        --electric: #3478F6;
        --cyan: #38C6E8;
        --soft: #EAF2FF;
        --ice: #F3F7FC;
        --slate: #64748B;
        --text: #14243A;
        --border: #E1E9F2;
        --danger: #B42335;
        --danger-bg: #FFF1F2;
        --danger-line: #F7D1D5;
        --font-display: "Sora", "Segoe UI", Arial, sans-serif;
        --font-body: "Plus Jakarta Sans", "Segoe UI", Arial, sans-serif;
        --ease: cubic-bezier(.2, .7, .2, 1);

        width: 100%;
        color: var(--text);
        font-family: var(--font-body);
        font-size: 14px;
        line-height: 1.65;
    }

    .training-create *,
    .training-create *::before,
    .training-create *::after {
        box-sizing: border-box;
    }

    .training-create button,
    .training-create input,
    .training-create select,
    .training-create textarea {
        font: inherit;
    }

    .training-create .page-heading {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        margin-bottom: 24px;
        padding: clamp(25px, 4vw, 38px);
        border-radius: 22px;
        color: #fff;
        background: linear-gradient(120deg, var(--navy), var(--midnight) 60%, #173d86);
        animation: createRise .6s var(--ease) both;
    }

    .training-create .page-heading::after {
        content: "";
        position: absolute;
        z-index: -1;
        right: -70px;
        top: -120px;
        width: 300px;
        height: 300px;
        border-radius: 50%;
        background: var(--royal);
        opacity: .4;
        filter: blur(55px);
    }

    .training-create .heading-content h1 {
        margin: 0 0 9px;
        font-family: var(--font-display);
        font-size: clamp(1.8rem, 4vw, 2.5rem);
        line-height: 1.2;
        font-weight: 800;
        letter-spacing: -.035em;
    }

    .training-create .heading-content p {
        max-width: 580px;
        margin: 0;
        color: rgba(255,255,255,.8);
        font-size: 14px;
        line-height: 1.8;
    }

    .training-create .heading-icon {
        display: grid;
        place-items: center;
        flex: none;
        width: 64px;
        height: 64px;
        border: 1px solid rgba(255,255,255,.2);
        border-radius: 18px;
        background: rgba(255,255,255,.1);
        color: var(--cyan);
        font-size: 30px;
    }

    .training-create .heading-icon svg {
        width: 30px;
        height: 30px;
        fill: none;
        stroke: currentColor;
        stroke-width: 1.7;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .training-create .content-card {
        overflow: hidden;
        border: 1px solid var(--border);
        border-radius: 20px;
        background: #fff;
        box-shadow: 0 16px 40px rgba(8,27,51,.06);
    }

    .training-create .card-heading {
        padding: 21px 26px;
        border-bottom: 1px solid var(--border);
        background: #fff;
    }

    .training-create .card-heading h2 {
        margin: 0 0 4px;
        color: var(--navy);
        font-family: var(--font-display);
        font-size: 16px;
        font-weight: 700;
    }

    .training-create .card-heading p {
        margin: 0;
        color: var(--slate);
        font-size: 13px;
    }

    .training-create .form-body {
        padding: clamp(20px, 4vw, 30px);
    }

    .training-create .alert {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        margin-bottom: 22px;
        padding: 15px 17px;
        border: 1px solid var(--danger-line);
        border-radius: 13px;
        background: var(--danger-bg);
        color: var(--danger);
        font-size: 13px;
    }

    .training-create .alert svg {
        flex: none;
        width: 20px;
        height: 20px;
        margin-top: 2px;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
    }

    .training-create .alert ul {
        margin: 6px 0 0;
        padding-left: 19px;
    }

    .training-create .form-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 21px 20px;
    }

    .training-create .form-group {
        min-width: 0;
    }

    .training-create .form-group.full {
        grid-column: 1 / -1;
    }

    .training-create .form-group label {
        display: block;
        margin-bottom: 8px;
        color: var(--navy);
        font-family: var(--font-display);
        font-size: 13px;
        font-weight: 600;
    }

    .training-create .required {
        color: var(--danger);
    }

    .training-create .form-control {
        display: block;
        width: 100%;
        min-height: 49px;
        padding: 11px 14px;
        border: 1.5px solid var(--border);
        border-radius: 11px;
        outline: none;
        background: var(--ice);
        color: var(--text);
        font-family: var(--font-body);
        font-size: 13px;
        transition: border-color .2s, box-shadow .2s, background .2s;
    }

    .training-create textarea.form-control {
        min-height: 115px;
        resize: vertical;
    }

    .training-create .form-control::placeholder {
        color: #94A3B8;
    }

    .training-create .form-control:hover {
        border-color: #C5D3E4;
    }

    .training-create .form-control:focus {
        border-color: var(--electric);
        background: #fff;
        box-shadow: 0 0 0 4px rgba(52,120,246,.13);
    }

    .training-create .form-control.input-error {
        border-color: var(--danger);
        background: #FFFAFA;
    }

    .training-create .field-error {
        margin: 6px 0 0;
        color: var(--danger);
        font-size: 12px;
    }

    .training-create .province-info {
        display: flex;
        align-items: flex-start;
        gap: 9px;
        margin-top: 9px;
        padding: 11px 13px;
        border: 1px solid #D3E2FB;
        border-radius: 10px;
        background: var(--soft);
        color: #31558C;
        font-size: 12px;
        line-height: 1.6;
    }

    .training-create .province-info svg {
        flex: none;
        width: 17px;
        height: 17px;
        margin-top: 1px;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
    }

    .training-create .required-note {
        margin: 22px 0 0;
        color: var(--slate);
        font-size: 12px;
    }

    .training-create .required-note span {
        color: var(--danger);
    }

    .training-create .form-actions {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 11px;
        margin-top: 24px;
        padding-top: 22px;
        border-top: 1px solid var(--border);
    }

    .training-create .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 46px;
        padding: 10px 19px;
        border: 1.5px solid transparent;
        border-radius: 11px;
        font-family: var(--font-display);
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        transition: transform .2s var(--ease), box-shadow .2s, background .2s;
    }

    .training-create .btn:active {
        transform: scale(.97);
    }

    .training-create .btn-primary {
        color: #fff;
        background: linear-gradient(110deg, var(--royal), var(--electric));
        box-shadow: 0 8px 18px rgba(36,87,214,.23);
    }

    .training-create .btn-primary:hover {
        color: #fff;
        transform: translateY(-2px);
        box-shadow: 0 12px 24px rgba(36,87,214,.32);
    }

    .training-create .btn-secondary {
        color: var(--royal);
        border-color: #C5D6F5;
        background: #fff;
    }

    .training-create .btn-secondary:hover {
        background: var(--soft);
        transform: translateY(-2px);
    }

    .training-create .btn svg {
        width: 17px;
        height: 17px;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    @keyframes createRise {
        from {
            opacity: 0;
            transform: translateY(15px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @media (max-width: 700px) {
        .training-create .page-heading {
            padding: 24px 20px;
        }

        .training-create .heading-icon {
            width: 50px;
            height: 50px;
        }

        .training-create .form-grid {
            grid-template-columns: 1fr;
            gap: 17px;
        }

        .training-create .form-group.full {
            grid-column: auto;
        }

        .training-create .card-heading {
            padding: 18px 20px;
        }

        .training-create .form-body {
            padding: 20px;
        }

        .training-create .form-actions {
            flex-direction: column;
            align-items: stretch;
        }

        .training-create .form-actions .btn {
            width: 100%;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .training-create *,
        .training-create *::before,
        .training-create *::after {
            animation: none !important;
            transition-duration: .01ms !important;
        }
    }
</style>

<div class="training-create">

    {{-- HEADER --}}
    <header class="page-heading">
        <div class="heading-content">
            <h1>Tambah Pelatihan</h1>
            <p>
                Masukkan informasi program pelatihan, termasuk provinsi tempat
                program pelatihan diselenggarakan.
            </p>
        </div>

        <div class="heading-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24">
                <rect x="3" y="4" width="18" height="17" rx="2"/>
                <path d="M8 2v4m8-4v4M3 10h18"/>
                <path d="M12 14v4m-2-2h4"/>
            </svg>
        </div>
    </header>

    <section class="content-card">

        <div class="card-heading">
            <h2>Informasi Pelatihan</h2>
            <p>Lengkapi informasi berikut sebelum menyimpan data pelatihan.</p>
        </div>

        <div class="form-body">

            {{-- VALIDATION ERRORS --}}
            @if ($errors->any())
                <div class="alert" role="alert">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/>
                        <path d="M12 8v4"/>
                        <path d="M12 16h.01"/>
                    </svg>

                    <div>
                        <strong>Periksa kembali data yang dimasukkan.</strong>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <form action="{{ route('trainings.store') }}" method="POST">
                @csrf

                <div class="form-grid">

                    {{-- 1. NAMA PELATIHAN --}}
                    <div class="form-group full">
                        <label for="name">
                            Nama Pelatihan <span class="required">*</span>
                        </label>

                        <input
                            id="name"
                            type="text"
                            name="name"
                            value="{{ old('name') }}"
                            maxlength="255"
                            class="form-control @error('name') input-error @enderror"
                            required
                            placeholder="Contoh: Pelatihan Manajemen Puskesmas"
                        >

                        @error('name')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 2. KATEGORI --}}
                    <div class="form-group">
                        <label for="training_category_id">
                            Kategori Pelatihan <span class="required">*</span>
                        </label>

                        <select
                            id="training_category_id"
                            name="training_category_id"
                            class="form-control @error('training_category_id') input-error @enderror"
                            required
                        >
                            <option value="">-- Pilih Kategori Pelatihan --</option>

                            @foreach ($categories as $category)
                                <option
                                    value="{{ $category->id }}"
                                    @selected((string) old('training_category_id') === (string) $category->id)
                                >
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>

                        @error('training_category_id')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 3. PROVINSI PELATIHAN --}}
                    <div class="form-group">
                        <label for="province_id">
                            Provinsi Pelatihan <span class="required">*</span>
                        </label>

                        <select
                            id="province_id"
                            name="province_id"
                            class="form-control @error('province_id') input-error @enderror"
                            required
                        >
                            <option value="">-- Pilih Provinsi Pelatihan --</option>

                            @foreach ($provinces as $province)
                                <option
                                    value="{{ $province->id }}"
                                    @selected((string) old('province_id') === (string) $province->id)
                                >
                                    {{ $province->name }}
                                </option>
                            @endforeach
                        </select>

                        @error('province_id')
                            <p class="field-error">{{ $message }}</p>
                        @enderror

                        <div class="province-info">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"/>
                                <path d="M12 11v5"/>
                                <path d="M12 8h.01"/>
                            </svg>

                            <span>
                                Pilih provinsi lokasi/program pelatihan.
                                Data ini berbeda dari provinsi asal masing-masing peserta.
                            </span>
                        </div>
                    </div>

                    {{-- 4. NOMOR ANGKATAN --}}
                    <div class="form-group">
                        <label for="batch_number">Nomor Angkatan</label>

                        <input
                            id="batch_number"
                            type="text"
                            name="batch_number"
                            value="{{ old('batch_number') }}"
                            maxlength="100"
                            class="form-control @error('batch_number') input-error @enderror"
                            placeholder="Contoh: Angkatan 1"
                        >

                        @error('batch_number')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 5. SUMBER DANA --}}
                    <div class="form-group">
                        <label for="funding_source">Sumber Dana</label>

                        <select
                            id="funding_source"
                            name="funding_source"
                            class="form-control @error('funding_source') input-error @enderror"
                        >
                            <option value="">-- Pilih Sumber Dana --</option>

                            @foreach ($fundingSources as $source)
                                <option
                                    value="{{ $source->name }}"
                                    @selected(old('funding_source') === $source->name)
                                >
                                    {{ $source->name }}
                                </option>
                            @endforeach
                        </select>

                        @error('funding_source')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 6. PENYELENGGARA --}}
                    <div class="form-group">
                        <label for="organizer">Penyelenggara</label>

                        <input
                            id="organizer"
                            type="text"
                            name="organizer"
                            value="{{ old('organizer') }}"
                            maxlength="255"
                            class="form-control @error('organizer') input-error @enderror"
                            placeholder="Nama instansi penyelenggara"
                        >

                        @error('organizer')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 7. TANGGAL MULAI --}}
                    <div class="form-group">
                        <label for="start_date">
                            Tanggal Mulai <span class="required">*</span>
                        </label>

                        <input
                            id="start_date"
                            type="date"
                            name="start_date"
                            value="{{ old('start_date') }}"
                            class="form-control @error('start_date') input-error @enderror"
                            required
                        >

                        @error('start_date')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 8. TANGGAL SELESAI --}}
                    <div class="form-group">
                        <label for="end_date">Tanggal Selesai</label>

                        <input
                            id="end_date"
                            type="date"
                            name="end_date"
                            value="{{ old('end_date') }}"
                            class="form-control @error('end_date') input-error @enderror"
                        >

                        @error('end_date')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 9. JPL --}}
                    <div class="form-group">
                        <label for="jpl">JPL</label>

                        <input
                            id="jpl"
                            type="number"
                            name="jpl"
                            value="{{ old('jpl') }}"
                            min="0"
                            step="1"
                            class="form-control @error('jpl') input-error @enderror"
                            placeholder="Masukkan jumlah JPL"
                        >

                        @error('jpl')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- 10. KETERANGAN --}}
                    <div class="form-group full">
                        <label for="description">Keterangan</label>

                        <textarea
                            id="description"
                            name="description"
                            rows="4"
                            class="form-control @error('description') input-error @enderror"
                            placeholder="Masukkan keterangan tambahan pelatihan"
                        >{{ old('description') }}</textarea>

                        @error('description')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                </div>

                <p class="required-note">
                    <span>*</span> Wajib diisi.
                </p>

                {{-- FORM ACTIONS --}}
                <div class="form-actions">

                    <button type="submit" class="btn btn-primary">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/>
                            <path d="M17 21v-8H7v8"/>
                            <path d="M7 3v5h8"/>
                        </svg>
                        Simpan Pelatihan
                    </button>

                    <a href="{{ route('trainings.index') }}" class="btn btn-secondary">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="m15 18-6-6 6-6"/>
                            <path d="M9 12h12"/>
                        </svg>
                        Kembali
                    </a>

                </div>

            </form>
        </div>
    </section>

</div>

@endsection