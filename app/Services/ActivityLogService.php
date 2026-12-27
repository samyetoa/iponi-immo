<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Throwable;

/**
 * Records what users do in the app. Controllers call record() after each action.
 *
 * Logging never breaks the action it describes: a failure is reported and swallowed.
 */
class ActivityLogService
{
    /** Never store the value of these fields. */
    private const SENSITIVE = ['password', 'password_confirmation', 'current_password', 'code', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    public function __construct(private readonly Request $request, private readonly StringSanitizationService $sanitizer) {}

    /**
     * @param  string  $action  machine name such as "shop.created"
     * @param  string  $description  human sentence such as "Created shop A-01"
     * @param  array<string, mixed>  $properties  extra details (changes, input), secrets are removed
     */
    public function record(string $action, string $description, ?Model $subject = null, array $properties = [], ?User $user = null): ?ActivityLog
    {
        try {
            $user ??= auth()->user();

            return ActivityLog::create([
                'user_id' => $user?->getKey(),
                'action' => $action,
                'description' => mb_substr($this->sanitizer->sanitize($description), 0, 255),
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'properties' => $properties ? $this->clean($properties) : null,
                'ip_address' => $this->request->ip(),
                'user_agent' => $this->request->userAgent() ? mb_substr($this->request->userAgent(), 0, 255) : null,
            ]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * What changed on a model that was just saved, as ['field' => ['from' => old, 'to' => new]].
     *
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public function changes(Model $model): array
    {
        $changes = [];

        foreach ($model->getChanges() as $field => $to) {
            if ($field === 'updated_at' || in_array($field, self::SENSITIVE, true)) {
                continue;
            }
            $changes[$field] = ['from' => $model->getPrevious()[$field] ?? null, 'to' => $to];
        }

        return $changes;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function clean(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, self::SENSITIVE, true)) {
                $data[$key] = '[hidden]';
            } elseif (is_array($value)) {
                $data[$key] = $this->clean($value);
            } elseif ($value instanceof \BackedEnum) {
                $data[$key] = $value->value;
            } elseif ($value instanceof \DateTimeInterface) {
                $data[$key] = $value->format('Y-m-d H:i:s');
            }
        }

        return $data;
    }
}
