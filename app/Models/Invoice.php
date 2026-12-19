<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['issued_at' => 'datetime', 'due_on' => 'date'];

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

    public function installments()
    {
        return $this->hasMany(Installment::class)->orderBy('sequence');
    }
}
