<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StandardJournalTemplateLine extends Model
{
    use HasFactory, Auditable;

    protected $table = 'standard_journal_template_lines';
    protected $primaryKey = 'template_line_id';
    public $timestamps = false;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'template_id',
        'line_order',
        'account_id',
        'side',
        'currency_code',
        'default_amount',
        'narration',
    ];

    protected $casts = [
        'template_id' => 'integer',
        'line_order' => 'integer',
        'account_id' => 'integer',
        'default_amount' => 'decimal:3',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(StandardJournalTemplate::class, 'template_id', 'template_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id', 'account_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'currency_code');
    }
}
