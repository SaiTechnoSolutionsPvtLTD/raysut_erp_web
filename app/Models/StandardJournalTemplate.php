<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StandardJournalTemplate extends Model
{
    use HasFactory, Auditable;

    protected $table = 'standard_journal_templates';
    protected $primaryKey = 'template_id';
    public $timestamps = true;

    public string $moduleName = 'Finance — Core Accounting';

    protected $fillable = [
        'template_code',
        'template_name',
        'narration',
        'branch_id',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'branch_id' => 'integer',
        'is_active' => 'boolean',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(StandardJournalTemplateLine::class, 'template_id', 'template_id')
            ->orderBy('line_order')
            ->orderBy('template_line_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'branch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by', 'user_id');
    }

    public function journals(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'source_id', 'template_id')
            ->where('source_type', 'SJV');
    }

    public function isUsed(): bool
    {
        return $this->journals()->exists();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
