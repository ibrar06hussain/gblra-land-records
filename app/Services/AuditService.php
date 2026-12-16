<?php

namespace App\Services;

use App\Models\AuditEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;

class AuditService
{
    public function log(
        string $eventType,
        string $description,
        ?Model $auditable = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $userId = null
    ): AuditEvent {
        return AuditEvent::create([
            'id' => (string) Str::uuid(),
            'user_id' => $userId ?? Auth::id(),
            'event_type' => $eventType,
            'auditable_type' => $auditable ? $auditable->getMorphClass() : null,
            'auditable_id' => $auditable ? (string) $auditable->getKey() : null,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => Request::ip(),
            'user_agent' => Str::limit((string) Request::userAgent(), 250, ''),
            'created_at' => now(),
        ]);
    }
}
