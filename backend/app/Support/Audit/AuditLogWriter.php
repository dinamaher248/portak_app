<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes one audit row. Only allow-listed, scalar, non-secret keys are ever stored (never codes, proofs, tokens, raw
 * phone numbers or addresses). D4-10: a critical event that cannot be written throws (the action fails with it);
 * an informational one is logged and the request continues (inside a savepoint, so PostgreSQL does not abort the
 * surrounding transaction).
 */
final class AuditLogWriter
{
    /** Keys stored in their own column. user_id (auth events) is the subject. */
    private const COLUMNS = ['actor_user_id', 'subject_user_id', 'organization_id', 'audience', 'outcome'];

    /** Keys stored in the context document. */
    public const CONTEXT_KEYS = [
        'membership_id', 'role', 'status', 'from', 'to', 'token_id', 'reason_code', 'count',
        'assurance', 'phone_masked', 'email_masked', 'identifier_type', 'challenge_id', 'device_id',
        'file_id', 'purpose', 'type', 'definition_id', 'version_id', 'version_no', 'service_id', 'submission_id', 'entry_path', 'mode',
        'request_id', 'quote_id', 'shipment_id', 'fee_rule_id', 'total_minor', 'amount_minor', 'currency_code', 'version_label',
        'job_id', 'offer_id', 'trip_id', 'vehicle_id', 'driver_id', 'case_id', 'document_id', 'licence_id', 'target_organization_id', 'minutes',
        'auth_method', 'charge_id', 'account_id', 'deposit_id', 'refund_id', 'settlement_id', 'method', 'balance_minor', 'assignment_id',
    ];

    /** @param array<string, mixed> $context */
    public function write(string $event, array $context, bool $critical): void
    {
        $row = $this->row($event, $context);

        if ($critical) {
            DB::table('audit_logs')->insert($row);

            return;
        }

        try {
            DB::transaction(fn () => DB::table('audit_logs')->insert($row));
        } catch (Throwable $e) {
            Log::warning('audit.write_failed', ['event' => $event, 'error' => $e::class]);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function row(string $event, array $context): array
    {
        if (isset($context['user_id']) && ! isset($context['subject_user_id'])) {
            $context['subject_user_id'] = $context['user_id'];
        }

        $row = [
            'occurred_at' => now(),
            'event' => mb_substr($event, 0, 100),
            'request_id' => $this->requestId(),
        ];

        foreach (self::COLUMNS as $column) {
            $value = $context[$column] ?? null;
            $row[$column] = is_scalar($value) ? $value : null;
        }
        $row['audience'] = $row['audience'] === null ? null : mb_substr((string) $row['audience'], 0, 40);
        $row['outcome'] = $row['outcome'] === null ? null : mb_substr((string) $row['outcome'], 0, 100);

        $extra = [];
        foreach (self::CONTEXT_KEYS as $key) {
            if (array_key_exists($key, $context) && (is_scalar($context[$key]) || $context[$key] === null)) {
                $extra[$key] = is_string($context[$key]) ? mb_substr($context[$key], 0, 255) : $context[$key];
            }
        }
        $row['context'] = $extra === [] ? null : json_encode($extra, JSON_THROW_ON_ERROR);

        return $row;
    }

    private function requestId(): ?string
    {
        $id = request()->attributes->get('request_id');

        return is_string($id) ? $id : null;
    }
}
