<?php

declare(strict_types=1);

namespace Tests\Unit;

use Ibiz\Modules\Integrations\Models\IntegrationDevice;
use Ibiz\Modules\IntegrationZkteco\Support\ZktecoProtocol;
use Tests\TestCase;

/**
 * The ZKTeco iclock codec — parsing device uploads and building responses.
 */
class ZktecoProtocolTest extends TestCase
{
    private ZktecoProtocol $protocol;

    protected function setUp(): void
    {
        parent::setUp();

        $this->protocol = new ZktecoProtocol;
    }

    public function test_it_parses_attendance_log_rows(): void
    {
        $body = "1452\t2015-07-30 15:16:28\t0\t1\t0\t0\t0\n"
            ."1453\t2015-07-30 15:16:29\t1\t15\t0\t0\t0\n";

        $rows = $this->protocol->parseAttendanceLog($body);

        $this->assertCount(2, $rows);
        $this->assertSame('1452', $rows[0]['pin']);
        $this->assertSame('2015-07-30 15:16:28', $rows[0]['time']);
        $this->assertSame('0', $rows[0]['status']);
        $this->assertSame('15', $rows[1]['verify']);
    }

    public function test_it_normalizes_attendance_rows_into_punches_with_direction(): void
    {
        $device = new IntegrationDevice;
        $device->id = 7;

        $punches = $this->protocol->normalizeAttendanceLog(
            $device,
            "1452\t2015-07-30 15:16:28\t0\t1\n"
            ."1452\t2015-07-30 18:30:00\t1\t1\n"
            ."1452\tbad-time\t0\t1\n",
        );

        $this->assertCount(2, $punches);
        $this->assertSame(7, $punches[0]->deviceId);
        $this->assertSame('1452', $punches[0]->employeeReference);
        $this->assertSame('in', $punches[0]->direction);
        $this->assertSame('out', $punches[1]->direction);
        $this->assertSame('1452@2015-07-30 15:16:28', $punches[0]->externalPunchId);
    }

    public function test_it_classifies_operation_log_records(): void
    {
        // The record tag is separated from the first field by a SPACE (real wire).
        $body = "OPLOG 4\t14\t2015-07-30 10:22:34\t166\t0\t0\t0\t0\n"
            ."USER PIN=1\tName=Alice\tPri=0\n"
            ."FP PIN=1\tFID=0\tSize=10\tValid=1\tTMP=AAAA\n";

        $records = $this->protocol->parseOperationLog($body);

        $this->assertSame('OPLOG', $records[0]['tag']);
        $this->assertSame('4', $records[0]['code']);
        $this->assertSame('USER', $records[1]['tag']);
        $this->assertSame('1', $records[1]['fields']['PIN']);
        $this->assertSame('Alice', $records[1]['fields']['Name']);
        $this->assertSame('FP', $records[2]['tag']);
        $this->assertSame('0', $records[2]['fields']['FID']);
    }

    public function test_it_parses_a_tagless_first_field(): void
    {
        $record = $this->protocol->parseRecord("PIN=7\tName=Bob");

        $this->assertSame('', $record['tag']);
        $this->assertSame('7', $record['fields']['PIN']);
        $this->assertSame('Bob', $record['fields']['Name']);
    }

    public function test_it_parses_biodata_records(): void
    {
        $body = "BIODATA Pin=9\tNo=0\tIndex=0\tValid=1\tDuress=0\tType=9\tMajorVer=58\tMinorVer=0\tFormat=0\tTmp=QkFTRTY0\n"
            ."USER PIN=9\tName=Zed\n";

        $records = $this->protocol->parseBioData($body);

        $this->assertCount(1, $records);
        $this->assertSame('BIODATA', $records[0]['tag']);
        $this->assertSame('9', $records[0]['fields']['Pin']);
        $this->assertSame('9', $records[0]['fields']['Type']);
    }

    public function test_it_parses_command_replies(): void
    {
        $reply = $this->protocol->parseCommandReply('ID=info8487&Return=0&CMD=DATA');

        $this->assertSame('info8487', $reply['ID']);
        $this->assertSame('0', $reply['Return']);
        $this->assertSame('DATA', $reply['CMD']);
    }

    public function test_it_builds_a_get_option_response_with_a_key(): void
    {
        $response = $this->protocol->buildGetOption('SN123', [
            'Realtime' => 1,
            'PushProtVer' => '2.4.2',
            'Empty' => null,
        ], 'abc123');

        $this->assertStringStartsWith('GET OPTION FROM: SN123', $response);
        $this->assertStringContainsString('Realtime=1', $response);
        $this->assertStringContainsString('PushProtVer=2.4.2', $response);
        $this->assertStringContainsString('KEY=abc123', $response);
        $this->assertStringNotContainsString('Empty', $response);
    }

    public function test_it_builds_command_records_and_acknowledgements(): void
    {
        $this->assertSame('C:cmd1:DATA QUERY ATTLOG', $this->protocol->commandRecord('cmd1', 'DATA QUERY ATTLOG'));
        $this->assertSame('OK: 9', $this->protocol->okCount(9));
    }
}
