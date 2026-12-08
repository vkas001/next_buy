<?php

declare(strict_types=1);

namespace Ibiz\Modules\IntegrationZkteco\Support;

use Carbon\CarbonImmutable;
use Ibiz\Modules\Integrations\Data\AttendancePunch;
use Ibiz\Modules\Integrations\Models\IntegrationDevice;

/**
 * Encode/decode for the ZKTeco PUSH (iclock) protocol.
 *
 * Literal spellings of protocol tokens (e.g. `MultiBioDataSupport`, `ViceCard`)
 * are intentional — they are wire names, not code identifiers. Records are
 * `key=value` fields joined by `${HT}`; rows are joined by `${LF}`.
 */
final class ZktecoProtocol
{
    public const LF = "\n";

    public const HT = "\t";

    public const NUL = "\0";

    /** The normalized verification-mode values this server understands. */
    public function __construct(private readonly string $serverPushProtVer = '2.4.2') {}

    // -- Request parsing -----------------------------------------------------

    /**
     * Split an entity into non-empty lines, stripping CR.
     *
     * @return list<string>
     */
    public function lines(string $body): array
    {
        $body = str_replace("\r\n", self::LF, $body);
        $body = str_replace("\r", self::LF, $body);

        return array_values(array_filter(
            array_map('trim', explode(self::LF, trim($body))),
            static fn (string $line): bool => $line !== '',
        ));
    }

