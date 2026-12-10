# Runs on the bridge: python3 amber_shell_patch.py <_shell.php>. Makes am_shell() add the side panel (when the client has side_theme.json). Safe to run twice.
import sys
p = sys.argv[1]
s = open(p, encoding='utf-8').read()
if 'am_shell_extra' in s:
    print('shell already patched'); sys.exit(0)
a = "require_once __DIR__ . '/_brand.php';"
assert s.count(a) == 1, 'brand require not found once'
s = s.replace(a, a + "\nrequire_once __DIR__ . '/_side.php';", 1)
b = "'<main><div class=\"card\">' . $body . '</div></main>'"
assert s.count(b) == 1, 'main line not found once'
s = s.replace(b, "'<main><div class=\"card\">' . $body . '</div>' . (function_exists('am_shell_extra') ? am_shell_extra() : '') . '</main>'", 1)
open(p, 'w', encoding='utf-8').write(s)
print('shell patched')
