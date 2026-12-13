<?php

declare(strict_types=1);

require getenv('SURFACE_AUTOLOAD') ?: dirname(__DIR__, 2).'/autoload.php';
if (is_file(__DIR__.'/vendor/autoload.php')) {
    require_once __DIR__.'/vendor/autoload.php';
}

use Surface\{App, Button, Column, Input, Nsh, Row, Signal, Storage, Text};
use Surface\Native;

$pluginStatus = new Signal('Choose a device capability', key: false);
$pluginActions = [
    'device' => ['Device info', 'info', []],
    'clipboard' => ['Copy demo text', 'writeText', ['text' => 'Ledger']],
    'files' => ['Pick file', 'open', ['mimeType' => '*/*']],
    'notifications' => ['Notification', 'show', ['title' => 'Ledger', 'body' => 'Test notification']],
    'network' => ['Network', 'status', []],
    'secure_storage' => ['Secure storage test', 'set', ['key' => 'ledger-demo', 'value' => 'test']],
    'camera' => ['Camera', 'capture', []],
    'biometrics' => ['Biometrics', 'authenticate', ['title' => 'Ledger test']],
    'haptics' => ['Vibrate', 'vibrate', ['milliseconds' => 100]],
    'location' => ['Location', 'current', []],
    'share' => ['Share demo text', 'text', ['text' => 'Ledger']],
    'permissions' => ['Notification permission', 'status', ['permission' => 'android.permission.POST_NOTIFICATIONS']],
];
$pluginPanel = static function () use ($pluginStatus, $pluginActions): Column {
    $buttons = [];
    foreach ($pluginActions as $plugin => [$label, $operation, $payload]) {
        $buttons[] = new Button('plugin-'.$plugin, $label, static function () use ($pluginStatus, $plugin, $operation, $payload, $label): void {
            $pluginStatus->set($label.': waiting...');
            try {
                Native::request($plugin, $operation, $payload)->then(
                    static function ($value) use ($pluginStatus, $plugin, $label): void {
                        if ($plugin === 'files' && is_array($value) && isset($value['id'])) {
                            $name = $value['name'] ?? 'Document';
                            $size = isset($value['size']) ? ' ('.number_format($value['size']).' bytes)' : '';
                            Native::request('files', 'close', ['id' => $value['id']])->then(
                                static fn () => $pluginStatus->set("Selected: $name$size"),
                                static fn (Throwable $error) => $pluginStatus->set($error->getMessage()),
                            );
                            return;
                        }
                        $message = 'Completed';
                        if ($value === false || $value === null) {
                            $message = match ($plugin) {
                                'files' => 'No file selected',
                                'camera' => 'Photo capture cancelled',
                                'biometrics' => 'Authentication cancelled',
                                'notifications' => 'Notification permission declined',
                                'location' => 'Location request declined or interrupted',
                                'haptics' => 'Vibration is not supported on this device',
                                default => 'No result returned',
                            };
                        }
                        $pluginStatus->set($label.': '.$message);
                    },
                    static fn (Throwable $error) => $pluginStatus->set($label.': '.(
                        $error instanceof Surface\NativePluginException ? $error->reason : $error->getMessage()
                    )),
                );
            } catch (Throwable $error) {
                $pluginStatus->set($error->getMessage());
            }
        }, class: 'h-10 w-full items-center justify-center rounded-md bg-secondary text-secondary-foreground');
    }
    return new Column('plugin-panel', [
        new Text('plugin-title', 'Android plugins', class: 'text-lg font-semibold'),
        new Text('plugin-status', $pluginStatus->get(), class: 'text-sm text-muted-foreground'),
        ...$buttons,
    ], class: 'w-full gap-2 p-4 rounded-xl border border-border bg-card');
};

$storage = new Storage('surface-finance');
$transactions = new Signal($storage->exists('transactions.json') ? $storage->readJson('transactions.json') : []);
$description = new Signal('');
$amount = new Signal('');
$category = new Signal('General');
$kind = new Signal('expense');
$query = new Signal('');
$filter = new Signal('all');
$status = new Signal('');
$dark = new Signal(true);
App::colorScheme('dark');

$money = static fn (int $cents): string => ($cents < 0 ? '-' : '').'$'.number_format(abs($cents) / 100, 2);

$save = static function (array $items) use ($storage, $transactions, $status): bool {
    try {
        $storage->writeJson('transactions.json', $items);
        $transactions->set($items);
        $status->set('');
        return true;
    } catch (RuntimeException|JsonException $error) {
        $status->set($error->getMessage());
        return false;
    }
};

