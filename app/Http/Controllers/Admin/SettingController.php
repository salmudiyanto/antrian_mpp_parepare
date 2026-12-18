<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index()
    {
        $key = (string) Setting::getValue('kiosk_key', '');

        return view('admin.pengaturan', [
            'v' => function ($k, $d = '') { return old($k, Setting::getValue($k, $d)); },
            'kioskUrl' => $key !== '' ? url('/kiosk') . '?key=' . $key : null,
        ]);
    }

    public function update(Request $request)
    {
        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $data = $request->validate([
            'running_text' => 'nullable|string|max:500',
            'max_recall' => 'required|integer|min:1|max:10',
            'near_turn_threshold' => 'required|integer|min:1|max:10',
            'default_break_start' => $time,
            'default_break_end' => array_merge($time, ['different:default_break_start']),
            'online_rate_limit_per_hour' => 'required|integer|min:1|max:100',
            'wa_gateway' => 'required|in:null,http',
            'wa_throttle_ms' => 'required|integer|min:0|max:60000',
        ], [
            'wa_throttle_ms.required' => 'Isi jeda antar pesan WA (milidetik).',
            'max_recall.required' => 'Isi batas panggil ulang (1-10).',
            'near_turn_threshold.required' => 'Isi batas "giliran hampir tiba" (1-10).',
            'default_break_start.regex' => 'Jam istirahat harus berformat JJ:MM.',
            'default_break_end.regex' => 'Jam istirahat harus berformat JJ:MM.',
            'default_break_end.different' => 'Istirahat mulai dan selesai tidak boleh sama.',
            'online_rate_limit_per_hour.required' => 'Isi batas pengambilan nomor online per jam (1-100).',
        ]);

        if ($data['default_break_end'] <= $data['default_break_start']) {
            return back()->withInput()->with('galat', 'Istirahat selesai harus setelah istirahat mulai.');
        }

        foreach ($data as $k => $val) {
            Setting::updateOrCreate(['key' => $k], ['value' => (string) $val]);
        }

        return back()->with('info', 'Pengaturan disimpan.');
    }
}
