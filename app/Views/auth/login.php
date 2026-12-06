<div class="card">
    <h1>SPACE</h1>
    <p class="muted">Class schedules, attendance, room reservations and petition classes for the IT Program.</p>
    <form method="get" action="<?= e(url('/auth/google')) ?>">
        <label><input type="checkbox" name="remember" value="1"> Remember me on this device</label>
        <?php if (!empty($captchaKey)): ?>
            <script src="https://www.google.com/recaptcha/api.js" async defer></script>
            <div class="g-recaptcha" data-sitekey="<?= e($captchaKey) ?>"></div>
        <?php endif; ?>
        <p><button type="submit">Sign in with Google</button></p>
        <p class="muted">Use your @<?= e($domain) ?> account.</p>
    </form>
</div>

<?php if ($devLogin): ?>
<div class="card">
    <h2>Local test login (APP_ENV=local only)</h2>
    <form method="get" action="<?= e(url('/dev/login')) ?>">
        <label for="email">Seeded account</label>
        <select id="email" name="email">
            <?php foreach (['admin', 'programhead', 'adviser1', 'faculty1', 'faculty2', 'mayor1', 'student1', 'student2', 'student3'] as $u): ?>
                <option value="<?= e("$u@$domain") ?>"><?= e("$u@$domain") ?></option>
            <?php endforeach; ?>
        </select>
        <label><input type="checkbox" name="remember" value="1"> Remember me</label>
        <p><button type="submit">Log in without Google</button></p>
    </form>
</div>
<?php endif; ?>
