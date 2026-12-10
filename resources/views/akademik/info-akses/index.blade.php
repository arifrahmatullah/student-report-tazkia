<x-app-layout title="Info Akses">
    <x-slot name="header">
        <div>
            <h1 class="text-3xl font-extrabold tracking-tight text-tazkia-900">Info Akses Student Report</h1>
            <p class="mt-1.5 text-ink-soft">Pesan WhatsApp untuk orang tua berisi tombol panduan dan buka aplikasi.</p>
        </div>
    </x-slot>

    <div class="space-y-5">
        @if ($modeUji['terbatas'])
            <div class="rounded-xl border border-accent-200 bg-accent-50 px-4 py-3 text-sm text-ink" role="status">
                <strong>Mode uji ({{ app()->environment() }}).</strong> WhatsApp hanya dikirim ke nomor yang didaftarkan di <code>WA_NOMOR_UJI</code>.
            </div>
        @endif

        <div class="grid items-start gap-5 lg:grid-cols-2">
            <section class="card p-6">
                <h2 class="text-lg font-bold text-tazkia-900">Tes kirim ke satu nomor</h2>

                @if ($h = session('hasil_tes'))
                    <div class="mt-4 rounded-xl px-4 py-3 text-sm {{ $h['status'] === 'terkirim' ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-800' }}" role="status">
                        <strong>{{ $h['nomor'] }}</strong>: {{ $h['keterangan'] }}
                    </div>
                @endif

                <form method="POST" action="{{ route('akademik.info-akses.tes') }}" class="mt-5 space-y-4" x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    @foreach ([
                        ['nomor', 'Nomor WhatsApp tujuan', '', '081234567890'],
                        ['nama', 'Nama mahasiswa pada pesan', 'Nama Mahasiswa', ''],
                        ['nim', 'NIM pada pesan', '12345678', ''],
                        ['prodi', 'Program studi pada pesan', 'Akuntansi Syariah', ''],
                    ] as [$nama, $label, $bawaan, $contoh])
                        <div>
                            <x-input-label :for="$nama" :value="$label" />
                            <x-text-input :id="$nama" :name="$nama" class="mt-1.5 {{ $errors->has($nama) ? 'field-error' : '' }}" :value="old($nama, $bawaan)" :placeholder="$contoh" required />
                            <x-input-error :messages="$errors->get($nama)" class="mt-2" />
                        </div>
                    @endforeach
                    <button type="submit" class="btn-primary" x-bind:disabled="busy || {{ $waSiap ? 'false' : 'true' }}">
                        <span x-show="!busy">Kirim tes</span><span x-show="busy" x-cloak>Mengirim…</span>
                    </button>
                    @unless ($waSiap)<p class="text-xs text-accent-700">WhatsApp belum dikonfigurasi di server ini.</p>@endunless
                </form>
            </section>

            <section class="card p-6">
                <h2 class="text-lg font-bold text-tazkia-900">Isi pesan</h2>
                <p class="mt-1 text-xs text-ink-muted">Template <code>{{ $template }}</code>@if ($info) · status {{ $info['status'] }} @endif</p>
                @if ($info && $info['isi'])
                    <div class="mt-4 whitespace-pre-line rounded-xl bg-canvas px-4 py-3 text-sm leading-relaxed text-ink">{{ $info['isi'] }}</div>
                    <p class="mt-3 text-xs text-ink-muted">Di bawah pesan ada tombol “Lihat Panduan” dan “Buka Aplikasi”. Isi pesan hanya bisa diubah di Meta.</p>
                @else
                    <p class="mt-4 text-sm text-ink-soft">Isi template belum bisa diambil dari WhatsApp.</p>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
