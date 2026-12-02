<?php use App\Core\Cookie; ?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e(Cookie::getTheme()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SPACE</title>
    <style>
        :root { --bg:#f6f7f9; --card:#fff; --text:#1d232b; --muted:#5b6573; --line:#dfe3e8; --accent:#1f5fbf; --ok:#1d7a46; --err:#b42318; }
        [data-theme="dark"] { --bg:#14181d; --card:#1d232b; --text:#e8ecf1; --muted:#9aa5b1; --line:#2e3640; --accent:#6aa0ff; }
        * { box-sizing: border-box; }
        body { margin:0; font:15px/1.5 system-ui, sans-serif; background:var(--bg); color:var(--text); }
        main { max-width: 860px; margin: 32px auto; padding: 0 16px; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:20px 24px; margin-bottom:16px; }
        h1 { font-size: 22px; margin: 0 0 12px; } h2 { font-size: 17px; margin: 0 0 10px; }
        label { display:block; margin:10px 0 4px; font-weight:600; }
        input, select { width:100%; padding:8px 10px; border:1px solid var(--line); border-radius:6px; background:var(--card); color:var(--text); }
        input[type=checkbox] { width:auto; }
        button, .btn { display:inline-block; padding:9px 16px; border:0; border-radius:6px; background:var(--accent); color:#fff; font-weight:600; cursor:pointer; text-decoration:none; }
        .muted { color:var(--muted); } .err { color:var(--err); font-size:13px; }
        .flash-success { color:var(--ok); } .flash-error { color:var(--err); }
        table { width:100%; border-collapse:collapse; font-size:14px; } td, th { text-align:left; padding:6px 8px; border-bottom:1px solid var(--line); vertical-align:top; }
        code { font-size:13px; word-break:break-all; }
        .row { display:flex; gap:12px; } .row > * { flex:1; }
    </style>
</head>
<body>
<main>
    <?php foreach (($flash ?? []) as $type => $messages): foreach ($messages as $m): ?>
        <div class="card flash-<?= e($type) ?>"><?= e($m) ?></div>
    <?php endforeach; endforeach; ?>
    <?= $content ?>
</main>
</body>
</html>
