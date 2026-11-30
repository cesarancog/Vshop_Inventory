<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuditLogger
{
    private const REDACTED = ['password', 'password_confirmation', 'current_password', 'remember_token', 'date_of_birth', 'idempotency_key'];

    private bool $enabled = true;

    public function log(string $action, string $description, ?Model $subject = null, ?array $old = null, ?array $new = null, ?int $userId = null): void
    {
        if (! $this->enabled) {
            return;
        }

        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        AuditLog::create([
            'user_id' => $userId ?? Auth::id(),
            'action' => $action,
            'auditable_type' => $subject ? class_basename($subject) : null,
            'auditable_id' => $subject && is_numeric($subject->getKey()) ? $subject->getKey() : null,
            'description' => Str::limit($description, 250),
            'old_values' => $this->clean($old),
            'new_values' => $this->clean($new),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
        ]);
    }

    /** Logs only the attributes that changed on an already saved model. */
    public function logChanges(string $action, string $description, Model $model, array $original): void
    {
        $changes = collect($model->getChanges())->except('updated_at');

        if ($changes->isEmpty()) {
            return;
        }

        $this->log($action, $description, $model, collect($original)->only($changes->keys())->all(), $changes->all());
    }

    /** Used by the demo data seeder so generated history does not flood the log. */
    public function withoutLogging(callable $callback): mixed
    {
        $previous = $this->enabled;
        $this->enabled = false;

        try {
            return $callback();
        } finally {
            $this->enabled = $previous;
        }
    }

    private function clean(?array $values): ?array
    {
        return $values === null ? null : collect($values)->except(self::REDACTED)->all();
    }
}
