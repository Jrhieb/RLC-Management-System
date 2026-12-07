<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use stdClass;
use Throwable;

class RetentionReceiptLedger
{
    private const TABLE = 'retention_disposal_receipts';

    public function writerConfigured(): bool
    {
        return $this->configured('retention_ledger_writer');
    }

    public function reader(string $name = 'retention_ledger'): Connection
    {
        return $this->independentConnection($name);
    }

    public function writer(): Connection
    {
        return $this->independentConnection('retention_ledger_writer');
    }

    public function replicate(stdClass $receipt): void
    {
        try {
            $this->writer()->table(self::TABLE)->insertOrIgnore(self::fields($receipt));
            if (! $this->contains($receipt)) {
                throw new RuntimeException('Receipt does not match the independent ledger.');
            }
        } catch (Throwable) {
            throw new RuntimeException('Disposal is recorded locally. Receipt replication is unverified. Run retention:verify-ledger --repair after checking the ledger.');
        }
    }

    public function contains(stdClass $receipt): bool
    {
        $copy = $this->reader()->table(self::TABLE)->where('application_reference', $receipt->application_reference)->first();

        return $copy !== null && self::fields($copy) === self::fields($receipt);
    }

    public static function fields(stdClass $receipt): array
    {
        return [
            'review_id' => (int) $receipt->review_id,
            'application_id' => (int) $receipt->application_id,
            'application_reference' => (string) $receipt->application_reference,
            'beneficiary_id' => $receipt->beneficiary_id === null ? null : (int) $receipt->beneficiary_id,
            'classification' => (string) $receipt->classification,
            'method' => (string) $receipt->method,
            'reviewer_id' => (int) $receipt->reviewer_id,
            'approver_id' => (int) $receipt->approver_id,
            'executed_at' => CarbonImmutable::parse($receipt->executed_at, 'UTC')->utc()->toDateTimeString(),
        ];
    }

    private function configured(string $name): bool
    {
        $connection = config('database.connections.'.$name);

        return is_array($connection) && (filled($connection['url'] ?? null)
            || ($connection['driver'] === 'sqlite' && filled($connection['database'] ?? null)));
    }

    private function independentConnection(string $name): Connection
    {
        if (! $this->configured($name) || $name === config('database.default')) {
            throw new RuntimeException('Configure an independent retention receipt ledger connection.');
        }

        $ledger = DB::connection($name);
        $primary = DB::connection();
        if ($ledger->getDriverName() === $primary->getDriverName()
            && $ledger->getDatabaseName() === $primary->getDatabaseName()
            && $ledger->getConfig('host') === $primary->getConfig('host')) {
            throw new RuntimeException('The retention ledger must be independent of the application database.');
        }

        return $ledger;
    }
}
