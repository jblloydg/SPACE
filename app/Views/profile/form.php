<?php use App\Core\Csrf;
$v = static fn (string $k) => e($values[$k] ?? '');
$err = static fn (string $k) => isset($errors[$k]) ? '<div class="err">' . e(implode(' ', $errors[$k])) . '</div>' : '';
?>
<div class="card">
    <h1>Your profile <span class="muted">— step <?= $step ?> of <?= $isStudent ? 2 : 1 ?></span></h1>
    <p class="muted">Shown as <strong><?= e($preview['lf']) ?></strong> · <?= e($preview['fl']) ?></p>

<?php if ($step === 1): ?>
    <form method="post" action="<?= e(url('/profile/step1')) ?>">
        <?= Csrf::field() ?>
        <label for="last_name">Last name</label>
        <input id="last_name" name="last_name" value="<?= $v('last_name') ?>" required maxlength="100"><?= $err('last_name') ?>
        <label for="first_name">First name</label>
        <input id="first_name" name="first_name" value="<?= $v('first_name') ?>" required maxlength="100"><?= $err('first_name') ?>
        <label for="middle_name">Middle name</label>
        <input id="middle_name" name="middle_name" value="<?= $v('middle_name') ?>" maxlength="100"><?= $err('middle_name') ?>
        <label><input type="checkbox" name="no_middle_name" value="1" <?= !empty($values['no_middle_name']) ? 'checked' : '' ?>> I have no middle name</label>
        <label for="suffix">Suffix</label>
        <select id="suffix" name="suffix">
            <option value="">None</option>
            <?php foreach ($suffixes as $s): ?>
                <option <?= ($values['suffix'] ?? '') === $s ? 'selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
        </select><?= $err('suffix') ?>
        <p><button type="submit"><?= $isStudent ? 'Next' : 'Save' ?></button></p>
    </form>
<?php else: ?>
    <form method="post" action="<?= e(url('/profile')) ?>">
        <?= Csrf::field() ?>
        <label for="student_id">Student ID</label>
        <input id="student_id" name="student_id" value="<?= $v('student_id') ?>" placeholder="<?= e($example) ?>" required><?= $err('student_id') ?>
        <div class="row">
            <div>
                <label for="year_level">Year level</label>
                <select id="year_level" name="year_level">
                    <?php for ($y = 1; $y <= 4; $y++): ?>
                        <option value="<?= $y ?>" <?= (int) ($values['year_level'] ?? 1) === $y ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select><?= $err('year_level') ?>
            </div>
            <div>
                <label for="pre_elective_id">Pre-elective (3rd/4th year)</label>
                <select id="pre_elective_id" name="pre_elective_id">
                    <option value="">None</option>
                    <?php foreach ($preElectives as $pe): ?>
                        <option value="<?= (int) $pe['id'] ?>" <?= (int) ($values['pre_elective_id'] ?? 0) === (int) $pe['id'] ? 'selected' : '' ?>><?= e($pe['code']) ?></option>
                    <?php endforeach; ?>
                </select><?= $err('pre_elective_id') ?>
            </div>
        </div>
        <p><a class="btn" href="<?= e(url('/profile?step=1')) ?>">Back</a> <button type="submit">Save profile</button></p>
    </form>
<?php endif; ?>
    <p class="muted">Step 1 is kept in your session, so going back or reloading keeps what you typed.</p>
</div>
