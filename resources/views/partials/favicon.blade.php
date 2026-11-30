{{-- Favicon: logo Provinsi Kalimantan Selatan. Naikkan angka ?v= bila logo diganti. --}}
@php($faviconUrl = asset('images/' . rawurlencode('LOGO PROVINSI KALIMANTAN SELATAN.png')) . '?v=1')

<link rel="icon" type="image/png" sizes="any" href="{{ $faviconUrl }}">
<link rel="shortcut icon" type="image/png" href="{{ $faviconUrl }}">
<link rel="apple-touch-icon" href="{{ $faviconUrl }}">