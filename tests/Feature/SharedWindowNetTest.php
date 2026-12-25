<?php

// 自動生成: Warp monorepo の shared/tests/WindowNetTest.php から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。

/*
 * 窓の網（2026-12-25）。値を入れて開く窓と保存のメソッドは、tests/window-net.php に流し方・試験・理由つきの例外のどれかを書く。
 * 流し方を書いた窓は、ここで 3 通り流す：
 *   A が開く → B が別の欄・別の行を変える → A がそのまま保存 → B の変更が残る
 *   A が開く → B が別の欄・別の行を変える → A が別の欄を変えて保存 → 両方が残る
 *   A が開く → B が同じ欄を変える → A が同じ欄を変えて保存 → B の値が残り、知らせが出る
 * 書き方は shared/docs/change-rules.md の「窓を足すときの決まり」。
 */

use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Support/window-net.php';

/** 出た知らせを取り出して空にする（Notification::assertNotified() と同じ読み方） @return list<string|null> */
$statuses = function (): array {
    if (class_exists(NotificationMailbox::class)) {
        app(NotificationMailbox::class)->flush();
    }

    $component = new Notifications;
    $component->mount();
    $component->pullNotificationsFromSession();

    return $component->notifications->map(fn ($notification) => $notification->getStatus())->values()->all();
};

it('window net: every window is declared and no risky code is left', function () {
    expect(WarpWindowNet::problems(dirname(__DIR__, 2)))->toBe([]);
});

it('window net: index names still fit MySQL when the connection has a table prefix like app_', function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        expect(true)->toBeTrue();

        return;
    }

    // Laravel の既定（prefix_indexes）は接頭辞を index の名前にも付ける。MySQL の名前は 64 字まで
    $names = collect(DB::select("select name from sqlite_master where type = 'index' and tbl_name like 'warp\\_%' escape '\\' and name not like 'sqlite\\_%' escape '\\'"))->pluck('name');

    expect($names->filter(fn (string $name): bool => strlen('app_'.$name) > 64)->values()->all())->toBe([]);
});

foreach (WarpWindowNet::declarations(dirname(__DIR__))['windows'] as $key => $window) {
    if (isset($window['test'])) {
        continue;
    }

    it("window net: {$key}", function (string $case) use ($window, $statuses) {
        // 'one' => true の窓は欄が 1 つだけ（「別の欄を変えて保存」が無い）。
        // 'refuses' => true の窓は、同僚がどこを変えていても断る（版で比べる）
        foreach (['open', 'theirs', 'read', 'same', ...empty($window['one']) ? ['mine', ...empty($window['refuses']) ? ['wrote'] : []] : []] as $part) {
            expect(isset($window[$part]))->toBeTrue("tests/window-net.php に {$part} が無い");
        }

        $context = isset($window['seed']) ? $window['seed']() : null;
        // 試験の静的な設定を戻す
        isset($window['after']) && test()->beforeApplicationDestroyed($window['after']);
        $save = $window['save'] ?? fn (object $page) => $page->callMountedAction();
        $page = $window['open']($context);
        $same = $case === 'same';
        // 同じ欄の衝突で見る値が違う窓は same.read を書く
        $read = ($same ? $window['same']['read'] ?? null : null) ?? $window['read'];

        // 窓が開いていないと、何も保存されずに通ってしまう
        if (! isset($window['save'])) {
            expect($page->instance()->mountedActions)->not->toBe([], '窓が開いていない');
        }

        ($same ? $window['same']['theirs'] : $window['theirs'])($context);
        $theirs = $read($context);

        if ($case !== 'untouched') {
            ($same ? $window['same']['mine'] : $window['mine'])($page, $context);
        }

        $statuses();
        $save($page, $context);

        expect($read($context))->toEqual($theirs, '同僚の変更が消えた・戻った');

        $refused = ! empty($window['refuses']);

        if ($case === 'beside' && ! $refused) {
            expect($window['wrote']($context))->toBeTrue('自分の変更が保存されていない（試験が空振りしている）');
        }

        if ($same || $refused) {
            $warned = isset($window['warned'])
                ? $window['warned']($page, $context)
                : $page->errors()->isNotEmpty() || array_intersect($statuses(), ['danger', 'warning']) !== [];

            expect($warned)->toBeTrue('同じ欄の衝突を知らせていない');
        } elseif (! isset($window['save'])) {
            expect($page->errors()->all())->toBe([])
                ->and($page->instance()->mountedActions)->toBe([], '保存が済んでいない');
        }
    })->with(empty($window['one']) ? ['untouched', 'beside', 'same'] : ['untouched', 'same']);
}
