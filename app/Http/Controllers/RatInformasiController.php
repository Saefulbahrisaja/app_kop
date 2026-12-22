<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RatInformasiController extends Controller
{
    public function index()
    {
        return response()->json([
            'success' => true,
            'data' => DB::table('rat_informasi')
                ->orderByDesc('tanggal_rat')
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function published()
    {
        return response()->json([
            'success' => true,
            'data' => DB::table('rat_informasi')
                ->where('is_published', true)
                ->orderByDesc('tanggal_rat')
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['is_published'] = $request->boolean('is_published', true);
        $data['created_at'] = now();
        $data['updated_at'] = now();
        $id = DB::table('rat_informasi')->insertGetId($data);

        return response()->json([
            'success' => true,
            'message' => 'Informasi RAT berhasil disimpan.',
            'data' => DB::table('rat_informasi')->where('id', $id)->first(),
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        $data = $this->validated($request);
        $data['is_published'] = $request->boolean('is_published', true);
        $data['updated_at'] = now();
        $updated = DB::table('rat_informasi')->where('id', $id)->update($data);

        abort_unless($updated || DB::table('rat_informasi')->where('id', $id)->exists(), 404);

        return response()->json([
            'success' => true,
            'message' => 'Informasi RAT berhasil diperbarui.',
            'data' => DB::table('rat_informasi')->where('id', $id)->first(),
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'judul' => 'required|string|max:180',
            'tanggal_rat' => 'required|date',
            'ringkasan_hasil' => 'required|string|max:10000',
            'lokasi' => 'nullable|string|max:255',
        ]);
    }
}
