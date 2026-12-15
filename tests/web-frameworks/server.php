<?php
declare(strict_types=1);
require_once __DIR__.'/../support.php';
function freeAddress(): string
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    return $address;
}
function waitServer($server, string $address): void
{
    until(function () use ($server, $address) {
        ensure(proc_get_status($server)['running'], 'PHP server exited');
        $client = @stream_socket_client("tcp://$address", $errno, $error, .1);
        if ($client) {
            fclose($client);
            return true;
        }
        return false;
    }, "Server $address", 10, 50000);
}
