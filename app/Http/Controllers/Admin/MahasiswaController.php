<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ParentMahasiswa;
use App\Services\Siakad\ProfilMahasiswa;
use Illuminate\View\View;

/** Detail satu mahasiswa untuk admin: tampilan yang sama dengan yang dilihat orang tuanya (baca-saja). */
class MahasiswaController extends Controller
{
    public function show(string $nim, ProfilMahasiswa $profil): View
    {
        $data = $profil->kumpulkan($nim);

        return view('orangtua.anak', ['anak' => new ParentMahasiswa(['nim' => $nim]), 'staf' => true] + $data);
    }
}
