<?php
// Records which app lines run in this request / CLI run (needs the pcov extension).
// Use with:  php -d pcov.enabled=1 -d pcov.directory=<repo> -d auto_prepend_file=tests/tools/coverage/prepend.php ...
// One JSON file per run in the system temp folder (space-coverage/).
if (function_exists('pcov\start')) {
    \pcov\start();
    register_shutdown_function(static function () {
        \pcov\stop();
        $out = [];
        foreach (\pcov\collect() as $file => $lines) {   // default mode: \pcov\inclusive crashes on some builds
            $hit = array_keys(array_filter($lines, static fn ($v) => $v > 0));
            if ($hit) {
                $out[$file] = $hit;
            }
        }
        $dir = sys_get_temp_dir() . '/space-coverage';
        @mkdir($dir);
        @file_put_contents($dir . '/' . getmypid() . '-' . hrtime(true) . '.json', json_encode($out));
    });
}
