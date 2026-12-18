<?php

namespace App\Services\Wa;

use App\Models\Setting;

class Gateways
{
    /** Nama gateway aktif menurut pengaturan: null | http. */
    public static function activeName()
    {
        return Setting::getValue('wa_gateway', 'null') === 'http' ? 'http' : 'null';
    }

    public static function make($name = null)
    {
        $name = $name ?: static::activeName();

        return $name === 'http' ? new HttpGateway(config('wa')) : new NullGateway();
    }
}
