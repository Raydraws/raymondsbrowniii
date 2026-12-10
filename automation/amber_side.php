/** Side panel (desktop only, hidden on phones by CSS): quick buttons + a Design by Ray Brown card. Edit the text here for all clients. */
function am_side(): string {
    $k = (isset($_GET['k']) && preg_match('/^[a-f0-9]{32}$/', (string) $_GET['k'])) ? $_GET['k'] : '';
    if ($k === '') { return ''; }
    $q = '?k=' . $k;
    return '<aside class="side">'
        . '<div class="sidecard"><h2>Jump to</h2>'
        . '<a class="sbtn" href="answer.php' . $q . '">Answer a question</a>'
        . '<a class="sbtn" href="answer.php' . $q . '&amp;only=res">Add a resource shout-out</a>'
        . '<a class="sbtn" href="lineup.php' . $q . '">See and reorder my line-up</a>'
        . '<a class="sbtn" href="settings.php' . $q . '">My settings</a></div>'
        . '<div class="sidecard promo"><h2>From Design by Ray Brown</h2>'
        . '<p>Websites, graphics and daily-post tools, built for people who would rather be doing what they love.</p>'
        . '<a class="sbtn alt" href="https://designbyraybrown.com" target="_blank" rel="noopener">See what else we can do</a></div>'
        . '</aside>';
}

