<?php

declare(strict_types=1);

namespace Surface;

use InvalidArgumentException;
use Throwable;

/** @internal The mobile builder supplies the installed plugin list, never the preview server. */
final class DevClient
{
    /** @return array{string, string} */
    public static function pairing(#[\SensitiveParameter] string $code): array
    {
        if (!str_starts_with($code, 'surfacego://connect?') || strlen($code) > 2048) {
            throw new InvalidArgumentException('Scan the pairing code printed by surface dev.');
        }
        parse_str(substr($code, strlen('surfacego://connect?')), $fields);
        if (!is_string($fields['server'] ?? null) || !is_string($fields['token'] ?? null)) {
            throw new InvalidArgumentException('Invalid pairing code.');
        }
        PreviewAddress::endpoint($fields['server'], $fields['token']);
        return [$fields['server'], $fields['token']];
    }

    /** @param array<string, list<string>|null> $installed */
    public static function run(string $label, array $installed): void
    {
        $address = new Signal('http://127.0.0.1:8765', key: false);
        $token = new Signal('', key: false);
        $message = new Signal('', key: false);
        $scanning = new Signal(false, key: false);
        $fail = static function (Throwable $error) use ($message, $scanning): void {
            $scanning->set(false);
            $message->set($error->getMessage());
        };
        $connect = static function () use ($address, $token, $message, $installed, $fail): void {
            try {
                App::connectPreview(
                    trim($address->get()),
                    trim($token->get()),
                    showHome: true,
                    plugins: new PreviewPlugins($installed),
                );
                $token->set('');
                $message->set('');
            } catch (Throwable $error) {
                $fail($error);
            }
        };
        $scan = static function () use ($address, $token, $message, $scanning, $fail): void {
            $scanning->set(true);
            $message->set('');
            try {
                Native::request('qr_scanner', 'scan', [
                    'includeBarcodes' => false,
                ])->then(static function (?string $code) use ($address, $token, $scanning, $fail): void {
                    $scanning->set(false);
                    if ($code === null) {
                        return;
                    }
                    try {
                        [$url, $secret] = self::pairing($code);
                        $address->set($url);
                        $token->set($secret);
                    } catch (Throwable $error) {
                        $fail($error);
                    }
                }, $fail);
            } catch (Throwable $error) {
                $fail($error);
            }
        };
        App::run(
            static function () use (
                $label,
                $address,
                $token,
                $message,
                $scanning,
                $connect,
                $scan,
                $installed,
            ): Column {
                $field = 'h-12 w-full rounded-xl px-3 border border-input bg-background';
                $button = 'h-12 w-full rounded-xl items-center justify-center font-medium';
                $nodes = [
                    new Text('dev-title', $label, class: 'text-2xl font-semibold'),
                    new Text('dev-info', 'Dev Client · ' . count($installed) . ' native plugins'),
                    new Text('dev-help', 'Run surface dev on your computer. Connect only to a server you trust.'),
                ];
                if (array_key_exists('qr_scanner', $installed)) {
                    $nodes[] = new Button(
                        'dev-scan',
                        'Scan pairing code',
                        $scan,
                        disabled: $scanning->get(),
                        class: "$button bg-secondary text-secondary-foreground",
                    );
                }
                $nodes[] = new Text('dev-server-label', 'Server address');
                $nodes[] = new Input('dev-server', $address->get(), $address->set(...), class: $field);
                $nodes[] = new Text('dev-token-label', 'Pairing token');
                $nodes[] = new Input('dev-token', $token->get(), $token->set(...), class: $field, masked: true);
                $nodes[] = new Button(
                    'dev-connect',
                    'Connect',
                    $connect,
                    disabled: $scanning->get(),
                    class: "$button bg-primary text-primary-foreground",
                );
                if ($message->get() !== '') {
                    $nodes[] = new Text('dev-message', $message->get(), class: 'text-destructive');
                }
                return new Column('dev-client', $nodes, spacing: 12, padding: 20, class: 'w-full bg-background');
            },
            title: $label,
            width: 420,
            height: 800,
            avoidKeyboard: true,
        );
    }
}
