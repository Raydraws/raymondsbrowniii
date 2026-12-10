# Runs on the bridge: python3 amber_studio_link.py <studio_admin.php>. Adds a "Side panel cards" link under the Owner settings link, once.
import sys
p = sys.argv[1]
s = open(p, encoding='utf-8').read()
old = "$base/cards.php?k=\" . $sig('cards'))"
if "cards.php?k=" in s:
    if "'&s=' . $k" in s:
        print('already linked'); sys.exit(0)
    assert s.count(old) == 1, 'cards link not found exactly once'
    open(p, 'w', encoding='utf-8').write(s.replace(old, "$base/cards.php?k=\" . $sig('cards') . '&s=' . $k . '&c=' . rawurlencode($slug))", 1))
    print('link upgraded'); sys.exit(0)
anchor = "$links .= '<li><a href=\"' . studio_h(\"$base/settings.php?k=\" . $sig('settings')) . '\">Owner settings page</a></li>';"
assert s.count(anchor) == 1, 'settings link line not found exactly once'
add = "\n$links .= '<li><a href=\"' . studio_h(\"$base/cards.php?k=\" . $sig('cards')) . '\">Side panel cards (ads and tips)</a> (the rotating cards beside the owner page on desktop)</li>';"
open(p, 'w', encoding='utf-8').write(s.replace(anchor, anchor + add, 1))
print('linked')
