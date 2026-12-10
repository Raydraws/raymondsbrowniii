# Runs on the bridge: python3 amber_patch.py <path to _page.php> <css file> <side php file>
# Replaces the marked desktop-v1 CSS block, adds am_side() once, and calls it once. Safe to run twice.
import re, sys
p, cssf, sidef = sys.argv[1:4]
s = open(p, encoding='utf-8').read()
css = open(cssf, encoding='utf-8').read()
side = open(sidef, encoding='utf-8').read()
s = re.sub(r'\n/\* desktop-v1 \*/.*?/\* end desktop-v1 \*/\n', '', s, flags=re.S)
i = s.rfind('</style>')
assert i > 0, 'no </style>'
s = s[:i] + '\n/* desktop-v1 */\n' + css + '\n/* end desktop-v1 */\n' + s[i:]
b = s.index('function am_page(')
a = s.find('/** Side panel')
if a < 0 or a > b:
    a = s.find('function am_side')
if a < 0 or a > b:
    a = b
s = s[:a] + side + s[b:]
tail = s.split('function am_page(')[1]
if 'am_side()' not in tail:
    old = "$below . '</main>"
    assert old in s, 'main marker not found'
    s = s.replace(old, "$below . am_side() . '</main>", 1)
card_old = "'<div class=\"card\">' . $body . '</div>'"
if 'am_progress()' not in s.split('function am_page(')[1]:
    assert card_old in s, 'card marker not found'
    s = s.replace(card_old, "'<div class=\"card\">' . $body . am_progress() . '</div>'", 1)
open(p, 'w', encoding='utf-8').write(s)
print('patched')
