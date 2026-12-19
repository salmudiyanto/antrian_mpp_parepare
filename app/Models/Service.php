<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $fillable = [
        'code',
        'name',
        'short_name',
        'description',
        'requirements',
        'priority_ratio',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'priority_ratio' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    /** Nomor loket di layar dan pesan = urutan layanan aktif (sort_order, kode): id layanan => 1..n. */
    public static function loketNumbers()
    {
        return static::where('is_active', true)->orderBy('sort_order')->orderBy('code')->pluck('id')
            ->values()->flip()->map(function ($i) { return $i + 1; })->all();
    }

    public function counters()
    {
        return $this->hasMany(Counter::class);
    }

    public function schedules()
    {
        return $this->hasMany(ServiceSchedule::class);
    }

    public function closures()
    {
        return $this->hasMany(ServiceClosure::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_services')->withTimestamps();
    }

    /**
     * Batasi ke layanan yang boleh dilihat pengguna. Wajib dipakai di setiap query
     * data layanan untuk peran selain admin dan kepala MPP.
     */
    public function scopeVisibleTo($query, User $user)
    {
        if ($user->seesAllServices()) {
            return $query;
        }

        return $query->whereIn('services.id', function ($sub) use ($user) {
            $sub->select('service_id')->from('user_services')->where('user_id', $user->id);
        });
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('code');
    }
}
