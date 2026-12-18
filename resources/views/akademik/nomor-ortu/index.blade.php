<x-app-layout title="Nomor Orang Tua">
    <x-slot name="header">
        <div>
            <h1 class="text-3xl font-extrabold tracking-tight text-tazkia-900">Nomor Orang Tua</h1>
            <p class="mt-1.5 text-ink-soft">Nomor HP ayah, ibu, dan wali mahasiswa aktif di SIAKAD, termasuk yang belum punya nomor.</p>
        </div>
    </x-slot>

    <div class="space-y-5">
        <section class="card p-6">
            <form method="GET" action="{{ route('akademik.nomor-ortu.index') }}" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[0.8fr_0.9fr_1.6fr_auto] lg:items-end">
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
                    <x-text-input id="angkatan" name="angkatan" type="number" inputmode="numeric" min="1" max="2100" class="mt-1.5" :value="$angkatan" />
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
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">Data SIAKAD belum bisa diambil. Coba muat ulang beberapa saat lagi.</div>
        @elseif ($daftar->isEmpty())
            <div class="card px-6 py-14 text-center text-ink-soft">Tidak ada mahasiswa aktif untuk pilihan ini.</div>
        @else
            <div class="space-y-5" x-data="nomorOrtu({ url: @js(route('akademik.nomor-ortu.periksa')), semua: @js($daftar), berkas: @js("tanpa-nomor-ortu-{$jenjang}-{$angkatan}.csv"), detail: @js($urlDetail) })" x-init="periksa(); $watch('cari', () => halaman = 1)">
                <div class="grid gap-4 sm:grid-cols-3">
                    <button type="button" class="card p-5 text-left transition" @click="pilih('belum')" x-bind:class="filter === 'belum' ? 'ring-2 ring-red-400' : 'hover:ring-1 hover:ring-line'">
                        <div class="text-xs font-medium text-ink-muted">Belum ada nomor orang tua</div>
                        <div class="mt-1 text-3xl font-extrabold text-red-700" x-text="tanpa.length">0</div>
                    </button>
                    <button type="button" class="card p-5 text-left transition" @click="pilih('sudah')" x-bind:class="filter === 'sudah' ? 'ring-2 ring-emerald-400' : 'hover:ring-1 hover:ring-line'">
                        <div class="text-xs font-medium text-ink-muted">Sudah ada nomor</div>
                        <div class="mt-1 text-3xl font-extrabold text-emerald-600" x-text="punya">0</div>
                    </button>
                    <div class="card p-5">
                        <div class="text-xs font-medium text-ink-muted">Sudah diperiksa</div>
                        <div class="mt-1 text-3xl font-extrabold text-tazkia-900"><span x-text="selesai">0</span> / {{ $daftar->count() }}</div>
                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-canvas"><div class="h-full rounded-full bg-tazkia-700 transition-all" x-bind:style="'width:' + (selesai / semua.length * 100) + '%'"></div></div>
                    </div>
                </div>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <input type="search" x-model="cari" placeholder="Cari nama, NIM, atau prodi" class="field w-full sm:w-72">
                        <div class="inline-flex overflow-hidden rounded-lg border border-line text-sm">
                            <template x-for="[k, label] in [['belum', 'Belum ada'], ['sudah', 'Sudah ada'], ['semua', 'Semua']]" :key="k">
                                <button type="button" class="px-3 py-2 font-medium" @click="pilih(k)" x-bind:class="filter === k ? 'bg-tazkia-700 text-white' : 'bg-white text-ink-soft hover:bg-canvas'" x-text="label"></button>
                            </template>
                        </div>
                    </div>
                    <button type="button" class="btn-secondary" @click="unduh()" x-bind:disabled="selesai < semua.length || pilihan.length === 0">Unduh CSV</button>
                </div>

                <template x-if="galat > 0 && selesai === semua.length">
                    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-accent-200 bg-accent-50 px-4 py-3 text-sm text-ink">
                        <span x-text="galat + ' mahasiswa gagal diperiksa, jadi belum masuk hitungan.'"></span>
                        <button type="button" class="font-semibold text-tazkia-700" @click="periksa()">Periksa lagi</button>
                    </div>
                </template>

                <div class="card overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-line text-left text-xs text-ink-muted">
                            <tr>
                                <th class="px-5 py-3 font-semibold">NIM</th><th class="px-5 py-3 font-semibold">Nama</th><th class="px-5 py-3 font-semibold">Program studi</th>
                                <th class="px-5 py-3 font-semibold">Nomor ayah</th><th class="px-5 py-3 font-semibold">Nomor ibu</th>
                                <th class="px-5 py-3 font-semibold" x-show="adaWali">Nomor wali</th>
                                <th class="px-5 py-3 font-semibold">Nomor mahasiswa</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <template x-for="m in baris" :key="m.nim">
                                <tr>
                                    <td class="whitespace-nowrap px-5 py-3 font-mono text-ink-soft" x-text="m.nim"></td>
                                    <td class="px-5 py-3 font-semibold text-ink">
                                        <template x-if="detail"><a class="text-tazkia-700 underline underline-offset-2 hover:text-accent-600" x-bind:href="detail + '/' + m.nim" target="_blank" rel="noopener" x-text="m.nama"></a></template>
                                        <template x-if="!detail"><span x-text="m.nama"></span></template>
                                    </td>
                                    <td class="px-5 py-3 text-ink-soft" x-text="m.prodi"></td>
                                    <template x-for="peran in (adaWali ? ['ayah', 'ibu', 'wali'] : ['ayah', 'ibu'])" :key="peran">
                                        <td class="whitespace-nowrap px-5 py-3">
                                            <template x-if="kontak(m.nim, peran).hp">
                                                <div><div class="font-mono text-ink" x-text="kontak(m.nim, peran).hp"></div><div class="text-xs text-ink-muted" x-text="kontak(m.nim, peran).nama || ''"></div></div>
                                            </template>
                                            <template x-if="!kontak(m.nim, peran).hp && kontak(m.nim, peran).mentah">
                                                <div><div class="font-mono text-accent-600" x-text="kontak(m.nim, peran).mentah"></div><div class="text-xs text-accent-600">tidak valid</div></div>
                                            </template>
                                            <template x-if="!kontak(m.nim, peran).hp && !kontak(m.nim, peran).mentah"><span class="text-ink-muted">-</span></template>
                                        </td>
                                    </template>
                                    <td class="whitespace-nowrap px-5 py-3 font-mono" x-text="hasil[m.nim].hp || '-'"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <p class="px-5 py-10 text-center text-ink-muted" x-show="tampil.length === 0" x-text="selesai < semua.length ? 'Sedang memeriksa…' : (filter === 'belum' ? 'Tidak ada yang perlu dilengkapi.' : 'Tidak ada mahasiswa yang cocok.')"></p>
                </div>

                <div class="flex flex-col items-center justify-between gap-3 text-sm sm:flex-row" x-show="tampil.length > perHalaman">
                    <span class="text-ink-muted" x-text="'Menampilkan ' + ((hal - 1) * perHalaman + 1) + '–' + Math.min(hal * perHalaman, tampil.length) + ' dari ' + tampil.length"></span>
                    <div class="flex items-center gap-2">
                        <button type="button" class="btn-secondary" @click="halaman = hal - 1" x-bind:disabled="hal <= 1">Sebelumnya</button>
                        <span class="px-1 text-ink-soft" x-text="'Halaman ' + hal + ' dari ' + jumlahHalaman"></span>
                        <button type="button" class="btn-secondary" @click="halaman = hal + 1" x-bind:disabled="hal >= jumlahHalaman">Berikutnya</button>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <script>
        function nomorOrtu(awal) {
            return {
                ...awal, hasil: {}, selesai: 0, cari: '', sibuk: false, halaman: 1, perHalaman: 20, filter: 'semua',
                get jumlahHalaman() { return Math.max(1, Math.ceil(this.tampil.length / this.perHalaman)); },
                // Daftar berubah selama pemeriksaan, jadi nomor halaman dijepit ke rentang yang ada.
                get hal() { return Math.min(this.halaman, this.jumlahHalaman); },
                get baris() { return this.tampil.slice((this.hal - 1) * this.perHalaman, this.hal * this.perHalaman); },
                get tanpa() { return this.semua.filter(m => this.hasil[m.nim] && !this.hasil[m.nim].galat && !this.hasil[m.nim].ada); },
                get punya() { return Object.values(this.hasil).filter(h => !h.galat && h.ada).length; },
                // Daftar menurut tab: belum ada nomor orang tua, sudah ada, atau semua yang sudah diperiksa.
                get pilihan() {
                    const ok = m => this.hasil[m.nim] && !this.hasil[m.nim].galat;
                    if (this.filter === 'sudah') return this.semua.filter(m => ok(m) && this.hasil[m.nim].ada);
                    if (this.filter === 'semua') return this.semua.filter(ok);
                    return this.tanpa;
                },
                // Kolom wali hanya muncul bila ada wali yang punya isian nomor di daftar ini.
                get adaWali() { return this.pilihan.some(m => this.kontak(m.nim, 'wali').hp || this.kontak(m.nim, 'wali').mentah); },
                kontak(nim, peran) { return (this.hasil[nim] && this.hasil[nim][peran]) || {}; },
                pilih(f) { this.filter = f; this.halaman = 1; },
                get galat() { return Object.values(this.hasil).filter(h => h.galat).length; },
                get tampil() {
                    const q = this.cari.trim().toLowerCase();
                    return q ? this.pilihan.filter(m => (m.nama + ' ' + m.nim + ' ' + m.prodi).toLowerCase().includes(q)) : this.pilihan;
                },
                // 25 NIM per permintaan, berurutan; yang sudah berhasil tidak diperiksa ulang.
                async periksa() {
                    if (this.sibuk) return;
                    this.sibuk = true;
                    const sisa = this.semua.map(m => m.nim).filter(n => !this.hasil[n] || this.hasil[n].galat);
                    this.selesai = this.semua.length - sisa.length;
                    for (let i = 0; i < sisa.length; i += 25) {
                        const bagian = sisa.slice(i, i + 25);
                        const q = new URLSearchParams();
                        bagian.forEach(n => q.append('nim[]', n));
                        try {
                            const r = await fetch(this.url + '?' + q, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                            if (!r.ok) throw new Error();
                            Object.assign(this.hasil, await r.json());
                        } catch (e) {
                            bagian.forEach(n => this.hasil[n] = { galat: true });
                        }
                        this.selesai += bagian.length;
                    }
                    this.sibuk = false;
                },
                unduh() {
                    // Awalan petik mencegah isian dibaca sebagai rumus saat CSV dibuka di spreadsheet.
                    const sel = v => '"' + String(v ?? '').replace(/^[=+\-@]/, "'$&").replace(/"/g, '""') + '"';
                    const no = (nim, p) => this.kontak(nim, p).hp || this.kontak(nim, p).mentah || '';
                    const baris = [['NIM', 'Nama', 'Program studi', 'Nama ayah', 'Nomor ayah', 'Nama ibu', 'Nomor ibu', 'Nama wali', 'Nomor wali', 'Nomor mahasiswa']]
                        .concat(this.pilihan.map(m => [m.nim, m.nama, m.prodi,
                            this.kontak(m.nim, 'ayah').nama, no(m.nim, 'ayah'), this.kontak(m.nim, 'ibu').nama, no(m.nim, 'ibu'),
                            this.kontak(m.nim, 'wali').nama, no(m.nim, 'wali'), this.hasil[m.nim].hp || '']));
                    const blob = new Blob(['﻿' + baris.map(b => b.map(sel).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
                    const a = document.createElement('a');
                    a.href = URL.createObjectURL(blob);
                    a.download = this.berkas.replace('tanpa-nomor-ortu', { belum: 'tanpa-nomor-ortu', sudah: 'ada-nomor-ortu', semua: 'nomor-ortu' }[this.filter]);
                    a.click();
                    URL.revokeObjectURL(a.href);
                },
            };
        }
    </script>
</x-app-layout>
