<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Counter;
use App\Models\Service;
use App\Models\ServiceSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ServiceController extends Controller
{
    const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    public function index()
    {
        $services = Service::withCount('counters')->orderBy('sort_order')->orderBy('code')->get();
        $days = ServiceSchedule::selectRaw('service_id, COUNT(*) as n')->groupBy('service_id')->pluck('n', 'service_id');

        return view('admin.layanan.index', ['services' => $services, 'days' => $days]);
    }

    public function create()
    {
        return view('admin.layanan.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z]{1,2}$/', 'unique:services,code'],
        ] + $this->rules(), $this->messages());

        $service = Service::create($this->clean($request, $data) + ['code' => $data['code']]);

        return redirect()->route('admin.layanan.edit', $service)->with('info', 'Layanan dibuat. Atur jadwal dan tambahkan loket di bawah.');
    }

    public function edit(Service $service)
    {
        $schedules = $service->schedules()->get()->keyBy('weekday');

        return view('admin.layanan.edit', [
            'service' => $service,
            'schedules' => $schedules,
            'counters' => $service->counters()->orderBy('number')->get(),
            'days' => self::DAYS,
        ]);
    }

    public function update(Request $request, Service $service)
    {
        $data = $request->validate($this->rules(), $this->messages());
        $service->update($this->clean($request, $data));

        return back()->with('info', 'Data layanan disimpan.');
    }

    public function jadwal(Request $request, Service $service)
    {
        $rows = (array) $request->input('d', []);
        $errors = [];
        $clean = [];

        foreach (self::DAYS as $wd => $label) {
            $r = isset($rows[$wd]) ? $rows[$wd] : [];
            $open = $this->t($r, 'open');
            $close = $this->t($r, 'close');
            $bs = $this->t($r, 'bs');
            $be = $this->t($r, 'be');

            if ($open === null && $close === null) {
                $clean[$wd] = null; // libur mingguan
                continue;
            }
            if ($open === null || $close === null) {
                $errors[] = $label . ': isi jam buka dan jam tutup, atau kosongkan keduanya untuk libur.';
                continue;
            }
            if ($close <= $open) {
                $errors[] = $label . ': jam tutup harus setelah jam buka.';
                continue;
            }
            if (($bs === null) !== ($be === null)) {
                $errors[] = $label . ': isi awal dan akhir istirahat, atau kosongkan keduanya.';
                continue;
            }
            if ($bs !== null && !($bs < $be && $bs >= $open && $be <= $close)) {
                $errors[] = $label . ': istirahat harus berada di dalam jam buka dan awalnya sebelum akhirnya.';
                continue;
            }
            $clean[$wd] = ['open_time' => $open, 'close_time' => $close, 'break_start' => $bs, 'break_end' => $be];
        }

        if ($errors) {
            return back()->withInput()->withErrors($errors);
        }

        DB::transaction(function () use ($clean, $service) {
            foreach ($clean as $wd => $vals) {
                if ($vals === null) {
                    ServiceSchedule::where('service_id', $service->id)->where('weekday', $wd)->delete();
                } else {
                    ServiceSchedule::updateOrCreate(['service_id' => $service->id, 'weekday' => $wd], $vals);
                }
            }
        });

        return back()->with('info', 'Jadwal disimpan.');
    }

    public function tambahLoket(Request $request, Service $service)
    {
        $request->validate(['name' => 'nullable|string|max:50']);

        $number = (int) Counter::where('service_id', $service->id)->max('number') + 1;
        $name = trim((string) $request->input('name'));
        Counter::create(['service_id' => $service->id, 'number' => $number, 'name' => $name !== '' ? $name : 'Loket ' . $number, 'is_active' => true]);

        return back()->with('info', 'Loket ditambahkan.');
    }

    public function ubahLoket(Request $request, Counter $counter)
    {
        $request->validate(['name' => 'required|string|max:50'], ['name.required' => 'Nama loket wajib diisi.']);

        $active = $request->boolean('is_active');
        if (!$active && $counter->is_active && $counter->sessions()->whereNull('ended_at')->exists()) {
            return back()->with('galat', $counter->name . ' sedang dipakai petugas. Minta petugas mengganti loket dulu.');
        }
        $counter->update(['name' => trim($request->input('name')), 'is_active' => $active]);

        return back()->with('info', 'Loket disimpan.');
    }

    protected function rules()
    {
        return [
            'name' => 'required|string|max:100',
            'short_name' => 'required|string|max:14',
            'description' => 'nullable|string|max:1000',
            'requirements' => 'nullable|string|max:2000',
            'priority_ratio' => 'required|integer|min:1|max:10',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ];
    }

    protected function messages()
    {
        return [
            'code.regex' => 'Kode layanan 1-2 huruf kapital (A-Z).',
            'code.unique' => 'Kode layanan ini sudah dipakai.',
            'name.required' => 'Nama layanan wajib diisi.',
            'short_name.required' => 'Singkatan wajib diisi (maks. 14 karakter, tampil di kartu layar TV).',
            'short_name.max' => 'Singkatan maksimal 14 karakter.',
            'priority_ratio.required' => 'Isi rasio prioritas (angka 1-10).',
        ];
    }

    protected function clean(Request $request, array $data)
    {
        return [
            'name' => trim($data['name']),
            'short_name' => trim($data['short_name']),
            'description' => isset($data['description']) ? trim($data['description']) ?: null : null,
            'requirements' => isset($data['requirements']) ? trim($data['requirements']) ?: null : null,
            'priority_ratio' => (int) $data['priority_ratio'],
            'sort_order' => isset($data['sort_order']) ? (int) $data['sort_order'] : 0,
            'is_active' => $request->boolean('is_active', true),
        ];
    }

    protected function t(array $row, $key)
    {
        $v = isset($row[$key]) ? trim($row[$key]) : '';
        if ($v === '') {
            return null;
        }

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v . ':00' : null;
    }
}
