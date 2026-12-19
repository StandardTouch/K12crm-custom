<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['expires_at' => 'date'];

    public function application()
    {
        return $this->belongsTo(Application::class);
    }

    public function documentType()
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
