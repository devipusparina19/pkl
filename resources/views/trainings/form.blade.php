
@extends('layouts.app')

@section('title', $training->exists ? 'Edit Pelatihan' : 'Tambah Pelatihan')

@section('content')

<style>
    .training-form-page {
        --tf-navy: #102b4e;
        --tf-blue: #2457d6;
        --tf-blue-hover: #1745b5;
        --tf-ink: #172b45;
        --tf-muted: #718096;
        --tf-line: #e2eaf3;
        --tf-bg: #f5f8fc;
        --tf-red: #c53030;

        width: 100%;
        color: var(--tf-ink);
    }

    .training-form-page *,
    .training-form-page *::before,
    .training-form-page *::after {
        box-sizing: border-box;
    }

    .tf-heading {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 20px;
        margin-bottom: 26px;
    }

    .tf-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 9px;
        margin-bottom: 10px;
        color: var(--tf-blue);
        font-size: 12px;
        font-weight: 800;
        letter-spacing: .13em;
    }

    .tf-eyebrow::before {
        content: "";
        width: 25px;
        height: 2px;
        background: var(--tf-blue);
    }

    .tf-heading h1 {
        margin: 0;
        color: var(--tf-navy);
        font-size: clamp(25px, 4vw, 36px);
        font-weight: 800;
        letter-spacing: -.04em;
        line-height: 1.2;
    }

    .tf-heading p {
        margin: 9px 0 0;
        color: var(--tf-muted);
        font-size: 14px;
        line-height: 1.7;
    }

    .tf-heading-tag {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 9px 15px;
        border: 1px solid #d9e6f8;
        border-radius: 999px;
        background: #edf4ff;
        color: var(--tf-blue);
        font-size: 12px;
        font-weight: 700;
    }

    .tf-panel {
        overflow: hidden;
        border: 1px solid var(--tf-line);
        border-radius: 20px;
        background: #fff;
        box-shadow: 0 10px 35px rgba(16, 43, 78, .055);
    }

    .tf-panel-header {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 24px 28px;
        border-bottom: 1px solid var(--tf-line);
        background: linear-gradient(135deg, #f8fbff, #fff);
    }

    .tf-panel-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        flex: 0 0 auto;
        border-radius: 13px;
        background: #eaf2ff;
        color: var(--tf-blue);
    }

    .tf-panel-icon svg {
        width: 22px;
        height: 22px;
    }

    .tf-panel-header h2 {
        margin: 0;
        color: var(--tf-navy);
        font-size: 17px;
        font-weight: 800;
    }

    .tf-panel-header p {
        margin: 3px 0 0;
        color: var(--tf-muted);
        font-size: 12px;
    }

    .tf-form-body {
        padding: 28px;
    }

    .tf-section-title {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0 0 20px;
        color: var(--tf-navy);
        font-size: 14px;
        font-weight: 800;
    }

    .tf-section-title::before {
        content: "";
        width: 4px;
        height: 19px;
        border-radius: 5px;
        background: var(--tf-blue);
    }

    .tf-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 22px;
    }

    .tf-field {
        min-width: 0;
    }

    .tf-full {
        grid-column: 1 / -1;
    }

    .tf-field label {
        display: block;
        margin-bottom: 8px;
        color: #40536a;
        font-size: 13px;
        font-weight: 700;
    }

    .tf-required {
        color: var(--tf-red);
    }

    .training-form-page .tf-control {
        display: block;
        width: 100%;
        min-width: 0;
        min-height: 48px;
        padding: 11px 14px;
        border: 1px solid var(--tf-line);
        border-radius: 11px;
        outline: none;
        background: #fff;
        color: var(--tf-ink);
        font-family: inherit;
        font-size: 14px;
        transition: border-color .2s, box-shadow .2s;
    }

    .training-form-page textarea.tf-control {
        min-height: 120px;
        resize: vertical;
    }

    .training-form-page .tf-control::placeholder {
        color: #a0aec0;
    }

    .training-form-page .tf-control:hover {
        border-color: #b8cbe2;
    }

    .training-form-page .tf-control:focus {
        border-color: var(--tf-blue);
        box-shadow: 0 0 0 4px rgba(36, 87, 214, .1);
    }

    .training-form-page .tf-control.is-invalid {
        border-color: #e58b8b;
        background: #fffafa;
    }

    .tf-error {
        display: block;
        margin-top: 7px;
        color: var(--tf-red);
        font-size: 12px;
        font-weight: 600;
        line-height: 1.5;
    }

    .tf-hint {
        display: block;
        margin-top: 7px;
        color: var(--tf-muted);
        font-size: 12px;
        line-height: 1.6;
    }

    .tf-info {
        display: flex;
        align-items: flex-start;
        gap: 11px;
        margin-top: 20px;
        padding: 14px 16px;
        border: 1px solid #dbe8fb;
        border-radius: 12px;
        background: #f2f7ff;
        color: #36577e;
        font-size: 12px;
        line-height: 1.7;
    }

    .tf-info svg {
        width: 18px;
        height: 18px;
        flex: 0 0 auto;
        margin-top: 1px;
    }

    .tf-divider {
        height: 1px;
        margin: 28px 0;
        border: 0;
        background: var(--tf-line);
    }

    .tf-alert {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        margin-bottom: 22px;
        padding: 16px 18px;
        border: 1px solid #fecaca;
        border-left: 4px solid #dc4545;
        border-radius: 12px;
        background: #fff5f5;
        color: #a12626;
        font-size: 13px;
    }

    .tf-alert svg {
        width: 20px;
        height: 20px;
        flex: 0 0 auto;
    }

    .tf-alert strong {
        display: block;
        margin-bottom: 5px;
    }

    .tf-alert ul {
        margin: 5px 0 0;
        padding-left: 18px;
    }

    .tf-actions {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
        margin-top: 28px;
        padding-top: 22px;
        border-top: 1px solid var(--tf-line);
    }

    .tf-actions-note {
        color: var(--tf-muted);
        font-size: 12px;
    }

    .tf-actions-buttons {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .training-form-page .tf-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 9px;
        min-height: 46px;
        padding: 11px 22px;
        border: 1px solid transparent;
        border-radius: 999px;
        font-family: inherit;
        font-size: 13px;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
        transition: background .2s, border-color .2s, transform .2s;
    }

    .tf-btn svg {
        width: 17px;
        height: 17px;
    }

    .training-form-page .tf-btn:active {
        transform: scale(.98);
    }

    .training-form-page .tf-btn-light {
        border-color: var(--tf-line);
        background: #fff;
        color: #52657c;
    }

    .training-form-page .tf-btn-light:hover {
        border-color: #b6c9e0;
        background: #f8fbff;
    }

    .training-form-page .tf-btn-primary {
        background: var(--tf-blue);
        color: #fff;
    }

    .training-form-page .tf-btn-primary:hover {
        background: var(--tf-blue-hover);
    }

    .training-form-page .tf-btn-primary:disabled {
        opacity: .65;
        cursor: wait;
    }

    @media (max-width: 700px) {
        .tf-heading {
            align-items: flex-start;
        }

        .tf-heading-tag {
            display: none;
        }

        .tf-panel {
            border-radius: 15px;
        }

        .tf-panel-header {
            padding: 19px;
        }

        .tf-form-body {
            padding: 20px;
        }

        .tf-grid {
            grid-template-columns: 1fr;
            gap: 18px;
        }

        .tf-full {
            grid-column: auto;
        }

        .tf-actions {
            align-items: stretch;
            flex-direction: column;
        }

        .tf-actions-buttons {
            width: 100%;
            flex-direction: column-reverse;
        }

        .training-form-page .tf-btn {
            width: 100%;
        }

        .tf-actions-note {
            text-align: center;
        }
    }
