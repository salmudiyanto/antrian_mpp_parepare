<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AnnouncementController extends Controller
{
    const IMAGE_MIMES = ['jpg', 'jpeg', 'png', 'webp'];
    const VIDEO_MIMES = ['mp4', 'webm'];

    public function index()
    {
        $now = now();
        $items = Announcement::orderBy('sort_order')->orderBy('id')->get()->map(function ($a) use ($now) {
            if (!$a->is_active) {
                $state = ['Nonaktif', 'chip-neutral'];
            } elseif ($a->starts_at && $a->starts_at->gt($now)) {
                $state = ['Terjadwal', 'chip-warn'];
            } elseif ($a->ends_at && $a->ends_at->lt($now)) {
                $state = ['Berakhir', 'chip-neutral'];
            } else {
                $state = ['Aktif', 'chip-ok'];
            }

            return ['a' => $a, 'state' => $state, 'url' => route('tv.media', $a)];
        });

        return view('admin.pengumuman.index', ['items' => $items, 'maxUpload' => ini_get('upload_max_filesize')]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'media' => 'required|file|mimes:' . implode(',', array_merge(self::IMAGE_MIMES, self::VIDEO_MIMES)) . '|max:51200',
            'title' => 'required|string|max:100',
            'caption' => 'nullable|string|max:200',
            'duration_seconds' => 'nullable|integer|min:3|max:120',
        ], [
            'media.required' => 'Pilih berkas gambar atau video.',
            'media.mimes' => 'Berkas harus gambar (JPG, PNG, WEBP) atau video (MP4, WEBM).',
            'media.max' => 'Berkas terlalu besar (maksimal 50 MB).',
            'media.uploaded' => 'Berkas gagal diunggah. Batas unggah server saat ini ' . ini_get('upload_max_filesize') . '.',
            'title.required' => 'Judul wajib diisi.',
        ]);

        $file = $request->file('media');
        $ext = strtolower($file->getClientOriginalExtension());
        $isVideo = in_array($ext, self::VIDEO_MIMES, true);
        $path = $file->store('announcements', 'public');

        Announcement::create([
            'title' => trim($request->input('title')),
            'caption' => trim((string) $request->input('caption')) ?: null,
            'media_type' => $isVideo ? Announcement::TYPE_VIDEO : Announcement::TYPE_IMAGE,
            'file_path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 190),
            'mime_type' => $file->getClientMimeType(),
            'file_size' => $file->getSize(),
            // Video tayang sepanjang durasinya sendiri; nilai ini hanya dipakai gambar.
            'duration_seconds' => $isVideo ? 0 : (int) ($request->input('duration_seconds') ?: 10),
            'sort_order' => (int) Announcement::max('sort_order') + 1,
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);

        return back()->with('info', 'Pengumuman ditambahkan dan langsung tayang.');
    }

    public function update(Request $request, Announcement $announcement)
    {
        $isVideo = $announcement->media_type === Announcement::TYPE_VIDEO;
        $data = $request->validate([
            'title' => 'required|string|max:100',
            'caption' => 'nullable|string|max:200',
            'duration_seconds' => $isVideo ? 'nullable|integer' : 'required|integer|min:3|max:120',
            'sort_order' => 'required|integer|min:0|max:9999',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after:starts_at',
        ], [
            'title.required' => 'Judul wajib diisi.',
            'ends_at.after' => 'Waktu berakhir harus setelah waktu mulai.',
        ]);

        $announcement->update([
            'title' => trim($data['title']),
            'caption' => trim((string) $request->input('caption')) ?: null,
            'duration_seconds' => $isVideo ? 0 : (int) $data['duration_seconds'],
            'sort_order' => (int) $data['sort_order'],
            'starts_at' => $request->filled('starts_at') ? $data['starts_at'] : null,
            'ends_at' => $request->filled('ends_at') ? $data['ends_at'] : null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('info', 'Pengumuman disimpan.');
    }

    public function destroy(Announcement $announcement)
    {
        Storage::disk('public')->delete($announcement->file_path);
        $announcement->delete();

        return back()->with('info', 'Pengumuman dihapus.');
    }
}
