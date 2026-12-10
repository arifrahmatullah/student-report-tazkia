<x-app-layout title="Template WhatsApp">
    <x-slot name="header">
        <div>
            <h1 class="text-3xl font-extrabold tracking-tight text-tazkia-900">Template WhatsApp</h1>
            <p class="mt-1.5 text-ink-soft">Pilih template yang sudah disetujui Meta, lalu tes kirim ke satu nomor.</p>
        </div>
    </x-slot>

    <div class="space-y-5">
        @if ($modeUji['terbatas'])
            <div class="rounded-xl border border-accent-200 bg-accent-50 px-4 py-3 text-sm text-ink" role="status">
                <strong>Mode uji ({{ app()->environment() }}).</strong> WhatsApp hanya dikirim ke nomor yang didaftarkan di <code>WA_NOMOR_UJI</code>.
            </div>
        @endif

        @if (! $dipilih)
            <div class="card px-6 py-14 text-center text-ink-soft">Daftar template belum bisa diambil dari WhatsApp. Periksa pengaturan WA di server, lalu muat ulang.</div>
        @else
            <section class="card p-6">
                <form method="GET" action="{{ route('akademik.info-akses.index') }}">
                    <x-input-label for="template" value="Template" />
                    <select id="template" name="template" class="field mt-1.5" onchange="this.form.submit()">
                        @foreach ($daftar as $t)
                            <option value="{{ $t['nama'] }}" @selected($t['nama'] === $dipilih['nama'])>{{ $t['nama'] }}</option>
                        @endforeach
                    </select>
                </form>
            </section>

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
                        <input type="hidden" name="template" value="{{ $dipilih['nama'] }}">
                        <div>
                            <x-input-label for="nomor" value="Nomor WhatsApp tujuan" />
                            <x-text-input id="nomor" name="nomor" class="mt-1.5" :value="old('nomor')" placeholder="081234567890" required />
                            <x-input-error :messages="$errors->get('nomor')" class="mt-2" />
                        </div>
                        @foreach ($dipilih['variabel'] as $v)
                            <div>
                                <x-input-label :for="'var-'.$v" :value="'Isi variabel: '.$v" />
                                <x-text-input :id="'var-'.$v" :name="'var['.$v.']'" class="mt-1.5" :value="old('var.'.$v, $contoh[$v] ?? '')" maxlength="200" required />
                                <x-input-error :messages="$errors->get('var.'.$v)" class="mt-2" />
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
                    <p class="mt-1 text-xs text-ink-muted">{{ $dipilih['status'] }} · {{ $dipilih['kategori'] }} · {{ $dipilih['bahasa'] }}</p>
                    <div class="mt-4 rounded-xl bg-canvas px-4 py-3 text-sm leading-relaxed text-ink">
                        @if ($dipilih['judul'])<p class="mb-2 font-bold">{{ $dipilih['judul'] }}</p>@endif
                        <div class="whitespace-pre-line">{{ $dipilih['isi'] }}</div>
                    </div>
                    @if ($dipilih['tombol'])
                        <p class="mt-3 text-xs text-ink-muted">Tombol: {{ implode(' · ', $dipilih['tombol']) }}</p>
                    @endif
                    <p class="mt-2 text-xs text-ink-muted">Isi pesan hanya bisa diubah di Meta. Daftar template diperbarui tiap 10 menit.</p>
                </section>
            </div>
        @endif
    </div>
</x-app-layout>
