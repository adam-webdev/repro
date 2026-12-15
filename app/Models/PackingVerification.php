<?php

namespace App\Models;

use App\Models\Concerns\HasSubstitute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Form Verifikasi Quantity Hasil Packing (PRD/PP/27), kartu "Packing" di Form Rekapan.
 * Satu form = satu lembar kertas: tanggal, shift dan maks. MAX_ITEMS baris box.
 */
class PackingVerification extends Model
{
    use HasSubstitute, SoftDeletes;

    /** Baris per lembar kertas PRD/PP/27. */
    public const MAX_ITEMS = 25;

    protected $guarded = [];

    protected $casts = ['form_date' => 'date', 'by_substitute' => 'boolean'];

    public function items()
    {
        return $this->hasMany(PackingVerificationItem::class)->orderBy('seq');
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    public function auditType(): string
    {
        return 'packing_verification';
    }

    public function auditLabel(): string
    {
        return 'Verifikasi packing '.$this->form_date->format('d/m/Y').' · Shift '.$this->shift.' · '.$this->user?->name;
    }

    public function snapshot(): array
    {
        $this->load(['items.customer', 'items.attachments', 'machine']);
        $out = ['Tanggal' => $this->form_date->format('d/m/Y'), 'Shift' => $this->shift, 'Mesin' => $this->machine?->code] + $this->substituteSnapshot();
        foreach ($this->items as $it) {
            $p = 'Baris #'.$it->seq.' ';
            $out += [
                $p.'customer' => $it->customer?->name,
                $p.'PRO' => $it->order_no,
                $p.'ukuran' => $it->sizeText(),
                $p.'row × column' => $it->rows.' × '.$it->columns,
                $p.'shaft' => collect($it->shafts())->filter(fn ($v) => $v !== null)->map(fn ($v, $k) => $k.' '.$v)->join(', '),
                $p.'unset' => $it->unset_qty,
                $p.'pinggir' => $it->edge_qty,
                $p.'qty' => $it->qty,
                $p.'No. box' => $it->box_no,
                $p.'operator' => $it->operator,
                $p.'checker' => $it->checker,
                $p.'foto' => $it->attachments->count().' foto',
            ];
        }

        return array_filter($out, fn ($v) => $v !== null && $v !== '');
    }
}
