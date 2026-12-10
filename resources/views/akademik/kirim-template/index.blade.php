<x-app-layout title="Kirim Template">
    <x-slot name="header">
        <div>
            <h1 class="text-3xl font-extrabold tracking-tight text-tazkia-900">Kirim Template WhatsApp</h1>
            <p class="mt-1.5 text-ink-soft">Kirim ke orang tua mahasiswa aktif per angkatan. Satu nomor per mahasiswa: ayah, lalu ibu, lalu wali.</p>
        </div>
    </x-slot>

    <div class="space-y-5">
        @if ($modeUji['terbatas'])
            <div class="rounded-xl border border-accent-200 bg-accent-50 px-4 py-3 text-sm text-ink" role="status">
                <strong>Mode uji ({{ app()->environment() }}).</strong> WhatsApp hanya dikirim ke nomor yang didaftarkan di <code>WA_NOMOR_UJI</code>.
            </div>
        @endif
        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif

        @if (! $dipilih)
            <div class="card px-6 py-14 text-center text-ink-soft">Daftar template belum bisa diambil dari WhatsApp. Muat ulang beberapa saat lagi.</div>
        @else
            <section class="card p-6">
                <h2 class="text-lg font-bold text-tazkia-900">1. Pilih template dan penerima</h2>
                <form method="GET" action="{{ route('akademik.kirim-template.index') }}" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-[1.8fr_0.7fr_0.8fr_1.4fr_auto] lg:items-end">
                    <div>
                        <x-input-label for="template" value="Template" />
                        <select id="template" name="template" class="field mt-1.5">
                            @foreach ($daftarTemplate as $t)
                                <option value="{{ $t['nama'] }}" @selected($t['nama'] === $dipilih['nama'])>{{ $t['nama'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="jenjang" value="Jenjang" />
                        <select id="jenjang" name="jenjang" class="field mt-1.5">
                            @foreach (\App\Services\Pesan\Jenjang::DAFTAR as $j)
                                <option value="{{ $j }}" @selected($jenjang === $j)>{{ $j }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="angkatan" value="Angkatan" />
                        <x-text-input id="angkatan" name="angkatan" type="number" min="1" max="2100" class="mt-1.5" :value="$angkatan" required />
                    </div>
                    <div>
                        <x-input-label for="prodi_id" value="Program studi" />
                        <select id="prodi_id" name="prodi_id" class="field mt-1.5">
                            <option value="">Semua program studi</option>
                            @foreach ($prodi as $pr)
                                <option value="{{ $pr['id'] }}" @selected($prodiId === $pr['id'])>{{ $pr['jenjang'] ?? '' }} · {{ $pr['nama'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="btn-primary">Tampilkan</button>
                </form>
            </section>

            @if ($gagal)
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">Data SIAKAD belum bisa diambil. Coba lagi beberapa saat.</div>
            @endif

            <div class="grid items-start gap-5 lg:grid-cols-2">
                <section class="card p-6">
                    <h2 class="text-lg font-bold text-tazkia-900">Isi pesan</h2>
                    <p class="mt-1 text-xs text-ink-muted">{{ $dipilih['status'] }} · {{ $dipilih['kategori'] }} · {{ $dipilih['bahasa'] }}</p>
                    <div class="mt-4 rounded-xl bg-canvas px-4 py-3 text-sm leading-relaxed text-ink">
                        @if ($dipilih['judul'])<p class="mb-2 font-bold">{{ $dipilih['judul'] }}</p>@endif
                        <div class="whitespace-pre-line">{{ $dipilih['isi'] }}</div>
                    </div>
                    @if ($dipilih['tombol'])<p class="mt-3 text-xs text-ink-muted">Tombol: {{ implode(' · ', $dipilih['tombol']) }}</p>@endif
                    <a href="{{ route('akademik.info-akses.index', ['template' => $dipilih['nama']]) }}" class="mt-3 inline-block text-sm font-semibold text-tazkia-700 hover:text-accent-600">Tes kirim ke satu nomor dulu →</a>
                </section>

                <section class="card p-6">
                    <h2 class="text-lg font-bold text-tazkia-900">2. Kirim</h2>
                    @if ($penerima === null)
                        <p class="mt-3 text-sm text-ink-soft">Isi angkatan lalu klik <strong>Tampilkan</strong> untuk melihat penerimanya.</p>
                    @elseif ($penerima->isEmpty())
                        <p class="mt-3 text-sm text-ink-soft">Tidak ada mahasiswa aktif untuk pilihan ini.</p>
                    @else
                        <p class="mt-3 text-sm text-ink"><strong class="text-2xl text-tazkia-900">{{ $penerima->count() }}</strong> mahasiswa aktif. Yang orang tuanya tidak punya nomor akan dilewati dan tercatat.</p>
                        <ul class="mt-3 max-h-40 space-y-1 overflow-auto rounded-xl bg-canvas px-4 py-3 text-xs text-ink-soft">
                            @foreach ($penerima as $m)
                                <li>{{ $m['nim'] }} · {{ $m['nama'] }} · {{ $m['prodi'] }}</li>
                            @endforeach
                        </ul>

                        <form method="POST" action="{{ route('akademik.kirim-template.kirim') }}" class="mt-4 space-y-4" x-data="{ setuju: false, busy: false }" @submit="busy = true">
                            @csrf
                            <input type="hidden" name="template" value="{{ $dipilih['nama'] }}">
                            <input type="hidden" name="jenjang" value="{{ $jenjang }}">
                            <input type="hidden" name="angkatan" value="{{ $angkatan }}">
                            <input type="hidden" name="prodi_id" value="{{ $prodiId }}">
                            <input type="hidden" name="jumlah" value="{{ $penerima->count() }}">

                            @if ($auto = array_intersect($dipilih['variabel'], $otomatis))
                                <p class="text-xs text-ink-muted">Diisi otomatis per mahasiswa: {{ implode(', ', $auto) }}.</p>
                            @endif
                            @foreach (array_diff($dipilih['variabel'], $otomatis) as $v)
                                <div>
                                    <x-input-label :for="'var-'.$v" :value="'Isi variabel (sama untuk semua): '.$v" />
                                    <x-text-input :id="'var-'.$v" :name="'var['.$v.']'" class="mt-1.5" :value="old('var.'.$v, $bawaan[$v] ?? '')" maxlength="200" required />
                                </div>
                            @endforeach

                            <label class="flex items-start gap-3 text-sm text-ink">
                                <input type="checkbox" name="setuju" value="1" x-model="setuju" class="mt-0.5 h-4 w-4 rounded border-line text-tazkia-700">
                                <span>Saya sudah tes kirim, dan setuju pesan ini dikirim sungguhan ke orang tua {{ $penerima->count() }} mahasiswa.</span>
                            </label>
                            <button type="submit" class="btn-primary" x-bind:disabled="!setuju || busy || {{ $waSiap ? 'false' : 'true' }}">
                                <span x-show="!busy">Kirim ke {{ $penerima->count() }} orang tua</span><span x-show="busy" x-cloak>Memproses…</span>
                            </button>
                            @unless ($waSiap)<p class="text-xs text-accent-700">WhatsApp belum dikonfigurasi di server ini.</p>@endunless
                        </form>
                    @endif
                </section>
            </div>
        @endif
    </div>
</x-app-layout>
