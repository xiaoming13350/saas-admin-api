<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Log;

class ModbusCo2Service
{
private array $devices = [
'b_mezzanine' => [
'ip' => '10.254.10.5',
'port' => 13504,
'unit_id' => 1,
'sensors' => 17,
'name' => 'B区夹层',
'concentration_start_reg' => 0,
'status_start_bit' => 0,
],
'a_floor4' => [
'ip' => '10.254.10.5',
'port' => 13503,
'unit_id' => 1,
'sensors' => 28,
'name' => 'A区4层',
'concentration_start_reg' => 0,
'status_start_bit' => 0,
],
'floor6' => [
'ip' => '10.254.10.5',
'port' => 13502,
'unit_id' => 1,
'sensors' => 26,
'name' => '6层',
'concentration_start_reg' => 0,
'status_start_bit' => 0,
],
];

private array $sensorNameMap = [
'A01' => '科创商店103', 'A02' => '科创商店104', 'A03' => '109-2', 'A04' => '109-1',
'A05' => '107', 'A06' => '110', 'A07' => '111', 'A08' => 'B区夹层食堂1',
'A09' => 'B区夹层食堂2', 'A10' => 'B区夹层食堂3', 'A11' => 'B区夹层食堂4',
'A12' => '球幕影院1', 'A13' => 'B区夹层食堂5', 'A14' => 'B区夹层食堂6',
'A15' => 'B区夹层食堂7', 'A16' => 'B区夹层食堂8', 'A17' => '球幕影院2',
'B01' => '401', 'B02' => '402', 'B03' => '403', 'B04' => '404', 'B05' => '405',
'B06' => '407', 'B07' => '408', 'B08' => '409', 'B09' => '413', 'B10' => '414',
'B11' => '412', 'B12' => '411', 'B13' => '304', 'B14' => '蓓蕾厅', 'B15' => '301',
'B16' => '阅览室', 'B17' => '二层会议室', 'B18' => '201', 'B19' => '616', 'B20' => '617',
'B21' => '618', 'B22' => '619', 'B23' => '620', 'B24' => '629', 'B25' => '628',
'B26' => '627', 'B27' => '626', 'B28' => '剧场',
'C01' => '504', 'C02' => '502', 'C03' => '501', 'C04' => '523', 'C05' => '522',
'C06' => '521', 'C07' => '520', 'C08' => '519', 'C09' => '518', 'C10' => '517',
'C11' => '516', 'C12' => '515', 'C13' => '512', 'C14' => '511', 'C15' => '508',
'C16' => '507', 'C17' => '607', 'C18' => '608', 'C19' => '610', 'C20' => '611',
'C21' => '615', 'C22' => '606', 'C23' => '605', 'C24' => '603', 'C25' => '601',
'C26' => '7层会议室',
];

    public function getAreaData(string $areaKey): array
    {
        if (!isset($this->devices[$areaKey])) {
            throw new Exception("未知区域: {$areaKey}");
        }

        $config = $this->devices[$areaKey];
        $sensorsCount = $config['sensors'];

        // ✅ FC03 读取浓度，同时捕获原始报文
        $concResult = $this->readHoldingRegistersWithRaw(
            $config['ip'],
            $config['port'],
            $config['concentration_start_reg'],
            $sensorsCount * 2,
            $config['unit_id'] ?? 1
        );
        $concentrations = $concResult['regs'];
        $fc03Raw = $concResult['raw'];

        // ✅ FC02 读取状态，同时捕获原始报文
        $statusBytes = '';
        $fc02Raw = '';
        if (isset($config['status_start_bit'])) {
            $totalBits = $sensorsCount * 3;
            try {
                $statusBytes = $this->readDiscreteInputsWithRaw(
                    $config['ip'],
                    $config['port'],
                    $config['status_start_bit'],
                    $totalBits,
                    $config['unit_id'] ?? 1
                );
                $fc02Raw = $statusBytes['raw'];
                $statusBytes = $statusBytes['bytes'];
            } catch (\Exception $e) {
                Log::warning("读取FC02状态失败({$areaKey}): " . $e->getMessage());
                $fc02Raw = 'ERROR: ' . $e->getMessage();
            }
        }

        $sensors = [];
        for ($i = 0; $i < $sensorsCount; $i++) {
            $conc = 0.0;
            if (($i * 2 + 1) < count($concentrations)) {
                $conc = $this->parseFloat($concentrations[$i * 2], $concentrations[$i * 2 + 1]);
            }

            $sensorId = $this->generateSensorId($areaKey, $i);
            $baseBit = $i * 3;

            $sensors[] = [
                'id'            => $sensorId,
                'name'          => $this->sensorNameMap[$sensorId] ?? $sensorId,
                'concentration' => $conc,
                'alarm'         => $this->getBitFromBytes($statusBytes, $baseBit),
                'warning'       => $this->getBitFromBytes($statusBytes, $baseBit + 1),
                'online'        => $this->getBitFromBytes($statusBytes, $baseBit + 2),
            ];
        }

        return [
            'area_name' => $config['name'],
            'sensors'   => $sensors,
            // ✅ 新增：原始报文字段，便于厂家核对标准Modbus解析
            'raw_frames' => [
                'fc03_concentration' => $fc03Raw,
                'fc02_status'        => $fc02Raw,
            ],
        ];
    }

