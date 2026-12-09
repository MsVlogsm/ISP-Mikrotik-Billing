<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportChatAutomation extends Model
{
    protected $fillable = ['name', 'trigger_type', 'keyword', 'response_text', 'priority', 'active', 'created_by'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'priority' => 'integer'];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(SupportChatAutomationRun::class, 'support_chat_automation_id');
    }
}
