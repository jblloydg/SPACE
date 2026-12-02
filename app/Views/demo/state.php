<?php use App\Core\Csrf; ?>
<div class="card">
    <h1>Hello, <?= e($user->toArray()['name_first_last']) ?></h1>
    <p class="muted"><?= e($user->email) ?> · roles: <?= e(implode(', ', $user->roleCodes())) ?> · active: <strong><?= e($user->activeRole()?->code()) ?></strong></p>
    <form method="post" action="<?= e(url('/demo/active-role')) ?>" class="row">
        <?= Csrf::field() ?>
        <select name="role"><?php foreach ($user->roleCodes() as $r): ?><option <?= $r === $user->activeRole()?->code() ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select>
        <button type="submit">Switch active role</button>
    </form>
    <p>
        <a class="btn" href="<?= e(url('/profile')) ?>">Edit profile</a>
        <a class="btn" href="<?= e(url('/api/v1/me/schedule')) ?>">My schedule (JSON)</a>
    </p>
    <form method="post" action="<?= e(url('/logout')) ?>"><?= Csrf::field() ?><button type="submit">Log out</button></form>
</div>

<div class="card">
    <h2>Session (stored on the SERVER) — ID <?= e($sessionId) ?></h2>
    <table><?php foreach ($session as $k => $val): ?>
        <tr><th><?= e($k) ?></th><td><code><?= e(is_scalar($val) ? (string) $val : json_encode($val)) ?></code></td></tr>
    <?php endforeach; ?></table>
</div>

<div class="card">
    <h2>Cookies (stored in the BROWSER)</h2>
    <table><?php foreach ($cookies as $k => $val): ?>
        <tr><th><?= e($k) ?></th><td><code><?= e($val) ?></code></td></tr>
    <?php endforeach; ?></table>
    <p class="muted">Read back through Cookie::getTheme() = <strong><?= e($theme) ?></strong>, getPreferredView() = <strong><?= e($view) ?></strong>, getLastViewedRooms() = <strong>[<?= e(implode(', ', $rooms)) ?>]</strong></p>

    <form method="post" action="<?= e(url('/demo/preferences')) ?>">
        <?= Csrf::field() ?>
        <div class="row">
            <div><label>Theme</label><select name="theme"><?php foreach (['system', 'light', 'dark'] as $t): ?><option <?= $t === $theme ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
            <div><label>Schedule view</label><select name="view"><?php foreach (['week', 'day', 'list'] as $t): ?><option <?= $t === $view ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
            <div><label>"Open" room ID</label><input type="number" name="room_id" min="1" placeholder="e.g. 3"></div>
        </div>
        <p><button type="submit">Save to cookies</button></p>
    </form>
</div>
