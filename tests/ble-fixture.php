<?php

declare(strict_types=1);

// Virtual peripheral for the private Android emulator's H4 loopback transport.
// The advertisement deliberately omits the name: clients must read GAP.
require __DIR__ . '/support.php';
$socket = stream_socket_client('tcp://127.0.0.1:17307', $errno, $error, 5);
stream_set_timeout($socket, 120);
$receive = static function (int $size) use ($socket): string {
    $data = '';
    while (strlen($data) < $size) {
        $chunk = fread($socket, $size - strlen($data));
        ensure($chunk !== false && $chunk !== '', 'Emulator transport closed');
        $data .= $chunk;
    }
    return $data;
};

$command = static function (int $opcode, string $data = '') use ($socket, $receive): void {
    fwrite($socket, "\x01" . pack('vC', $opcode, strlen($data)) . $data);
    do {
        ensure($receive(1) === "\x04", 'Expected HCI event');
        [$type, $size] = array_values(unpack('CC/CL', $receive(2)));
        $response = $receive($size);
    } while ($type !== 0x0e);
    ensure(
        substr($response, 1, 3) === pack('vC', $opcode, 0),
        sprintf('HCI command %04x failed: %s', $opcode, bin2hex($response)),
    );
};

$command(0x0c03); // reset
$command(0x0c01, hex2bin('ffffffffffff1f20'));
$command(0x2001, hex2bin('1f00000000000000'));
$command(0x2005, hex2bin('9078563412f0'));
$command(0x2006, pack('vvCCC', 160, 160, 0, 1, 0) . str_repeat("\0", 6) . "\x07\0");
$command(0x2008, "\x08" . str_pad(hex2bin('02010604ffffff01'), 31, "\0"));
$command(0x2009, str_repeat("\0", 32));
$command(0x200a, "\x01");
echo "Ready\n";

function respond(string $request, array &$attributes, string $result): string
{
    $op = ord($request[0]);
    if ($op === 2) {
        return "\x03" . pack('v', 23);
    }
    $start = unpack('v', $request, 1)[1];
    $error = fn($reason) => pack('CCvC', 1, $op, $start, $reason);
    if ($op === 0x0a) {
        return isset($attributes[$start]) ? "\x0b" . $attributes[$start][1] : $error(1);
    }
    if ($op === 0x12 || $op === 0x52) {
        if ($start !== 6) {
            return $error(3);
        }
        $attributes[6][1] = substr($request, 3);
        file_put_contents($result, $attributes[6][1]);
        return $op === 0x12 ? "\x13" : '';
    }
    if (!in_array($op, [4, 6, 8, 16], true)) {
        return $error(6);
    }
    $end = unpack('v', $request, 3)[1];
    $uuid = $op === 4 ? null : unpack('v', $request, 5)[1];
    foreach ($attributes as $handle => [$type, $value]) {
        if ($handle < $start || $handle > $end || $uuid !== null && $uuid !== $type) {
            continue;
        }
        $last = $handle === 1 ? 3 : 6;
        if ($op === 6 && substr($request, 7) !== $value) {
            continue;
        }
        // One record per reply exercises Android's continuation requests.
        return match ($op) {
            4 => "\x05" . (is_int($type) ? "\x01" . pack('vv', $handle, $type) : "\x02" . pack('v', $handle) . $type),
            6 => "\x07" . pack('vv', $handle, $last),
            8 => pack('CCv', 9, 2 + strlen($value), $handle) . $value,
            16 => pack('CCvv', 17, 4 + strlen($value), $handle, $last) . $value,
        };
    }
    return $error(10);
}

$uuid = fn($suffix) => strrev(hex2bin("2c65e2f{$suffix}4a0f4f8793c57c4178812b1a"));
$attributes = [
    1 => [0x2800, pack('v', 0x1800)],
    2 => [0x2803, pack('Cvv', 2, 3, 0x2a00)],
    3 => [0x2a00, 'SurfaceProbe'],
    4 => [0x2800, $uuid(0)],
    5 => [0x2803, pack('Cv', 10, 6) . $uuid(1)],
    6 => [$uuid(1), 'initial'],
];
while (true) {
    $type = $receive(1);
    if ($type === "\x04") {
        $event = $receive(2);
        $receive(ord($event[1]));
        continue;
    }
    ensure($type === "\x02", 'Expected ACL packet');
    $header = unpack('vhandle/vsize', $receive(4));
    $payload = $receive($header['size']);
    if (substr($payload, 2, 2) !== "\x04\x00") {
        continue;
    }
    $reply = respond(substr($payload, 4), $attributes, $argv[1]);
    if ($reply !== '') {
        fwrite(
            $socket,
            "\x02" . pack('vvvv', $header['handle'] & 0xfff, strlen($reply) + 4, strlen($reply), 4) . $reply,
        );
    }
}