    /**
     * Parse `key=value` pairs (e.g. a command reply `ID=..&Return=..&CMD=..`).
     *
     * @return array<string, string>
     */
    public function parsePairs(string $body, string $pairSeparator = '&'): array
    {
        $pairs = [];

        foreach (explode($pairSeparator, trim($body)) as $pair) {
            if ($pair === '' || ! str_contains($pair, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $pair, 2);
            $pairs[ltrim(trim($key), '~')] = trim($value);
        }

        return $pairs;
    }

    /**
     * Parse one tab-delimited record into a tag + key/value map. A record may
     * begin with a tag separated from the first field by a SPACE (`USER PIN=1`,
     * `OPLOG 4`, `BIODATA Pin=…`); the remaining fields are tab-delimited
     * `key=value` pairs.
     *
     * @return array{tag: string, code: string, fields: array<string, string>, positional: list<string>}
     */
    public function parseRecord(string $line): array
    {
        $tokens = explode(self::HT, trim($line));
        $fields = [];
        $positional = [];
        $tag = '';
        $code = '';

        $head = trim((string) array_shift($tokens));

        if ($head !== '') {
            if (preg_match('/^([A-Za-z0-9_]+)\s+(.*)$/', $head, $m) === 1) {
                // `TAG field` / `TAG code` — the tag is space-separated.
                $tag = strtoupper($m[1]);
                $remainder = trim($m[2]);

                if ($remainder !== '' && str_contains($remainder, '=')) {
                    $fields = $this->mergeField($fields, $remainder);
                } else {
                    $code = $remainder;
                }
            } elseif (str_contains($head, '=')) {
                // No tag — the record starts straight at the first field.
                $fields = $this->mergeField($fields, $head);
            } else {
                $tag = strtoupper($head);
            }
        }

        foreach ($tokens as $token) {
            if (str_contains($token, '=')) {
                $fields = $this->mergeField($fields, $token);
            } elseif (trim($token) !== '') {
                $positional[] = $token;
            }
        }

        return ['tag' => $tag, 'code' => $code, 'fields' => $fields, 'positional' => $positional];
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<string, string>
     */
    private function mergeField(array $fields, string $token): array
    {
        if (str_contains($token, '=')) {
            [$key, $value] = explode('=', $token, 2);
            $fields[trim($key)] = $value;
        }

        return $fields;
    }

    /**
     * Parse an ATTLOG upload (protocol §11.2) into normalized punch rows.
     *
     * `Pin HT Time HT Status HT Verify HT Workcode HT Reserved1 HT Reserved2 HT MaskFlag HT Temperature`
     *
     * @return list<array{pin: string, time: string, status: string, verify: string, workcode: string, raw: string}>
     */
    public function parseAttendanceLog(string $body): array
    {
        $rows = [];

        foreach ($this->lines($body) as $line) {
            $cols = explode(self::HT, $line);

            if (count($cols) < 4) {
                continue;
            }

            [$pin, $time, $status, $verify] = array_pad($cols, 4, '');

            $rows[] = [
                'pin' => trim($pin),
                'time' => trim($time),
                'status' => trim($status),
                'verify' => trim($verify),
                'workcode' => trim($cols[4] ?? ''),
                'raw' => $line,
            ];
        }

        return $rows;
    }

    /**
     * Normalize parsed ATTLOG rows into integration punches.
     *
     * @return list<AttendancePunch>
     */
    public function normalizeAttendanceLog(IntegrationDevice $device, string $body): array
    {
        $punches = [];

        // Device records are local wall-clock; when the device declares a valid
        // timezone, convert the instant to UTC (the storage convention).
        $timezone = $device->timezone;
        $useTimezone = is_string($timezone)
            && $timezone !== ''
            && in_array($timezone, timezone_identifiers_list(), true);

        foreach ($this->parseAttendanceLog($body) as $row) {
            if ($row['pin'] === '' || $row['time'] === '') {
                continue;
            }

            try {
                $punchedAt = CarbonImmutable::parse($row['time'], $useTimezone ? $timezone : null);
            } catch (\Throwable) {
                continue;
            }

            if ($useTimezone) {
                $punchedAt = $punchedAt->utc();
            }

            $punches[] = new AttendancePunch(
                deviceId: (int) $device->id,
                externalPunchId: $row['pin'].'@'.$row['time'],
                employeeReference: $row['pin'],
                punchedAt: $punchedAt,
                direction: $this->directionForStatus($row['status']),
                source: 'device',
            );
        }

        return $punches;
    }

    /**
     * Direction from the ATTLOG attendance-status field. ZKTeco uses a small
     * ordinal status set; anything unrecognized stays `unknown`.
     */
    public function directionForStatus(string $status): string
    {
        return match (trim($status)) {
            '0' => 'in',
            '1' => 'out',
            default => 'unknown',
        };
    }

    /**
     * Classify an OPERLOG upload (§11.4-11.13) into records by tag.
     *
     * @return list<array{tag: string, code: string, fields: array<string, string>, positional: list<string>, raw: string}>
     */
    public function parseOperationLog(string $body): array
    {
        $records = [];

        foreach ($this->lines($body) as $line) {
            $parsed = $this->parseRecord($line);
            $parsed['raw'] = $line;
            $records[] = $parsed;
        }

        return $records;
    }

    /**
     * Parse a BIODATA unified-template upload (§11.12).
     *
     * @return list<array{tag: string, fields: array<string, string>, raw: string}>
     */
    public function parseBioData(string $body): array
    {
        return array_values(array_filter(
            $this->parseOperationLog($body),
            static fn (array $record): bool => $record['tag'] === 'BIODATA',
        ));
    }

    /** @return array<string, string> */
    public function parseCommandReply(string $line): array
    {
        return $this->parsePairs($line);
    }

    // -- Responses -----------------------------------------------------------

    /**
     * Build the initialization response (`GET OPTION FROM: SN` + key=values).
     *
     * @param  array<string, scalar|null>  $options
     */
    public function buildGetOption(string $serialNumber, array $options, ?string $key = null): string
    {
        $out = 'GET OPTION FROM: '.$serialNumber.self::LF;

        foreach ($options as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $out .= $name.'='.$value.self::LF;
        }

        if ($key !== null && $key !== '') {
            $out .= 'KEY='.$key.self::LF;
        }

        return $out;
    }

    /** `OK: ${n}` upload acknowledgement (§11). */
    public function okCount(int $count): string
    {
        return 'OK: '.$count;
    }

    /** A `CmdRecord` line: `C:${id}:${description}` (§12). */
    public function commandRecord(string $commandId, string $description): string
    {
        return 'C:'.$commandId.':'.$description;
    }
}