$add = static function () use ($transactions, $description, $amount, $category, $kind, $status, $save): void {
    $name = trim($description->get());
    $value = trim(str_replace(',', '.', $amount->get()));
    if ($name === '' || !preg_match('/\A(\d{1,7})(?:\.(\d{1,2}))?\z/', $value, $parts)) {
        $status->set('Enter a description and a valid amount, e.g. 12.50.');
        return;
    }
    $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    if ($cents === 0) {
        $status->set('Amount must be greater than zero.');
        return;
    }
    $items = $transactions->get();
    array_unshift($items, [
        'id' => bin2hex(random_bytes(8)),
        'description' => $name,
        'category' => trim($category->get()) ?: 'General',
        'kind' => $kind->get(),
        'cents' => $cents,
        'date' => date('Y-m-d'),
    ]);
    if ($save($items)) {
        $description->set('');
        $amount->set('');
        $status->set('Transaction saved.');
    }
};

$visible = static fn (): array => array_values(array_filter($transactions->get(), static function (array $item) use ($query, $filter): bool {
    $search = trim($query->get());
    return ($filter->get() === 'all' || $item['kind'] === $filter->get())
        && ($search === '' || stripos($item['description'].' '.$item['category'], $search) !== false);
}));

$export = static function () use ($visible, $status): void {
    $stream = fopen('php://temp', 'w+');
    fputcsv($stream, ['Date', 'Description', 'Category', 'Type', 'Amount'], escape: '');
    foreach ($visible() as $item) {
        // Keep descriptions as literal text when opened in spreadsheet software.
        $literal = static fn (string $text): string => preg_match('/\A[=+\-@\t\r]/', $text) ? "'".$text : $text;
        fputcsv($stream, [$item['date'], $literal($item['description']), $literal($item['category']),
            $item['kind'], number_format($item['cents'] / 100, 2, '.', '')], escape: '');
    }
    rewind($stream);
    $csv = stream_get_contents($stream);
    fclose($stream);
    Native::request('clipboard', 'writeText', ['text' => $csv])->then(
        fn () => $status->set('CSV copied to clipboard.'),
        fn (Throwable $error) => $status->set($error->getMessage()),
    );
};