</style>

<div class="training-form-page">

    {{-- HEADING --}}
    <div class="tf-heading">
        <div>
            <div class="tf-eyebrow">DATA MASTER</div>

            <h1>
                {{ $training->exists ? 'Edit Pelatihan' : 'Tambah Pelatihan' }}
            </h1>

            <p>
                Masukkan informasi kegiatan secara konsisten agar laporan akurat.
            </p>
        </div>

        <div class="tf-heading-tag">
            @if ($training->exists)
                <span>Mode Edit Data</span>
            @else
                <span>Data Pelatihan Baru</span>
            @endif
        </div>
    </div>

    {{-- VALIDATION SUMMARY --}}
    @if ($errors->any())
        <div class="tf-alert" role="alert">
            <svg viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round"
                 aria-hidden="true">
                <circle cx="12" cy="12" r="10"/>
                <path d="M12 8v4"/>
                <path d="M12 16h.01"/>
            </svg>

            <div>
                <strong>Periksa kembali data pelatihan.</strong>

                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    {{-- FORM PANEL --}}
    <div class="tf-panel">

        <div class="tf-panel-header">
            <div class="tf-panel-icon">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round"
                     aria-hidden="true">
                    <rect x="3" y="4" width="18" height="17" rx="2"/>
                    <path d="M8 2v4"/>
                    <path d="M16 2v4"/>
                    <path d="M3 10h18"/>
                    <path d="m9 16 2 2 4-4"/>
                </svg>
            </div>

            <div>
                <h2>Informasi Pelatihan</h2>
                <p>Lengkapi informasi kegiatan pelatihan berikut.</p>
            </div>
        </div>

        <div class="tf-form-body">

            <form
                id="trainingForm"
                method="POST"
                action="{{ $training->exists
                    ? route('trainings.update', $training)
                    : route('trainings.store') }}"
            >
                @csrf

                @if ($training->exists)
                    @method('PUT')
                @endif

                {{-- BAGIAN 1: IDENTITAS --}}
                <h3 class="tf-section-title">Identitas Pelatihan</h3>

                <div class="tf-grid">

                    {{-- KODE --}}
                    <div class="tf-field">
                        <label for="code">Kode / Angkatan</label>

                        <input
                            class="tf-control @error('code') is-invalid @enderror"
                            id="code"
                            name="code"
                            type="text"
                            value="{{ old('code', $training->code) }}"
                            placeholder="Masukkan kode atau angkatan"
                            maxlength="100"
                            @error('code') aria-invalid="true" @enderror
                        >

                        @error('code')
                            <small class="tf-error">{{ $message }}</small>
                        @enderror
                    </div>

                    {{-- NAMA --}}
                    <div class="tf-field">
                        <label for="name">
                            Nama Pelatihan <span class="tf-required">*</span>
                        </label>

                        <input
                            class="tf-control @error('name') is-invalid @enderror"
                            id="name"
                            name="name"
                            type="text"
                            value="{{ old('name', $training->name) }}"
                            placeholder="Masukkan nama pelatihan"
                            maxlength="255"
                            required
                            @error('name') aria-invalid="true" @enderror
                        >

                        @error('name')
                            <small class="tf-error">{{ $message }}</small>
                        @enderror
                    </div>

                    {{-- BIDANG --}}
                    <div class="tf-field">
                        <label for="field">Bidang Kesehatan</label>

                        <input
                            class="tf-control @error('field') is-invalid @enderror"
                            id="field"
                            name="field"
                            type="text"
                            value="{{ old('field', $training->field) }}"
                            placeholder="Contoh: Kesehatan Masyarakat"
                            maxlength="255"
                            @error('field') aria-invalid="true" @enderror
                        >

                        @error('field')
                            <small class="tf-error">{{ $message }}</small>
                        @enderror
                    </div>

                    {{-- PENYELENGGARA --}}
                    <div class="tf-field">
                        <label for="organizer">Penyelenggara</label>

                        <input
                            class="tf-control @error('organizer') is-invalid @enderror"
                            id="organizer"
                            name="organizer"
                            type="text"
                            value="{{ old('organizer', $training->organizer) }}"
                            placeholder="Nama instansi penyelenggara"
                            maxlength="255"
                            @error('organizer') aria-invalid="true" @enderror
                        >

                        @error('organizer')
                            <small class="tf-error">{{ $message }}</small>
                        @enderror
                    </div>

                </div>

                <hr class="tf-divider">

                {{-- BAGIAN 2: WAKTU --}}
                <h3 class="tf-section-title">Waktu dan Durasi</h3>

                <div class="tf-grid">

                    {{-- TANGGAL MULAI --}}
                    <div class="tf-field">
                        <label for="start_date">Tanggal Mulai</label>

                        <input
                            class="tf-control @error('start_date') is-invalid @enderror"
                            type="date"
                            id="start_date"
                            name="start_date"
                            value="{{ old('start_date', $training->start_date?->format('Y-m-d')) }}"
                            @error('start_date') aria-invalid="true" @enderror
                        >

                        @error('start_date')
                            <small class="tf-error">{{ $message }}</small>
                        @enderror
                    </div>

                    {{-- TANGGAL SELESAI --}}
                    <div class="tf-field">
                        <label for="end_date">Tanggal Selesai</label>

                        <input
                            class="tf-control @error('end_date') is-invalid @enderror"
                            type="date"
                            id="end_date"
                            name="end_date"
                            value="{{ old('end_date', $training->end_date?->format('Y-m-d')) }}"
                            @error('end_date') aria-invalid="true" @enderror
                        >

                        @error('end_date')
                            <small class="tf-error">{{ $message }}</small>
                        @enderror
                    </div>

                    {{-- DURASI --}}
                    <div class="tf-field">
                        <label for="duration_days">Durasi (Hari)</label>

                        <input
                            class="tf-control @error('duration_days') is-invalid @enderror"
                            type="number"
                            min="0"
                            max="3650"
                            step="1"
                            id="duration_days"
                            name="duration_days"
                            value="{{ old('duration_days', $training->duration_days ?? 0) }}"
                            placeholder="Masukkan durasi dalam hari"
                            @error('duration_days') aria-invalid="true" @enderror
                        >

                        @error('duration_days')
                            <small class="tf-error">{{ $message }}</small>
                        @enderror

                        <small class="tf-hint">
                            Masukkan total durasi kegiatan dalam hari.
                        </small>
                    </div>

                    {{-- LOKASI --}}
                    <div class="tf-field">
                        <label for="location">Lokasi</label>

                        <input
                            class="tf-control @error('location') is-invalid @enderror"
                            id="location"
                            name="location"
                            type="text"
                            value="{{ old('location', $training->location) }}"
                            placeholder="Masukkan lokasi pelatihan"
                            maxlength="255"
                            @error('location') aria-invalid="true" @enderror
                        >

                        @error('location')
                            <small class="tf-error">{{ $message }}</small>
                        @enderror
                    </div>

                </div>

                <hr class="tf-divider">

                {{-- BAGIAN 3: PROVINSI PELATIHAN --}}
                <h3 class="tf-section-title">Wilayah Pelatihan</h3>

                <div class="tf-grid">

                    <div class="tf-field tf-full">
                        <label for="province_id">
                            Provinsi Pelatihan
                        </label>

                        <select
                            class="tf-control @error('province_id') is-invalid @enderror"
                            id="province_id"
                            name="province_id"
                            @error('province_id') aria-invalid="true" @enderror
                        >
                            <option value="">-- Pilih Provinsi Pelatihan --</option>

                            @foreach ($provinces as $province)
                                <option
                                    value="{{ $province->id }}"
                                    @selected(
                                        (string) old(
                                            'province_id',
                                            $training->province_id
                                        ) === (string) $province->id
                                    )
                                >
                                    {{ $province->name }}
                                </option>
                            @endforeach
                        </select>

                        @error('province_id')
                            <small class="tf-error">{{ $message }}</small>
                        @enderror

                        <small class="tf-hint">
                            Pilih provinsi tempat pelatihan diselenggarakan.
                            Data ini berbeda dari provinsi asal peserta.
                        </small>
                    </div>

                </div>

                <div class="tf-info">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/>
                        <path d="M12 11v5"/>
                        <path d="M12 8h.01"/>
                    </svg>

                    <div>
                        <strong>Pemisahan data wilayah:</strong>
                        Provinsi Pelatihan disimpan pada
                        <strong>trainings.province_id</strong>.
                        Provinsi dan kabupaten asal peserta tetap disimpan
                        masing-masing pada <strong>participants.province</strong>
                        dan <strong>participants.district</strong>.
                        Mengubah provinsi pelatihan tidak mengubah wilayah asal peserta.
                    </div>
                </div>

                <hr class="tf-divider">

                {{-- BAGIAN 4: DESKRIPSI --}}
                <h3 class="tf-section-title">Deskripsi</h3>

                <div class="tf-grid">

                    <div class="tf-field tf-full">
                        <label for="description">Deskripsi Pelatihan</label>

                        <textarea
                            class="tf-control @error('description') is-invalid @enderror"
                            id="description"
                            name="description"
                            rows="4"
                            placeholder="Tuliskan keterangan atau deskripsi pelatihan..."
                            @error('description') aria-invalid="true" @enderror
                        >{{ old('description', $training->description) }}</textarea>

                        @error('description')
                            <small class="tf-error">{{ $message }}</small>
                        @enderror
                    </div>

                </div>

                {{-- AKSI --}}
                <div class="tf-actions">

                    <div class="tf-actions-note">
                        <span class="tf-required">*</span>
                        Pastikan data yang dimasukkan sudah benar.
                    </div>

                    <div class="tf-actions-buttons">

                        <a
                            class="tf-btn tf-btn-light"
                            href="{{ route('trainings.index') }}"
                        >
                            <svg viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2"
                                 stroke-linecap="round" stroke-linejoin="round"
                                 aria-hidden="true">
                                <path d="m15 18-6-6 6-6"/>
                            </svg>
                            Batal
                        </a>

                        <button
                            class="tf-btn tf-btn-primary"
                            type="submit"
                            id="saveTrainingButton"
                        >
                            <svg viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2"
                                 stroke-linecap="round" stroke-linejoin="round"
                                 aria-hidden="true">
                                <path d="M5 12.5 9.5 17 19 7"/>
                            </svg>

                            <span>
                                {{ $training->exists
                                    ? 'Simpan Perubahan'
                                    : 'Simpan Pelatihan' }}
                            </span>
                        </button>

                    </div>

                </div>

            </form>

        </div>
    </div>

</div>

<script>
(function () {
    const form = document.getElementById('trainingForm');
    const button = document.getElementById('saveTrainingButton');

    if (!form || !button || form.dataset.initialized === 'true') {
        return;
    }

    form.dataset.initialized = 'true';

    const originalContent = button.innerHTML;

    form.addEventListener('submit', function (event) {
        if (!form.checkValidity()) {
            return;
        }

        if (button.disabled) {
            event.preventDefault();
            return;
        }

        button.disabled = true;

        button.innerHTML = `
            <svg viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="2"
                 stroke-linecap="round"
                 stroke-linejoin="round"
                 style="animation: tf-spin 1s linear infinite"
                 aria-hidden="true">
                <path d="M21 12a9 9 0 1 1-6.22-8.56"/>
            </svg>
            <span>Menyimpan data...</span>
        `;
    });

    window.addEventListener('pageshow', function () {
        button.disabled = false;
        button.innerHTML = originalContent;
    });
})();
</script>

<style>
@keyframes tf-spin {
    to { transform: rotate(360deg); }
}
</style>

@endsection