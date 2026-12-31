<?php

namespace App\Models;

use Carbon\Carbon;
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
        'archived_at',
        'messages_cleared_at',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'last_read_at' => 'datetime',
            'is_marked_unread' => 'boolean',
            'send_receipt' => 'boolean',
            'archived_at' => 'datetime',
            'messages_cleared_at' => 'datetime',
        ];
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isGroupChat(): bool
    {
        foreach ([$this->external_id, $this->participant_id] as $id) {
            if (is_string($id) && str_contains($id, '@g.us')) {
                return true;
            }
        }

        return false;
    }

    public function skipsRestoredMessage(mixed $sentAt): bool
    {
        if ($this->messages_cleared_at === null || $sentAt === null || $sentAt === '') {
            return false;
        }

        $at = $sentAt instanceof \DateTimeInterface
            ? Carbon::parse($sentAt)
            : Carbon::parse((string) $sentAt);

        return $at->lte($this->messages_cleared_at);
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