App::run(static function () use ($transactions, $description, $amount, $category, $kind, $query, $filter, $status, $dark, $money, $add, $save, $visible, $export, $pluginPanel): Column {
    $income = $expense = 0;
    $categories = [];
    foreach ($transactions->get() as $item) {
        if ($item['kind'] === 'income') {
            $income += $item['cents'];
        } else {
            $expense += $item['cents'];
            $categories[$item['category']] = ($categories[$item['category']] ?? 0) + $item['cents'];
        }
    }
    arsort($categories);
    $chart = [];
    foreach (array_slice($categories, 0, 5, true) as $name => $cents) {
        $id = hash('sha256', $name);
        $chart[] = new Column("category-$id", [
            new Row("category-label-$id", [
                new Text("category-name-$id", $name, class: 'flex-1 text-sm'),
                new Text("category-value-$id", $money($cents), class: 'text-sm font-medium'),
            ], class: 'w-full'),
            new Nsh("category-bar-$id", 'Canvas', attributes: ['commands' => [
                ['fillColor', $dark->get() ? '#262626' : '#e5e5e5'], ['fillRect', 0, 0, 240, 6],
                ['fillColor', '#737373'], ['fillRect', 0, 0, 240 * $cents / max(1, $expense), 6],
            ]], class: 'h-2 w-60'),
        ], class: 'gap-1');
    }
    $rows = [];
    foreach ($visible() as $item) {
        $id = $item['id'];
        $positive = $item['kind'] === 'income';
        $rows[] = new Row("transaction-$id", [
            new Column("details-$id", [
                new Text("description-$id", $item['description'], class: 'font-medium'),
                new Text("metadata-$id", $item['category'].'  /  '.$item['date'], class: 'text-xs text-muted-foreground'),
            ], class: 'flex-1 gap-1'),
            new Text("amount-$id", ($positive ? '+' : '-').$money($item['cents']),
                class: $positive ? 'font-semibold text-green-400' : 'font-semibold text-rose-400'),
            new Button("delete-$id", 'Delete', static function () use ($transactions, $save, $id, $status): void {
                if ($save(array_values(array_filter($transactions->get(), static fn ($entry) => $entry['id'] !== $id)))) {
                    $status->set('Transaction deleted.');
                }
            }, class: 'h-8 px-3 rounded-md items-center justify-center bg-secondary text-secondary-foreground'),
        ], class: 'items-center gap-2 p-3 rounded-lg border border-border bg-card');
    }
    $card = static fn (string $id, string $label, string $value, string $color): Column => new Column($id, [
        new Text("$id-label", $label, class: 'text-xs text-muted-foreground'),
        new Text("$id-value", $value, class: "text-2xl font-semibold $color"),
    ], class: 'w-full sm:flex-1 gap-2 rounded-xl border border-border bg-card p-4');
    $choice = static fn (string $id, string $text, string $value, Signal $signal): Button =>
        new Button($id, $text, fn () => $signal->set($value), class: 'h-9 px-3 rounded-md items-center justify-center '.($signal->get() === $value ? 'bg-primary text-primary-foreground' : 'bg-secondary text-secondary-foreground'));

    return new Column('finance', [
        new Nsh('page-scroll', 'Scroll', children: [
        new Column('finance-content', [
        new Nsh('header', 'View', children: [
            new Column('brand', [
                new Text('title', 'Ledger', class: 'text-3xl font-semibold text-foreground'),
                new Text('subtitle', 'Personal finance / local workspace', class: 'text-sm text-muted-foreground'),
            ], class: 'w-full sm:flex-1 gap-1'),
            new Row('header-actions', [
            new Button('appearance', $dark->get() ? 'Light mode' : 'Dark mode', static function () use ($dark): void {
                $dark->set(!$dark->get());
                App::colorScheme($dark->get() ? 'dark' : 'light');
            }, class: 'h-9 px-3 rounded-md items-center justify-center bg-secondary text-secondary-foreground'),
            new Button('export', 'Copy CSV', $export, class: 'h-9 px-3 rounded-md items-center justify-center bg-primary text-primary-foreground'),
            ], class: 'gap-2'),
        ], class: 'flex-col sm:flex-row sm:items-center gap-3'),
        new Nsh('summary', 'View', children: [
            $card('balance', 'BALANCE', $money($income - $expense), 'text-foreground'),
            $card('income', 'INCOME', $money($income), 'text-green-400'),
            $card('expense', 'EXPENSES', $money($expense), 'text-rose-400'),
        ], class: 'flex-col sm:flex-row gap-3'),
        new Nsh('content', 'View', children: [
            new Column('sidebar', [
                new Text('add-title', 'New transaction', class: 'text-lg font-semibold'),
                new Row('kind', [$choice('expense-type', 'Expense', 'expense', $kind),
                    $choice('income-type', 'Income', 'income', $kind)], class: 'gap-2'),
                new Input('description', $description->get(), $description->set(...), placeholder: 'Description', class: 'h-10 w-full px-3 rounded-md border border-input bg-background'),
                new Input('amount', $amount->get(), $amount->set(...), placeholder: 'Amount (USD)', class: 'h-10 w-full px-3 rounded-md border border-input bg-background'),
                new Input('category', $category->get(), $category->set(...), placeholder: 'Category', class: 'h-10 w-full px-3 rounded-md border border-input bg-background'),
                new Button('add', 'Add transaction', $add, class: 'h-10 w-full rounded-md items-center justify-center bg-primary text-primary-foreground'),
                new Text('chart-title', 'Spending by category', class: 'text-base font-semibold mt-4'),
                ...($chart ?: [new Text('chart-empty', 'No expenses yet', class: 'text-sm text-muted-foreground')]),
            ], class: 'w-full md:w-72 shrink-0 gap-3 p-4 rounded-xl border border-border bg-card'),
            new Column('history', [
                new Text('history-title', 'Transactions', class: 'text-lg font-semibold'),
                new Input('search', $query->get(), $query->set(...), placeholder: 'Search transactions', class: 'h-10 w-full px-3 rounded-md border border-input bg-background'),
                new Row('filters', [$choice('all', 'All', 'all', $filter),
                    $choice('only-income', 'Income', 'income', $filter),
                    $choice('only-expense', 'Expenses', 'expense', $filter)], class: 'gap-2'),
                new Column('list', $rows ?: [new Text('empty', 'No matching transactions', class: 'text-muted-foreground')], class: 'gap-2'),
            ], class: 'w-full md:flex-1 min-w-0 gap-3 p-4 rounded-xl border border-border bg-card'),
        ], class: 'flex-col md:flex-row gap-4'),
        new Text('status', $status->get(), class: 'text-sm text-muted-foreground'),
        $pluginPanel(),
        ], class: 'w-full gap-4 p-4 md:p-6'),
        ], class: 'flex-1 w-full'),
    ], class: 'flex-1 bg-background text-foreground');
}, 'Ledger / SurfacePHP', 980, 720);
