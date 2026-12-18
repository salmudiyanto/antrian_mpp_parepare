<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceClosure;
use Illuminate\Http\Request;

class ClosureController extends Controller
{
    public function index()
    {
        $from = now()->subDays(30)->toDateString();

        return view('admin.libur.index', [
            'closures' => ServiceClosure::with('service')->where('closure_date', '>=', $from)->orderBy('closure_date')->get(),
            'services' => Service::orderBy('sort_order')->orderBy('code')->get(),
            'today' => now()->toDateString(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'closure_date' => 'required|date_format:Y-m-d',
            'service_id' => 'nullable|exists:services,id',
            'reason' => 'nullable|string|max:150',
        ], [
            'closure_date.required' => 'Pilih tanggal libur.',
            'closure_date.date_format' => 'Format tanggal tidak dikenal.',
        ]);

        $serviceId = isset($data['service_id']) && $data['service_id'] ? (int) $data['service_id'] : null;
        $exists = ServiceClosure::where('closure_date', $data['closure_date'])
            ->where(function ($q) use ($serviceId) {
                $serviceId ? $q->whereNull('service_id')->orWhere('service_id', $serviceId) : $q->whereNull('service_id');
            })->exists();
        if ($exists) {
            return back()->withInput()->with('galat', 'Tanggal itu sudah tercatat libur untuk layanan tersebut.');
        }

        ServiceClosure::create([
            'closure_date' => $data['closure_date'],
            'service_id' => $serviceId,
            'reason' => isset($data['reason']) ? trim($data['reason']) ?: null : null,
            'created_by' => $request->user()->id,
        ]);

        return back()->with('info', 'Hari libur dicatat.');
    }

    public function destroy(ServiceClosure $closure)
    {
        $closure->delete();

        return back()->with('info', 'Hari libur dihapus.');
    }
}