    /**
     * FC02 字节级位解析：LSB=bit0，符合标准 Modbus 离散输入规范
     */
    private function getBitFromBytes(string $bytes, int $bitIndex): bool
    {
        $byteIndex = intdiv($bitIndex, 8);
        $bitOffset = $bitIndex % 8;

        if (!isset($bytes[$byteIndex])) {
            return false;
        }

        return ((ord($bytes[$byteIndex]) >> $bitOffset) & 1) === 1;
    }

    /**
     * ✅ FC03 读保持寄存器（返回解析结果 + 原始报文hex）
     */
    private function readHoldingRegistersWithRaw(string $ip, int $port, int $startReg, int $count, int $unitId = 1): array
    {
        $response = $this->modbusRequest($ip, $port, $unitId, 3, $startReg, $count);

        $fc = ord($response[7]);
        if ($fc & 0x80) {
            throw new Exception("Modbus FC03异常: Err=" . ord($response[8]));
        }

        $data = substr($response, 9);
        $regs = [];
        for ($i = 0; $i < strlen($data); $i += 2) {
            $regs[] = unpack('n', substr($data, $i, 2))[1];
        }

        return [
            'regs' => $regs,
            'raw'  => bin2hex($response),
        ];
    }

    /**
     * ✅ FC02 读离散输入（返回字节数据 + 原始报文hex）
     */
    private function readDiscreteInputsWithRaw(string $ip, int $port, int $startBit, int $quantity, int $unitId = 1): array
    {
        $response = $this->modbusRequest($ip, $port, $unitId, 2, $startBit, $quantity);

        $fc = ord($response[7]);
        if ($fc & 0x80) {
            throw new Exception("Modbus FC02异常: Err=" . ord($response[8]));
        }

        return [
            'bytes' => substr($response, 9),
            'raw'   => bin2hex($response),
        ];
    }

    /**
     * 通用 Modbus TCP 请求/响应方法（FC02 & FC03 共用）
     */
    private function modbusRequest(string $ip, int $port, int $unitId, int $fc, int $startAddr, int $quantity): string
    {
        $sock = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        if (!$sock) {
            throw new Exception('Socket创建失败');
        }

        socket_set_option($sock, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 5, 'usec' => 0]);
        socket_set_option($sock, SOL_SOCKET, SO_SNDTIMEO, ['sec' => 5, 'usec' => 0]);

        if (!@socket_connect($sock, $ip, $port)) {
            socket_close($sock);
            throw new Exception("连接 {$ip}:{$port} 失败");
        }

        $transId = 0x0001;
        $protoId = 0;
        $length  = 6;
        $request =
            chr($transId >> 8) . chr($transId & 0xFF) .
            chr($protoId >> 8) . chr($protoId & 0xFF) .
            chr($length >> 8)  . chr($length & 0xFF) .
            chr($unitId) .
            chr($fc) .
            chr($startAddr >> 8) . chr($startAddr & 0xFF) .
            chr($quantity >> 8)  . chr($quantity & 0xFF);

        Log::debug("Modbus FC{$fc} Request Hex: " . bin2hex($request));

        $totalSent = 0;
        $requestLen = strlen($request);
        while ($totalSent < $requestLen) {
            $sent = @socket_write($sock, substr($request, $totalSent), $requestLen - $totalSent);
            if ($sent === false || $sent === 0) {
                socket_close($sock);
                throw new Exception("FC{$fc}发送中断，已发送 {$totalSent}/{$requestLen} 字节");
            }
            $totalSent += $sent;
        }

        $response = '';
        $maxWait = 10;
        $startTime = microtime(true);
        while (strlen($response) < 9 && (microtime(true) - $startTime) < $maxWait) {
            $chunk = @socket_read($sock, 1024);
            if ($chunk === false || $chunk === '') {
                usleep(50000);
                continue;
            }
            $response .= $chunk;
        }

        socket_close($sock);
        Log::debug("Modbus FC{$fc} Response Len=" . strlen($response) . ", Hex=" . bin2hex($response));

        if (strlen($response) < 9) {
            throw new Exception("FC{$fc}响应过短(期望>=9, 实际=" . strlen($response) . ")");
        }

        return $response;
    }

    private function parseFloat(int $highReg, int $lowReg): float
    {
        $bytes = pack('n*', $highReg, $lowReg);
        $float = unpack('f', $bytes)[1] ?? 0.0;
        return is_finite($float) ? round($float, 1) : 0.0;
    }

    private function generateSensorId(string $area, int $index): string
    {
        $prefix = match ($area) {
        'b_mezzanine' => 'A',
            'a_floor4'    => 'B',
            'floor6'      => 'C',
            default       => 'X',
        };
        return $prefix . str_pad($index + 1, 2, '0', STR_PAD_LEFT);
    }
}