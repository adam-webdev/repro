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

    /**
     * Boleh satu PRO dikerjakan di mesin-mesin ini pada hari yang sama? Satu mesin selalu boleh; lebih dari satu hanya bila
     * jumlahnya tidak melebihi production.shared_pro_machines.max dan semuanya satu kelompok (mis. CUTC-522 & CUTC-525, sesama Swaging).
     *
     * @param  iterable<object{code: string, type: ?string}>  $machines  mesin berbeda yang memakai PRO itu
     */
    public static function canShareOrder(iterable $machines): bool
    {
        $machines = collect($machines)->unique('code');
        if ($machines->count() <= 1) {
            return true;
        }
        if ($machines->count() > config('production.shared_pro_machines.max')) {
            return false;
        }

        return collect(config('production.shared_pro_machines.groups'))->contains(fn (array $group) => $machines->every(
            fn ($m) => in_array($m->code, $group['codes'] ?? [], true) || in_array($m->type, $group['types'] ?? [], true)
        ));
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
