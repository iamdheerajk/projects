<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortfolioItem extends Model
{
    protected $table = 'portfolio_items';

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(Portfolio::class, 'portfolio_id');
    }

    public function skillEvidence(): BelongsTo
    {
        return $this->belongsTo(SkillEvidence::class, 'skill_evidence_id');
    }
}
