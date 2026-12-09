<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MessengerConversation extends Model
{
    protected $fillable = [
        'company_id',
        'company_integration_id',
        'channel',
        'external_id',
        'participant_id',
        'participant_name',
        'participant_username',
        'client_id',
        'assigned_user_id',
        'last_message_at',
        'last_read_at',
        'is_marked_unread',
        'send_receipt',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'last_read_at' => 'datetime',
            'is_marked_unread' => 'boolean',
            'send_receipt' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(CompanyIntegration::class, 'company_integration_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessengerMessage::class)->orderBy('sent_at')->orderBy('id');
    }
}
