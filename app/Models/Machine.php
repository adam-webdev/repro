<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class Machine extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function area()
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * Mesin aktif untuk form Packing / Repair (lihat production.process_machines).
     *
     * @return Collection<int, Machine>
     */
    public static function forProcess(string $process)
    {
        return static::where('type', config("production.process_machines.$process.type"))->where('is_active', true)->orderBy('code')->get(['id', 'code']);
    }

    /** @return array<int, string> jenis (machines.type) mesin Packing & Repair */
    public static function processTypes(): array
    {
        return array_column(config('production.process_machines'), 'type');
    }

    /** Jenis mesin untuk form karu: laser | exs | umum (dari awalan kode). */
    public static function formType(string $code): string
    {
        $prefix = strtoupper(strtok($code, '-'));
        foreach (config('production.machine_types') as $key => $def) {
            if (in_array($prefix, $def['prefixes'], true)) {
                return $key;
            }
        }

        return 'umum';
    }
}
