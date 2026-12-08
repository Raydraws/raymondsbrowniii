<?php
// Run on the hub from the shell:  php setpw.php   (asks for the password, stores only a hash in config.php)
if (PHP_SAPI !== 'cli') exit;
$f = __DIR__ . '/config.php'; $c = require $f;
fwrite(STDOUT, 'New Walk Desk password: '); system('stty -echo'); $p = trim((string)fgets(STDIN)); system('stty echo'); echo "\n";
if (strlen($p) < 12) exit("Use at least 12 characters.\n");
$c['pw_hash'] = password_hash($p, PASSWORD_DEFAULT);
file_put_contents($f, '<?php return ' . var_export($c, true) . ";\n"); chmod($f, 0600); echo "Saved.\n";
