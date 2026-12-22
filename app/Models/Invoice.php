<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use BelongsToSchool;

    public const KIND_FEE = 'fee';

    public const KIND_DEPOSIT = 'deposit';

    public const KIND_REENROLMENT = 'reenrolment';

    /** Statuses that are still being collected. */
    public const OPEN = ['Unpaid', 'PartiallyRefunded'];

    protected $guarded = [];

    protected $casts = ['issued_at' => 'datetime', 'due_on' => 'date'];

    /** Invoices made from an application carry its student, family and year. */
    protected static function booted(): void
    {
        static::creating(function (Invoice $i) {
            if ($i->application_id && (! $i->student_id || ! $i->family_id || ! $i->academic_year)) {
                $app = Application::find($i->application_id);
                $i->student_id ??= $app?->student_id;
                $i->family_id ??= $app?->family_id;
                $i->academic_year ??= $app?->academic_year;
            }
        });
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function creditNotes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function application()
    {
        return $this->belongsTo(Application::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(InvoiceStatusHistory::class)->latest('id');
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::OPEN);
    }

    public function scopeWithLedgerSums($query)
    {
        $counted = fn ($p) => $p->whereIn('status', Payment::COUNTED);

        return $query->withSum(['payments as paid_gross_minor' => $counted], 'amount_minor')
            ->withSum(['payments as paid_refunded_minor' => $counted], 'refunded_minor')
            ->withSum('creditNotes as credited_minor', 'total_minor');
    }

    /** Balance from the sums loaded by withLedgerSums(). */
    public function loadedBalance(): int
    {
        return max(0, $this->total_minor - ((int) $this->paid_gross_minor - (int) $this->paid_refunded_minor) - (int) $this->credited_minor);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function installments()
    {
        return $this->hasMany(Installment::class)->orderBy('sequence');
    }
}
